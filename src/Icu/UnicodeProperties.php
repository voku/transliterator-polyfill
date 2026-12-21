<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * Unicode property lookups for UnicodeSet patterns ([:L:], [:Greek:], [:ccc=Above:], \p{Lowercase}, ...), from the
 * data in resources/unicode/ (generated from ICU by build/generate-unicode-data.php).
 *
 * @internal
 */
final class UnicodeProperties
{
    private const DIR = __DIR__ . '/../../resources/unicode/';

    /**
     * @var array{properties: array<string, string>, values: array<string, array<string, string>>, defaults: array<string, string>, gcGroups: array<string, list<string>>}|null
     */
    private static $aliases;

    /**
     * @var array<string, array<array-key, mixed>>
     */
    private static $data = [];

    /**
     * By the property as written in the pattern. Emptied at 500: there is no end of spellings, or of numbers for "nv".
     *
     * @var array<string, list<int>>
     */
    private static $cache = [];

    /**
     * The code point ranges of "[:name:]" or "[:name=value:]".
     *
     * @return list<int> flat, sorted ranges [start, end, start, end, ...]
     */
    public static function ranges(string $name, ?string $value): array
    {
        $cacheKey = $name . "\0" . ($value ?? "\1");
        if (isset(self::$cache[$cacheKey])) {
            return self::$cache[$cacheKey];
        }

        // ICU: an empty value is the same as none ([:Latn=:] is [:Latn:])
        $ranges = $value === null || $value === '' ? self::single($name) : self::pair($name, $value);
        if (\count(self::$cache) >= 500) {
            self::$cache = [];
        }

        return self::$cache[$cacheKey] = $ranges;
    }

    /**
     * "[:X:]": a binary property, else a General_Category value, else a Script value (ICU's order), or ANY / ASCII /
     * Assigned.
     *
     * @return list<int>
     */
    private static function single(string $name): array
    {
        $aliases = self::aliases();
        $loose = self::loose($name);

        $property = $aliases['properties'][$loose] ?? null;
        if ($property !== null && \strpos($property, 'binary:') === 0) {
            return self::binary(\substr($property, 7));
        }

        if (isset($aliases['values']['gc'][$loose])) {
            return self::generalCategory($aliases['values']['gc'][$loose]);
        }

        if (isset($aliases['values']['sc'][$loose])) {
            return self::intValue('sc', $aliases['values']['sc'][$loose]);
        }

        switch ($loose) {
            case 'any':
                return [0, 0x10FFFF];
            case 'ascii':
                return [0, 0x7F];
            case 'assigned':
                return RangeSet::complement(self::generalCategory('Cn'));
        }

        throw new \InvalidArgumentException('unknown Unicode property "' . $name . '"');
    }

    /**
     * "[:name=value:]" as ICU's UnicodeSet::applyPropertyAlias() reads it: $value as written in the pattern.
     *
     * @return list<int>
     */
    private static function pair(string $name, string $value): array
    {
        $aliases = self::aliases();
        $property = $aliases['properties'][self::loose($name)] ?? null;
        $looseValue = self::loose($value);

        if ($property === null) {
            throw new \InvalidArgumentException('unknown Unicode property "' . $name . '"');
        }

        if (\strpos($property, 'binary:') === 0) {
            if (\in_array($looseValue, ['y', 'yes', 't', 'true'], true)) {
                return self::binary(\substr($property, 7));
            }
            if (\in_array($looseValue, ['n', 'no', 'f', 'false'], true)) {
                return RangeSet::complement(self::binary(\substr($property, 7)));
            }

            throw new \InvalidArgumentException('invalid value "' . $value . '" for binary property "' . $name . '"');
        }

        switch ($property) {
            case 'age':
                return self::age(self::version(self::mungeName($value) ?? ''));
            case 'nv':
                return self::numericValue(self::strtod($value), $value);
            case 'na':
                $munged = self::mungeName($value);
                $cp = $munged === null ? null : CharNames::fromName($munged);
                if ($cp === null) {
                    throw new \InvalidArgumentException('no character is named "' . $value . '"');
                }

                return [$cp, $cp];
            case 'scx':
                $script = $aliases['values']['sc'][$looseValue] ?? null;
                if ($script === null) {
                    throw new \InvalidArgumentException('unknown script "' . $value . '"');
                }
                $extensions = self::load('scx');

                return $extensions[$script] ?? self::intValue('sc', $script);
        }

        $valueKey = $aliases['values'][$property][$looseValue] ?? null;
        if ($valueKey === null && \in_array($property, ['ccc', 'lccc', 'tccc'], true)) {
            // a combining class by its number: anything from 0 to 255, also when no character has it
            $number = self::strtod($value);
            if ($number !== null && $number >= 0 && $number <= 255 && $number === \floor($number)) {
                $valueKey = (string) (int) $number;
            }
        }
        if ($valueKey === null) {
            throw new \InvalidArgumentException('unknown value "' . $value . '" for Unicode property "' . $name . '"');
        }

        return $property === 'gc' ? self::generalCategory($valueKey) : self::intValue($property, $valueKey);
    }

    /**
     * [:Age=V:]: the code points assigned in version V or before.
     *
     * @return list<int>
     */
    private static function age(int $version): array
    {
        $ranges = [];
        foreach (self::load('age') as $age => $ageRanges) {
            if ($age > $version) {
                break;
            }
            /** @var list<int> $ageRanges */
            $ranges = RangeSet::union($ranges, $ageRanges);
        }

        return $ranges;
    }

