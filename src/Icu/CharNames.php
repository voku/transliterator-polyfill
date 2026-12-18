<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * Unicode character names as ICU's u_charName() / u_charFromName() give them with U_EXTENDED_CHAR_NAME:
 * the name, else "<category-hex>" ("<control-0009>").
 *
 * @internal
 */
final class CharNames
{
    /** ICU's charCatNames, indexed like u_charType(), plus noncharacter and lead/trail surrogate */
    private const CATEGORIES = [
        'Cn' => 'unassigned', 'Lu' => 'uppercase letter', 'Ll' => 'lowercase letter', 'Lt' => 'titlecase letter',
        'Lm' => 'modifier letter', 'Lo' => 'other letter', 'Mn' => 'non spacing mark', 'Me' => 'enclosing mark',
        'Mc' => 'combining spacing mark', 'Nd' => 'decimal digit number', 'Nl' => 'letter number',
        'No' => 'other number', 'Zs' => 'space separator', 'Zl' => 'line separator', 'Zp' => 'paragraph separator',
        'Cc' => 'control', 'Cf' => 'format', 'Co' => 'private use area', 'Cs' => 'surrogate',
        'Pd' => 'dash punctuation', 'Ps' => 'start punctuation', 'Pe' => 'end punctuation',
        'Pc' => 'connector punctuation', 'Po' => 'other punctuation', 'Sm' => 'math symbol',
        'Sc' => 'currency symbol', 'Sk' => 'modifier symbol', 'So' => 'other symbol',
        'Pi' => 'initial punctuation', 'Pf' => 'final punctuation', 'nonchar' => 'noncharacter',
        'lead' => 'lead surrogate', 'trail' => 'trail surrogate',
    ];

    private const JAMO_L = ['G', 'GG', 'N', 'D', 'DD', 'R', 'M', 'B', 'BB', 'S', 'SS', '', 'J', 'JJ', 'C', 'K', 'T', 'P', 'H'];

    private const JAMO_V = ['A', 'AE', 'YA', 'YAE', 'EO', 'E', 'YEO', 'YE', 'O', 'WA', 'WAE', 'OE', 'YO', 'U', 'WEO', 'WE', 'WI', 'YU', 'EU', 'YI', 'I'];

    private const JAMO_T = ['', 'G', 'GG', 'GS', 'N', 'NJ', 'NH', 'D', 'L', 'LG', 'LM', 'LB', 'LS', 'LT', 'LP', 'LH', 'M', 'B', 'BS', 'S', 'SS', 'NG', 'J', 'C', 'K', 'T', 'P', 'H'];

    private const HANGUL_PREFIX = 'HANGUL SYLLABLE ';

    /** @var array<int, string>|null code point => name */
    private static $names;

    /** @var array<string, int>|null name => code point */
    private static $codes;

    /** @var list<array{0: string, 1: int, 2: int}> prefix, start, end */
    private static $ranges = [];

    /** @var int */
    private static $maxLength = 0;

    /** @var list<int>|null General_Category ranges, flattened: start, end, index into $categoryNames */
    private static $categories;

    /** @var array<string, true>|null */
    private static $legal;

    /**
     * u_charName(c, U_EXTENDED_CHAR_NAME).
     */
    public static function name(int $cp): string
    {
        self::load();
        if (isset(self::$names[$cp])) {
            return self::$names[$cp];
        }
        if ($cp >= 0xAC00 && $cp <= 0xD7A3) {
            $s = $cp - 0xAC00;

            return self::HANGUL_PREFIX . self::JAMO_L[\intdiv($s, 588)] . self::JAMO_V[\intdiv($s % 588, 28)] . self::JAMO_T[$s % 28];
        }
        foreach (self::$ranges as [$prefix, $start, $end]) {
            if ($cp >= $start && $cp <= $end) {
                return $prefix . '-' . \sprintf('%04X', $cp);
            }
        }

        return '<' . self::CATEGORIES[self::category($cp)] . '-' . \sprintf('%04X', $cp) . '>';
    }

