<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

use voku\helper\UTF8;

/**
 * The text being transliterated, as code points (ICU's Replaceable).
 *
 * A gap buffer: the code points before the gap are in $left, the ones after it in $right, last first. replace()
 * moves the gap to the change, so a change costs the distance the gap moves plus its own length, not the length of
 * the text: transliterators change the text from left to right, which keeps a long text linear (one array for the
 * whole text made every change in length rebuild it, so long texts took quadratic time).
 *
 * @internal
 */
final class Text
{
    /** below this length, replace() keeps the text in $left (see there) */
    private const SHORT = 256;

    /** @var array<int, int> the code points at positions 0 to $gap - 1 (keys 0 to $gap - 1) */
    public $left;

    /** @var array<int, int> the code points at positions $gap to $last, last first: position $i is $right[$last - $i] */
    public $right = [];

    /** @var int the number of code points in $left */
    public $gap;

    /** @var int length() - 1 */
    public $last;

    /**
     * @var array<int, true>|null once seen() was called, every code point the text held since: replace() and set()
     *                            add to it, nothing takes away
     */
    public $seen;

    /** @var array<int, string> UTF-8 by code point, for toString() */
    private static $chars = [];

    /**
     * @param list<int> $codePoints
     */
    public function __construct(array $codePoints)
    {
        $this->left = $codePoints;
        $this->gap = \count($codePoints);
        $this->last = $this->gap - 1;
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
        foreach ($this->left as $c) {
            $out .= self::$chars[$c] ?? self::cacheChar($c);
        }
        for ($k = \count($this->right) - 1; $k >= 0; --$k) {
            $c = $this->right[$k];
            $out .= self::$chars[$c] ?? self::cacheChar($c);
        }

        return $out;
    }

    /**
     * UTF-8 of [$start, $limit).
     */
    public function utf8(int $start, int $limit): string
    {
        $out = '';
        for ($i = $start; $i < $limit; ++$i) {
            $c = $i < $this->gap ? $this->left[$i] : $this->right[$this->last - $i];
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
        return $this->last + 1;
    }

    /**
     * The code point at $i, or U+FFFF outside the text (as ICU's char32At).
     */
    public function at(int $i): int
    {
        return $i < $this->gap ? $this->left[$i] ?? 0xFFFF : $this->right[$this->last - $i] ?? 0xFFFF;
    }

    /**
     * The code point at $i, or null outside the text.
     */
    public function get(int $i): ?int
    {
        return $i < $this->gap ? $this->left[$i] ?? null : $this->right[$this->last - $i] ?? null;
    }

    /**
     * The code points of the text, and the ones it held since the first call: a superset of what it holds now.
     *
     * @return array<int, true>
     */
    public function seen(): array
    {
        if ($this->seen === null) {
            $this->seen = \array_fill_keys($this->left, true) + \array_fill_keys($this->right, true);
        }

        return $this->seen;
    }

    /**
     * Sets the code point at $i (inside the text).
     */
    public function set(int $i, int $c): void
    {
        if ($i < 0 || $i > $this->last) {
            throw new \OutOfRangeException(\sprintf('position %d is outside the text (length %d)', $i, $this->last + 1));
        }
        if ($i < $this->gap) {
            $this->left[$i] = $c;
        } else {
            $this->right[$this->last - $i] = $c;
        }
        if ($this->seen !== null) {
            $this->seen[$c] = true;
        }
    }

    /**
     * All code points.
     *
     * @return list<int>
     */
    public function codePoints(): array
    {
        // array_values() of a list gives the same array, without a copy
        if ($this->right === []) {
            return \array_values($this->left);
        }

        return \array_merge(\array_values($this->left), \array_reverse($this->right));
    }

    /**
     * @return list<int>
     */
    public function slice(int $start, int $limit): array
    {
        if ($limit <= $this->gap) {
            return \array_slice($this->left, $start, $limit - $start);
        }
        $start = \max($start, 0);
        $limit = \min($limit, $this->last + 1);
        if ($limit <= $start) {
            return [];
        }
        if ($limit <= $this->gap) {
            return \array_slice($this->left, $start, $limit - $start);
        }
        $right = \array_reverse(\array_slice($this->right, $this->last - $limit + 1, $limit - \max($start, $this->gap)));
        if ($start >= $this->gap) {
            return $right;
        }

        return \array_merge(\array_slice($this->left, $start), $right);
    }

    /**
     * Replaces [$start, $limit) with $replacement.
     *
     * @param array<int, int> $replacement
     */
    public function replace(int $start, int $limit, array $replacement): void
    {
        if ($start < 0 || $limit < $start || $limit > $this->last + 1) {
            throw new \OutOfRangeException(\sprintf('[%d, %d) is not a range of the text (length %d)', $start, $limit, $this->last + 1));
        }
        if ($this->seen !== null) {
            foreach ($replacement as $c) {
                $this->seen[$c] = true;
            }
        }
        // the same length: in place, without moving the gap
        if (\count($replacement) === $limit - $start) {
            foreach ($replacement as $c) {
                if ($start < $this->gap) {
                    $this->left[$start] = $c;
                } else {
                    $this->right[$this->last - $start] = $c;
                }
                ++$start;
            }

            return;
        }

        $delta = \count($replacement) - ($limit - $start);
        if ($this->right === [] && $this->last < self::SHORT) {
            // a short text stays in one array: array_splice() costs less there than moving the gap
            \array_splice($this->left, $start, $limit - $start, $replacement);
            $this->gap += $delta;
            $this->last += $delta;

            return;
        }

        // the gap to $limit, then [$start, $limit) off the end of $left and $replacement onto it
        while ($this->gap < $limit && ($c = \array_pop($this->right)) !== null) {
            $this->left[] = $c;
            ++$this->gap;
        }
        while ($this->gap > $limit && ($c = \array_pop($this->left)) !== null) {
            $this->right[] = $c;
            --$this->gap;
        }
        for ($i = $start; $i < $limit; ++$i) {
            \array_pop($this->left);
        }
        foreach ($replacement as $c) {
            $this->left[] = $c;
        }
        $this->gap += $delta;
        $this->last += $delta;
    }
}
