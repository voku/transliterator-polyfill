<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * A set of code points (and strings) in ICU's UnicodeSet pattern syntax, as used by transliteration rules:
 * [a-z], [^abc], [:Lu:], [:^Greek:], \p{ccc=230}, \P{L}, [[:L:]-[a-z]], [[:Lu:]&[:Greek:]], [{ab}c], $variables.
 *
 * Whitespace inside a pattern is ignored (ICU's USET_IGNORE_SPACE, which transliteration rules use).
 *
 * @internal
 */
final class UnicodeSet
{
    /**
     * U+FFFF stands for "end of text" in a set ([z$] in a rule matches "z" or the end of the text).
     */
    public const ETHER = 0xFFFF;

    /**
     * @var list<int>
     */
    private $ranges;

    /**
     * @var list<string> multi-character strings, longest first
     */
    private $strings;

    /**
     * @var array<int, bool>
     */
    private $cache = [];

    /**
     * @param list<int>    $ranges
     * @param list<string> $strings
     */
    public function __construct(array $ranges = [], array $strings = [])
    {
        $this->ranges = $ranges;
        $strings = \array_values(\array_unique($strings));
        \usort($strings, static function (string $a, string $b): int {
            return Utf8::length($b) <=> Utf8::length($a) ?: \strcmp($a, $b);
        });
        $this->strings = $strings;
    }

    /**
     * @param callable(string): (UnicodeSet|string|null)|null $variables looks up "$name" (without "$")
     */
    public static function fromPattern(string $pattern, ?callable $variables = null): self
    {
        $chars = Utf8::chars($pattern);
        $pos = 0;
        $set = self::parse($chars, $pos, $variables);
        Pattern::skipWhitespace($chars, $pos);
        if ($pos !== \count($chars)) {
            throw new \InvalidArgumentException('unexpected text after the set in "' . $pattern . '"');
        }

        return $set;
    }

    /**
     * Whether a set starts at $pos: "[", "\p{", "\P{" or "\N{".
     *
     * @param list<string> $chars
     */
    public static function startsAt(array $chars, int $pos): bool
    {
        $c = $chars[$pos] ?? '';

        return $c === '['
            || ($c === '\\' && (($chars[$pos + 1] ?? '') === 'p' || ($chars[$pos + 1] ?? '') === 'P'));
    }

    /**
     * Parses a set starting at $chars[$pos] ("[", "[:", "\p{" or "\P{") and moves $pos past it.
     *
     * @param list<string>                                  $chars
     * @param callable(string): (UnicodeSet|string|null)|null $variables
     */
    public static function parse(array $chars, int &$pos, ?callable $variables = null): self
    {
        $c = $chars[$pos] ?? '';
        if ($c === '\\' || ($c === '[' && ($chars[$pos + 1] ?? '') === ':')) {
            return self::parseProperty($chars, $pos);
        }
        if ($c !== '[') {
            throw new \InvalidArgumentException('a set must start with "[" at offset ' . $pos);
        }
        ++$pos;

        $invert = false;
        Pattern::skipWhitespace($chars, $pos);
        if (($chars[$pos] ?? '') === '^') {
            $invert = true;
            ++$pos;
        }

        $ranges = [];
        $strings = [];
        /** @var int|null $pending a single code point that may still become the start of a range */
        $pending = null;
        /** @var string|null $operator "-" or "&" before the next set */
        $operator = null;
        $first = true;

        $addPending = static function () use (&$pending, &$ranges): void {
            if ($pending !== null) {
                $ranges = RangeSet::union($ranges, [$pending, $pending]);
                $pending = null;
            }
        };

        while (true) {
            Pattern::skipWhitespace($chars, $pos);
            if (!isset($chars[$pos])) {
                throw new \InvalidArgumentException('unterminated set');
            }
            $c = $chars[$pos];

            if ($c === ']') {
                ++$pos;
                if ($operator === '-') {
                    // a trailing "-" is literal: [a-]
                    $addPending();
                    $ranges = RangeSet::union($ranges, [0x2D, 0x2D]);
                } elseif ($operator !== null) {
                    throw new \InvalidArgumentException('"&" must be followed by a set');
                }
                $addPending();
                break;
            }

            $nested = null;
            if (self::startsAt($chars, $pos)) {
                $nested = self::parse($chars, $pos, $variables);
            } elseif ($c === '$' && Pattern::isIdentifierStart($chars[$pos + 1] ?? '')) {
                $name = Pattern::readIdentifier($chars, $pos);
                $value = $variables !== null ? $variables($name) : null;
                if ($value === null) {
                    throw new \InvalidArgumentException('undefined variable "$' . $name . '"');
                }
                if ($value instanceof self) {
                    $nested = $value;
                } else {
                    $addPending();
                    foreach (Utf8::codePoints($value) as $cp) {
                        $ranges = RangeSet::union($ranges, [$cp, $cp]);
                    }
                    $first = false;
                    continue;
                }
            }

            if ($nested !== null) {
                $addPending();
                if ($operator === '-') {
                    $ranges = RangeSet::difference($ranges, $nested->ranges);
                    $strings = \array_values(\array_diff($strings, $nested->strings));
                } elseif ($operator === '&') {
                    $ranges = RangeSet::intersect($ranges, $nested->ranges);
                    $strings = \array_values(\array_intersect($strings, $nested->strings));
                } else {
                    $ranges = RangeSet::union($ranges, $nested->ranges);
                    $strings = \array_merge($strings, $nested->strings);
                }
                $operator = null;
                $first = false;
                continue;
            }

            if ($c === '-' && !$first && $operator === null) {
                ++$pos;
                Pattern::skipWhitespace($chars, $pos);
                $next = $chars[$pos] ?? '';
                if ($pending !== null && $next !== ']' && !self::startsAt($chars, $pos) && $next !== '$') {
                    $end = self::readCodePoint($chars, $pos);
                    if ($end < $pending) {
                        throw new \InvalidArgumentException('invalid range in set');
                    }
                    $ranges = RangeSet::union($ranges, [$pending, $end]);
                    $pending = null;
                } else {
                    $operator = '-';
                }
                continue;
            }

            if ($c === '&' && !$first && $operator === null) {
                ++$pos;
                $operator = '&';
                continue;
            }

            if ($c === '{') {
                $addPending();
                ++$pos;
                $string = '';
                while (($chars[$pos] ?? '}') !== '}') {
                    if (Pattern::isWhitespace($chars[$pos])) {
                        ++$pos;
                        continue;
                    }
                    $string .= Utf8::chr(self::readCodePoint($chars, $pos));
                }
                ++$pos;
                if (Utf8::length($string) === 1) {
                    $cp = Utf8::ord($string);
                    $ranges = RangeSet::union($ranges, [$cp, $cp]);
                } elseif ($string !== '') {
                    $strings[] = $string;
                }
                $first = false;
                continue;
            }

            if ($c === '$') {
                // "$" not followed by a name: the end-of-text anchor
                ++$pos;
                $addPending();
                $pending = self::ETHER;
                $first = false;
                continue;
            }

            if ($operator !== null) {
                throw new \InvalidArgumentException('"' . $operator . '" must be followed by a set');
            }

            $cp = self::readCodePoint($chars, $pos);
            $addPending();
            $pending = $cp;
            $first = false;
        }

        if ($invert) {
            $ranges = RangeSet::complement($ranges);
            $strings = [];
        }

        return new self($ranges, $strings);
    }

    public function contains(int $cp): bool
    {
        if (!isset($this->cache[$cp])) {
            $this->cache[$cp] = RangeSet::contains($this->ranges, $cp);
        }

        return $this->cache[$cp];
    }

    /**
     * @return list<int>
     */
    public function ranges(): array
    {
        return $this->ranges;
    }

    /**
     * @return list<string>
     */
    public function strings(): array
    {
        return $this->strings;
    }

    public function isEmpty(): bool
    {
        return $this->ranges === [] && $this->strings === [];
    }

    /**
     * @param list<string> $chars
     */
    private static function parseProperty(array $chars, int &$pos): self
    {
        $negate = false;
        if ($chars[$pos] === '[') {
            // [:name:] or [:^name:]
            $pos += 2;
            if (($chars[$pos] ?? '') === '^') {
                $negate = true;
                ++$pos;
            }
            $body = '';
            while (isset($chars[$pos]) && !($chars[$pos] === ':' && ($chars[$pos + 1] ?? '') === ']')) {
                $body .= $chars[$pos++];
            }
            if (!isset($chars[$pos])) {
                throw new \InvalidArgumentException('unterminated [: property');
            }
            $pos += 2;
        } else {
            // \p{name} or \P{name}
            $negate = $chars[$pos + 1] === 'P';
            $pos += 2;
            if (($chars[$pos] ?? '') !== '{') {
                throw new \InvalidArgumentException('\p must be followed by "{"');
            }
            ++$pos;
            $body = '';
            while (isset($chars[$pos]) && $chars[$pos] !== '}') {
                $body .= $chars[$pos++];
            }
            if (!isset($chars[$pos])) {
                throw new \InvalidArgumentException('unterminated \p{');
            }
            ++$pos;
            if (\strpos($body, '^') === 0) {
                $negate = !$negate;
                $body = \substr($body, 1);
            }
        }

        $parts = \preg_split('/[=≠]/u', $body, 2) ?: [$body];
        $ranges = UnicodeProperties::ranges(\trim($parts[0]), isset($parts[1]) ? \trim($parts[1]) : null);
        if (\strpos($body, '≠') !== false) {
            $negate = !$negate;
        }

        return new self($negate ? RangeSet::complement($ranges) : $ranges);
    }

    /**
     * @param list<string> $chars
     */
    private static function readCodePoint(array $chars, int &$pos): int
    {
        if (($chars[$pos] ?? '') === '\\') {
            return Pattern::readEscape($chars, $pos);
        }
        if (!isset($chars[$pos])) {
            throw new \InvalidArgumentException('unexpected end of pattern');
        }

        return Utf8::ord($chars[$pos++]);
    }
}