    /**
     * [:nv=V:]: the code points whose Numeric_Value is V; ICU's "no numeric value" (-123456789) is every other one.
     *
     * @return list<int>
     */
    private static function numericValue(?float $value, string $written): array
    {
        if ($value === null) {
            throw new \InvalidArgumentException('invalid numeric value "' . $written . '"');
        }

        $all = [];
        foreach (self::load('nv') as [$numericValue, $ranges]) {
            if ($numericValue === $value) {
                return $ranges;
            }
            $all = RangeSet::union($all, $ranges);
        }

        return $value === -123456789.0 ? RangeSet::complement($all) : [];
    }

    /**
     * u_versionFromString(): up to four fields separated by "." (strtoul() each, cast to a byte), packed as
     * (major << 24) | (minor << 16) | (micro << 8) | build.
     */
    private static function version(string $text): int
    {
        $version = 0;
        $pos = 0;
        for ($field = 0; $field < 4; ++$field) {
            $start = $pos;
            $byte = self::strtoul($text, $pos);
            $version |= $byte << (24 - 8 * $field);
            if ($pos === $start || ($text[$pos] ?? '') !== '.') {
                break;
            }
            ++$pos;
        }

        return $version;
    }

    /**
     * C's strtoul($text + $pos, &end, 10), cast to uint8_t; $pos moves to end (stays when nothing was read).
     */
    private static function strtoul(string $text, int &$pos): int
    {
        if (\preg_match('/\G[ \t\n\v\f\r]*([+-]?)0*(\d+)/', $text, $m, 0, $pos) !== 1) {
            return 0;
        }
        $pos += \strlen($m[0]);
        $digits = $m[2];
        if (\strlen($digits) > 20 || (\strlen($digits) === 20 && \strcmp($digits, '18446744073709551615') > 0)) {
            // out of range: ULONG_MAX
            return 0xFF;
        }
        $byte = 0;
        foreach (\str_split($digits) as $digit) {
            $byte = ($byte * 10 + (int) $digit) % 256;
        }

        return $m[1] === '-' ? (256 - $byte) % 256 : $byte;
    }

    /**
     * C's strtod() on all of $text: null when it is not a number or something follows the number.
     */
    private static function strtod(string $text): ?float
    {
        if (\preg_match('/^[ \t\n\v\f\r]*([+-]?)(?:(inf(?:inity)?|nan(?:\([0-9a-z_]*\))?)|0x([0-9a-f]*)(?:\.([0-9a-f]*))?(?:p([+-]?\d+))?|((?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?))$/i', $text, $m) !== 1) {
            return null;
        }
        $sign = $m[1] === '-' ? -1.0 : 1.0;
        if (($m[2] ?? '') !== '') {
            return \strtolower($m[2][0]) === 'n' ? \NAN : $sign * \INF;
        }
        if (($m[6] ?? '') !== '') {
            return $sign * (float) $m[6];
        }
        $integer = $m[3] ?? '';
        $fraction = $m[4] ?? '';
        if ($integer === '' && $fraction === '') {
            // "0x" alone: strtod() reads the "0", the "x" is left over
            return null;
        }
        $value = 0.0;
        foreach (\str_split($integer . $fraction) as $digit) {
            $value = $value * 16 + (int) \hexdec($digit);
        }

        return $sign * $value * 2 ** ((int) ($m[5] ?? 0) - 4 * \strlen($fraction));
    }

    /**
     * mungeCharName(): without leading and trailing spaces, runs of spaces as one; null when longer than 127 bytes.
     */
    private static function mungeName(string $name): ?string
    {
        $munged = \trim((string) \preg_replace('/ {2,}/', ' ', $name), ' ');

        return \strlen($munged) > 127 ? null : $munged;
    }

    /**
     * @return list<int>
     */
    private static function generalCategory(string $value): array
    {
        $groups = self::aliases()['gcGroups'];
        if (!isset($groups[$value])) {
            return self::intValue('gc', $value);
        }

        $ranges = [];
        foreach ($groups[$value] as $member) {
            $ranges = RangeSet::union($ranges, self::intValue('gc', $member));
        }

        return $ranges;
    }

    /**
     * @return list<int>
     */
    private static function intValue(string $property, string $value): array
    {
        $data = self::load($property);
        if ($value !== (self::aliases()['defaults'][$property] ?? null)) {
            /** @var list<int> */
            return $data[$value] ?? [];
        }

        // the value most code points have is not stored: it is the complement of the others
        $key = $property . "\0default";
        if (!isset(self::$cache[$key])) {
            $others = [];
            foreach ($data as $ranges) {
                /** @var list<int> $ranges */
                $others = RangeSet::union($others, $ranges);
            }
            self::$cache[$key] = RangeSet::complement($others);
        }

        return self::$cache[$key];
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function load(string $file): array
    {
        if (!isset(self::$data[$file])) {
            /** @var array<array-key, mixed> $loaded */
            $loaded = require self::DIR . $file . '.php';
            self::$data[$file] = $loaded;
        }

        return self::$data[$file];
    }

    /**
     * @return list<int>
     */
    private static function binary(string $property): array
    {
        /** @var list<int> */
        return self::load('binary')[$property] ?? [];
    }

    /**
     * @return array{properties: array<string, string>, values: array<string, array<string, string>>, defaults: array<string, string>, gcGroups: array<string, list<string>>}
     */
    private static function aliases(): array
    {
        if (self::$aliases === null) {
            /** @var array{properties: array<string, string>, values: array<string, array<string, string>>, defaults: array<string, string>, gcGroups: array<string, list<string>>} $loaded */
            $loaded = require self::DIR . 'aliases.php';
            self::$aliases = $loaded;
        }

        return self::$aliases;
    }

    private static function loose(string $name): string
    {
        return \strtolower((string) \preg_replace('/[\s_\-]+/', '', $name));
    }
}
