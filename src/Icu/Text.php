<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

use voku\helper\UTF8;

/**
 * The text being transliterated, as code points (ICU's Replaceable).
 *
 * @internal
 */
final class Text
{
    /** @var array<int, int> the code points at positions 0 to length() - 1 (replace() writes in place) */
    public $cp;

    /** @var array<int, string> UTF-8 by code point, for toString() */
    private static $chars = [];

    /**
     * @param list<int> $codePoints
     */
    public function __construct(array $codePoints)
    {
        $this->cp = $codePoints;
    }

    public static function fromString(string $string): self
    {
        return new self(UTF8::codepoints($string));
    }

    /**
     * UTF-8 of one code point of the text: these are never negative nor above U+10FFFF, where UTF8::chr() gives
     * "null".
     */
    public static function char(int $c): string
    {
        $char = UTF8::chr($c);
        if ($char === null) {
            throw new \LogicException(\sprintf('not a code point: %d', $c));
        }

        return $char;
    }

    public function toString(): string
    {
        $out = '';
        foreach ($this->cp as $c) {
            $out .= self::$chars[$c] ?? self::cacheChar($c);
        }

        return $out;
    }

    private static function cacheChar(int $c): string
    {
        if (\count(self::$chars) >= 0x10000) {
            self::$chars = [];
        }

        // "" for what is no code point, as the concatenation of UTF8::chr()'s "null" gave before
        return self::$chars[$c] = (string) UTF8::chr($c);
    }

    public function length(): int
    {
        return \count($this->cp);
    }

    /**
     * The code point at $i, or U+FFFF outside the text (as ICU's char32At).
     */
    public function at(int $i): int
    {
        return $this->cp[$i] ?? 0xFFFF;
    }

    /**
     * @return list<int>
     */
    public function slice(int $start, int $limit): array
    {
        return \array_slice($this->cp, $start, $limit - $start);
    }

    /**
     * Replaces [$start, $limit) with $replacement.
     *
     * @param array<int, int> $replacement
     */
    public function replace(int $start, int $limit, array $replacement): void
    {
        // the same length: in place, without array_splice() rebuilding the whole array
        if (\count($replacement) === $limit - $start) {
            foreach ($replacement as $c) {
                $this->cp[$start++] = $c;
            }

            return;
        }
        \array_splice($this->cp, $start, $limit - $start, $replacement);
    }
}