    /**
     * u_charFromName(U_EXTENDED_CHAR_NAME, $name): null when no character has that name.
     */
    public static function fromName(string $name): ?int
    {
        if ($name === '' || \strlen($name) >= 120) {
            return null;
        }
        self::load();
        $lower = \strtolower($name);
        if ($lower[0] === '<') {
            if (\preg_match('/^<(.+)-([0-9a-f]{1,8})>$/', $lower, $m) !== 1) {
                return null;
            }
            $cp = \hexdec($m[2]);
            if (!\is_int($cp) || $cp > 0x10FFFF) {
                return null;
            }

            return self::CATEGORIES[self::category($cp)] === $m[1] ? $cp : null;
        }
        $upper = \strtoupper($name);
        foreach (self::$ranges as [$prefix, $start, $end]) {
            $digits = \strlen(\sprintf('%04X', $start));
            if (\strncmp($upper, $prefix . '-', \strlen($prefix) + 1) === 0
                && \preg_match('/^[0-9A-F]{' . $digits . '}$/', (string) \substr($upper, \strlen($prefix) + 1)) === 1) {
                $cp = (int) \hexdec(\substr($upper, \strlen($prefix) + 1));
                if ($cp >= $start && $cp <= $end) {
                    return $cp;
                }
            }
        }
        if (\strncmp($upper, self::HANGUL_PREFIX, \strlen(self::HANGUL_PREFIX)) === 0) {
            for ($cp = 0xAC00; $cp <= 0xD7A3; ++$cp) {
                if (self::name($cp) === $upper) {
                    return $cp;
                }
            }
        }
        if (self::$codes === null) {
            self::$codes = \array_flip((array) self::$names);
        }

        return self::$codes[$upper] ?? null;
    }

    /**
     * uprv_getMaxCharNameLength().
     */
    public static function maxLength(): int
    {
        self::load();

        return self::$maxLength;
    }

    /**
     * Whether $c occurs in some character name (uprv_getCharNameCharacters()).
     */
    public static function isNameCharacter(string $c): bool
    {
        if (self::$legal === null) {
            self::$legal = [];
            foreach (\str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789 -<>' . \implode('', self::CATEGORIES)) as $char) {
                self::$legal[$char] = true;
            }
        }

        return isset(self::$legal[$c]);
    }

    /**
     * getCharCat(): the General_Category, or noncharacter / lead surrogate / trail surrogate.
     */
    private static function category(int $cp): string
    {
        if (($cp >= 0xFDD0 && $cp <= 0xFDEF) || ($cp & 0xFFFE) === 0xFFFE) {
            return 'nonchar';
        }
        if ($cp >= 0xD800 && $cp <= 0xDFFF) {
            return $cp <= 0xDBFF ? 'lead' : 'trail';
        }
        if (self::$categories === null) {
            $runs = [];
            foreach (require __DIR__ . '/../../resources/unicode/gc.php' as $value => $ranges) {
                for ($i = 0, $n = \count($ranges); $i < $n; $i += 2) {
                    $runs[$ranges[$i]] = [$ranges[$i + 1], $value];
                }
            }
            \ksort($runs);
            self::$categories = [];
            foreach ($runs as $start => [$end, $value]) {
                self::$categories[] = [$start, $end, $value];
            }
        }
        $lo = 0;
        $hi = \count(self::$categories) - 1;
        while ($lo <= $hi) {
            $mid = ($lo + $hi) >> 1;
            [$start, $end, $value] = self::$categories[$mid];
            if ($cp < $start) {
                $hi = $mid - 1;
            } elseif ($cp > $end) {
                $lo = $mid + 1;
            } else {
                return $value;
            }
        }

        return 'Cn';
    }

    private static function load(): void
    {
        if (self::$names !== null) {
            return;
        }
        self::$names = [];
        $file = \fopen(__DIR__ . '/../../resources/unicode/names.txt', 'rb');
        if ($file === false) {
            throw new \RuntimeException('resources/unicode/names.txt is missing');
        }
        $cp = -1;
        $previous = '';
        while (($line = \fgets($file)) !== false) {
            $line = \rtrim($line, "\n");
            if ($line[0] === '%') {
                $space = \strrpos($line, ' ');
                $space2 = \strrpos($line, ' ', $space - \strlen($line) - 1);
                self::$ranges[] = [
                    \substr($line, 1, $space2 - 1),
                    (int) \hexdec(\substr($line, $space2 + 1, $space - $space2 - 1)),
                    (int) \hexdec(\substr($line, $space + 1)),
                ];
                continue;
            }
            if ($line[0] === '!') {
                self::$maxLength = (int) \substr($line, 5);
                continue;
            }
            $i = \strspn($line, '0123456789abcdefghijklmnopqrstuvwxyz');
            $cp += $i === 0 ? 1 : (int) \base_convert(\substr($line, 0, $i), 36, 10);
            $previous = \substr($previous, 0, \ord($line[$i]) - 0x41) . \substr($line, $i + 1);
            self::$names[$cp] = $previous;
        }
        \fclose($file);
    }
}
