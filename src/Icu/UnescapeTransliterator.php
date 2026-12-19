<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

use voku\helper\UTF8;

/**
 * Hex-Any and its variants: replaces escapes like \u0041, U+0041, &#x41; or \x{41} by the code point (ICU's
 * UnescapeTransliterator).
 *
 * @internal
 */
final class UnescapeTransliterator extends BaseTransliterator
{
    /** @var list<array{0: list<int>, 1: list<int>, 2: int, 3: int, 4: int}> prefix, suffix, radix, min and max digits */
    private $spec;

    /** @var list<int>|null */
    private static $decimalDigits;

    /**
     * @param list<array{0: string, 1: string, 2: int, 3: int, 4: int}> $spec
     */
    public function __construct(string $id, array $spec)
    {
        parent::__construct($id);
        $this->spec = [];
        foreach ($spec as [$prefix, $suffix, $radix, $min, $max]) {
            $this->spec[] = [UTF8::codepoints($prefix), UTF8::codepoints($suffix), $radix, $min, $max];
        }
    }

    public static function create(string $id, string $variant): ?self
    {
        $unicode = ['U+', '', 16, 4, 6];
        $java = ['\\u', '', 16, 4, 4];
        $c = ['\\U', '', 16, 8, 8];
        $xml = ['&#x', ';', 16, 1, 6];
        $xml10 = ['&#', ';', 10, 1, 7];
        $perl = ['\\x{', '}', 16, 1, 6];
        switch (\strtolower($variant)) {
            case '':
                return new self($id, [$unicode, $java, $c, $xml, $xml10, $perl]);
            case 'unicode':
                return new self($id, [$unicode]);
            case 'java':
                return new self($id, [$java]);
            case 'c':
                return new self($id, [$java, $c]);
            case 'xml':
                return new self($id, [$xml]);
            case 'xml10':
                return new self($id, [$xml10]);
            case 'perl':
                return new self($id, [$perl]);
        }

        return null;
    }

    /**
     * ICU's u_digit(): decimal digits of any script and the letters a-z (also full-width) as digits 10-35.
     */
    private static function digit(int $c, int $radix): int
    {
        if ($c >= 0x30 && $c <= 0x39) {
            $value = $c - 0x30;
        } elseif (($c >= 0x41 && $c <= 0x5A) || ($c >= 0x61 && $c <= 0x7A)) {
            $value = ($c | 0x20) - 0x61 + 10;
        } elseif (($c >= 0xFF21 && $c <= 0xFF3A) || ($c >= 0xFF41 && $c <= 0xFF5A)) {
            $value = ($c >= 0xFF41 ? $c - 0xFF41 : $c - 0xFF21) + 10;
        } else {
            if (self::$decimalDigits === null) {
                self::$decimalDigits = UnicodeProperties::ranges('gc', 'Nd');
            }
            $value = -1;
            $r = self::$decimalDigits;
            for ($i = 0, $n = \count($r); $i < $n; $i += 2) {
                if ($c >= $r[$i] && $c <= $r[$i + 1]) {
                    $value = ($c - $r[$i]) % 10;
                    break;
                }
            }
        }

        return $value < $radix ? $value : -1;
    }

    public function handleTransliterate(Text $text, Position $pos): void
    {
        $start = $pos->start;
        $limit = $pos->limit;
        while ($start < $limit) {
            foreach ($this->spec as [$prefix, $suffix, $radix, $minDigits, $maxDigits]) {
                $s = $start;
                foreach ($prefix as $i => $p) {
                    if ($s >= $limit && $i > 0) {
                        continue 2;
                    }
                    if (($text->get($s++) ?? -1) !== $p) {
                        continue 2;
                    }
                }
                $u = 0;
                $digitCount = 0;
                while ($s < $limit) {
                    $digit = self::digit($text->at($s), $radix);
                    if ($digit < 0) {
                        break;
                    }
                    ++$s;
                    $u = $u * $radix + $digit;
                    if (++$digitCount === $maxDigits) {
                        break;
                    }
                }
                if ($digitCount < $minDigits) {
                    continue;
                }
                foreach ($suffix as $p) {
                    if ($s >= $limit || $text->at($s++) !== $p) {
                        continue 2;
                    }
                }
                $replaceStart = $start;
                $before = $text->get($start - 1) ?? -1;
                $joined = $u >= 0xDC00 && $u <= 0xDFFF && $before >= 0xD800 && $before <= 0xDBFF && $start > $pos->start;
                if ($joined) {
                    // a low surrogate after a high one: one code point, as the UTF-16 text in ICU would hold
                    $u = 0x10000 + (($before - 0xD800) << 10) + ($u - 0xDC00);
                    $replaceStart = $start - 1;
                }
                // above U+10FFFF: ICU's UnicodeString(UChar32) is empty, and the escape goes away
                $replacement = $u > 0x10FFFF ? [] : [$u];
                $text->replace($replaceStart, $s, $replacement);
                $limit -= $s - $replaceStart - \count($replacement);
                $start = $replaceStart;
                if ($joined) {
                    // ICU stays on the low surrogate and moves on by the length of the code point there, the pair:
                    // two UTF-16 units, so one too far. It steps into the following text by one unit: over each
                    // supplementary code point (it lands on its low surrogate, and the same happens again) and then
                    // over one more code point, so an escape right after the pair stays as it is.
                    ++$start;
                    while ($start < $limit && $text->at($start) > 0xFFFF) {
                        ++$start;
                    }
                }
                break;
            }
            if ($start < $limit) {
                ++$start;
            }
        }
        $pos->contextLimit += $limit - $pos->limit;
        $pos->limit = $limit;
        $pos->start = $start;
    }
}
