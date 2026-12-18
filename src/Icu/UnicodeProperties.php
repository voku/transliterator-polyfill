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
     * @var array{properties: array<string, string>, values: array<string, array<string, string>>, gcGroups: array<string, list<string>>}|null
     */
    private static $aliases;

    /**
     * @var array<string, array<string, list<int>>>
     */
    private static $data = [];

    /**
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

        return self::$cache[$cacheKey] = $value === null ? self::single($name) : self::pair($name, $value);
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

        // Script_Extensions is not in the data: ICU's rules only use Script
        $valueKey = $aliases['values'][$property][$looseValue] ?? null;
        if ($valueKey === null) {
            throw new \InvalidArgumentException('unknown value "' . $value . '" for Unicode property "' . $name . '"');
        }

        return $property === 'gc' ? self::generalCategory($valueKey) : self::intValue($property, $valueKey);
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
        if (!isset(self::$data[$property])) {
            /** @var array<string, list<int>> $loaded */
            $loaded = require self::DIR . $property . '.php';
            self::$data[$property] = $loaded;
        }

        if ($property === 'blk' && $value === 'NB') {
            // No_Block is not stored: it is everything outside the blocks
            $all = [];
            foreach (self::$data['blk'] as $ranges) {
                $all = RangeSet::union($all, $ranges);
            }

            return RangeSet::complement($all);
        }

        return self::$data[$property][$value] ?? [];
    }

    /**
     * @return list<int>
     */
    private static function binary(string $property): array
    {
        if (!isset(self::$data['binary'])) {
            /** @var array<string, list<int>> $loaded */
            $loaded = require self::DIR . 'binary.php';
            self::$data['binary'] = $loaded;
        }

        return self::$data['binary'][$property] ?? [];
    }

    /**
     * @return array{properties: array<string, string>, values: array<string, array<string, string>>, gcGroups: array<string, list<string>>}
     */
    private static function aliases(): array
    {
        if (self::$aliases === null) {
            /** @var array{properties: array<string, string>, values: array<string, array<string, string>>, gcGroups: array<string, list<string>>} $loaded */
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
