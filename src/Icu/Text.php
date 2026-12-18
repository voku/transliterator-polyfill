<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * The text being transliterated, as code points (ICU's Replaceable).
 *
 * @internal
 */
final class Text
{
    /** @var list<int> */
    public $cp;

    /**
     * @param list<int> $codePoints
     */
    public function __construct(array $codePoints)
    {
        $this->cp = $codePoints;
    }

    public static function fromString(string $string): self
    {
        return new self(Utf8::codePoints($string));
    }

    public function toString(): string
    {
        $out = '';
        foreach ($this->cp as $c) {
            $out .= Utf8::chr($c);
        }

        return $out;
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
     * @param list<int> $replacement
     */
    public function replace(int $start, int $limit, array $replacement): void
    {
        \array_splice($this->cp, $start, $limit - $start, $replacement);
    }
}
