<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * Script codes as ICU's uscript_getCode(), uscript_getName(), uscript_getShortName() and uscript_getScript() give them.
 *
 * @internal
 */
final class Scripts
{
    public const COMMON = 0;

    public const INHERITED = 1;

    private const KATAKANA = 22;

    private const HANGUL = 18;

    private const HAN = 17;

    private const SIMPLIFIED_HAN = 73;

    private const TRADITIONAL_HAN = 74;

    /** @var array{names: array<string, int>, codes: array<int, array{0: string, 1: string}>, likely: array<string, string>}|null */
    private static $data;

    /** @var list<int>|null flat [start, end, code, ...] sorted by start */
    private static $ranges;

    /** @var array<int, int> */
    private static $cache = [];

    /**
     * @return array{names: array<string, int>, codes: array<int, array{0: string, 1: string}>, likely: array<string, string>}
     */
    private static function data(): array
    {
        if (self::$data === null) {
            self::$data = require __DIR__ . '/../../resources/translit/scripts.php';
        }

        return self::$data;
    }

    private static function byName(string $name): ?int
    {
        return self::data()['names'][\strtolower((string) \preg_replace('/[\s_\-]+/', '', $name))] ?? null;
    }

    /**
     * The first script code of a script name, abbreviation or locale (uscript_getCode()), or null.
     */
    public static function getCode(string $nameOrAbbrOrLocale): ?int
    {
        $name = $nameOrAbbrOrLocale;
        $lastSep = \strrpos($name, '-');
        if ($lastSep === false) {
            $lastSep = \strrpos($name, '_');
        }
        $triedCode = false;
        if ($lastSep === false
            || ($lastSep === 3 && \strlen($name) > 8)
            || ($lastSep === 7 && \strlen($name) === 11)) {
            $code = self::byName($name);
            if ($code !== null) {
                return $code;
            }
            $triedCode = true;
        }

        $code = self::fromLocale($name);
        if ($code !== null) {
            return $code;
        }
        $likely = self::addLikelyScript($name);
        if ($likely !== null) {
            $code = self::fromLocale($likely);
            if ($code !== null) {
                return $code;
            }
        }
        if (!$triedCode) {
            return self::byName($name);
        }

        return null;
    }

    /**
     * @return array{0: string, 1: string, 2: string} language, script, region
     */
    private static function parseLocale(string $locale): array
    {
        $parts = \preg_split('/[-_]/', $locale) ?: [];
        $language = Locales::language($parts[0] ?? '');
        $script = '';
        $region = '';
        $i = 1;
        if (isset($parts[$i]) && \preg_match('/^[A-Za-z]{4}$/', $parts[$i]) === 1) {
            $script = \ucfirst(\strtolower($parts[$i]));
            ++$i;
        }
        if (isset($parts[$i]) && \preg_match('/^([A-Za-z]{2}|[0-9]{3})$/', $parts[$i]) === 1) {
            $region = \strtoupper($parts[$i]);
        }

        return [$language, $script, $region];
    }

    private static function fromLocale(string $locale): ?int
    {
        [$language, $script] = self::parseLocale($locale);
        if ($language === 'ja') {
            return self::KATAKANA;
        }
        if ($language === 'ko') {
            return self::HANGUL;
        }
        if ($language === 'zh' && $script === 'Hant') {
            return self::HAN;
        }
        if ($script !== '') {
            $code = self::byName($script);
            if ($code !== null) {
                return ($code === self::SIMPLIFIED_HAN || $code === self::TRADITIONAL_HAN) ? self::HAN : $code;
            }
        }

        return null;
    }

    /**
     * The locale with its likely script, or null if none is known.
     */
    private static function addLikelyScript(string $locale): ?string
    {
        [$language, $script, $region] = self::parseLocale($locale);
        if ($script !== '' || \preg_match('/^[a-z]{2,8}$/', $language) !== 1) {
            return null;
        }
        $likely = self::data()['likely'];
        $found = $likely[$language . '_' . \strtolower($region)] ?? $likely[$language] ?? null;

        return $found === null ? null : $language . '_' . $found;
    }

    public static function getShortName(int $code): string
    {
        return self::data()['codes'][$code][0] ?? '';
    }

    public static function getName(int $code): string
    {
        return self::data()['codes'][$code][1] ?? '';
    }

    /**
     * The Script property value of a code point (uscript_getScript()).
     */
    public static function of(int $cp): int
    {
        if (isset(self::$cache[$cp])) {
            return self::$cache[$cp];
        }
        if (self::$ranges === null) {
            $byShort = [];
            foreach (self::data()['codes'] as $code => [$short]) {
                $byShort[$short] = $code;
            }
            $flat = [];
            foreach (require __DIR__ . '/../../resources/unicode/sc.php' as $short => $ranges) {
                for ($i = 0, $n = \count($ranges); $i < $n; $i += 2) {
                    $flat[] = [$ranges[$i], $ranges[$i + 1], $byShort[$short] ?? 103];
                }
            }
            \usort($flat, static function (array $a, array $b): int {
                return $a[0] <=> $b[0];
            });
            self::$ranges = \array_merge(...\array_values($flat));
        }
        $r = self::$ranges;
        $lo = 0;
        $hi = (int) (\count($r) / 3) - 1;
        $result = 103; // Unknown (Zzzz)
        while ($lo <= $hi) {
            $mid = ($lo + $hi) >> 1;
            if ($cp < $r[$mid * 3]) {
                $hi = $mid - 1;
            } elseif ($cp > $r[$mid * 3 + 1]) {
                $lo = $mid + 1;
            } else {
                $result = $r[$mid * 3 + 2];
                break;
            }
        }
        if (\count(self::$cache) > 10000) {
            self::$cache = [];
        }

        return self::$cache[$cp] = $result;
    }
}
