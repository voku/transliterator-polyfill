<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

use voku\helper\UTF8;

/**
 * A set of code points (and strings) in ICU's UnicodeSet pattern syntax, as used by transliteration rules:
 * [a-z], [^abc], [:Lu:], [:^Greek:], \p{ccc=230}, \P{L}, [[:L:]-[a-z]], [[:Lu:]&[:Greek:]], [{ab}c], $variables.
 *
 * Whitespace inside a pattern is ignored (ICU's USET_IGNORE_SPACE, which transliteration rules use).
 *
 * @internal
 */
final class UnicodeSet implements Matcher
{
    /**
     * U+FFFF stands for "end of text" in a set ([z$] in a rule matches "z" or the end of the text).
     */
    public const ETHER = 0xFFFF;

    private const NONE_OF_64 = '0000000000000000000000000000000000000000000000000000000000000000';

    /** A block with no code point of the set: most blocks are such ones, and share this string. */
    private const NONE_OF_256 = self::NONE_OF_64 . self::NONE_OF_64 . self::NONE_OF_64 . self::NONE_OF_64;

    /**
     * @var list<int>
     */
    private $ranges;

    /**
     * @var list<string> multi-character strings, longest first
     */
    private $strings;

    /**
     * "1" for each code point in the set and "0" for each other one, in blocks of 256, by $cp >> 8. Built when a text
     * first needs the block: the rules for Chinese test hundreds of sets for each character, and an array entry for
     * each result took 200 MB for all characters.
     *
     * @var array<int, string>
     */
    private $blocks = [];

    /** @var list<list<int>>|null */
    private $stringCodePoints;

    /**
     * The pattern this set was parsed from, for toPattern().
     *
     * @var string|null
     */
    public $pattern;

    /**
     * @param list<int>    $ranges
     * @param list<string> $strings
     */
    public function __construct(array $ranges = [], array $strings = [])
    {
        $this->ranges = $ranges;
        $strings = \array_values(\array_unique($strings));
        \usort($strings, static function (string $a, string $b): int {
            return UTF8::strlen($b) <=> UTF8::strlen($a) ?: \strcmp($a, $b);
        });
        $this->strings = $strings;
    }

    /**
     * @param callable(string): (UnicodeSet|string|null)|null $variables looks up "$name" (without "$")
     */
    public static function fromPattern(string $pattern, ?callable $variables = null): self
    {
        $chars = UTF8::str_split($pattern);
        $pos = 0;
        $set = self::parse($chars, $pos, $variables);
        Pattern::skipWhitespace($chars, $pos);
        if ($pos !== \count($chars)) {
            throw new \InvalidArgumentException('unexpected text after the set in "' . $pattern . '"');
        }

        return $set;
    }

    /**
     * Whether a set starts at $pos: "[", "\p", "\P" or "\N".
     *
     * @param list<string> $chars
     */
    public static function startsAt(array $chars, int $pos): bool
    {
        $c = $chars[$pos] ?? '';

        // UnicodeSet::resemblesPattern(): "[" needs a character after it, "\\p", "\\P" and "\\N" four more
        return ($c === '[' && isset($chars[$pos + 1]))
            || ($c === '\\' && isset($chars[$pos + 4]) && ($chars[$pos + 1] === 'p' || $chars[$pos + 1] === 'P' || $chars[$pos + 1] === 'N'));
    }

    /**
     * Parses a set starting at $chars[$pos] ("[", "[:", "\p{", "\P{" or "\N{") and moves $pos past it.
     *
     * @param list<string>                                  $chars
     * @param callable(string): (UnicodeSet|string|null)|null $variables
     */
    public static function parse(array $chars, int &$pos, ?callable $variables = null): self
    {
        $start = $pos;
        $set = self::doParse($chars, $pos, $variables);
        $set->pattern = self::rebuildPattern(\array_slice($chars, $start, $pos - $start));

        return $set;
    }

    /**
     * Approximates the pattern ICU rebuilds while parsing: the source without white space, except inside
     * property expressions.
     *
     * @param list<string> $chars
     */
    private static function rebuildPattern(array $chars): string
    {
        $out = '';
        $inProperty = false;
        $count = \count($chars);
        for ($i = 0; $i < $count; ++$i) {
            $c = $chars[$i];
            if ($c === '\\' && $i + 1 < $count) {
                $out .= $c . $chars[++$i];
                if (!$inProperty && ($chars[$i] === 'p' || $chars[$i] === 'P' || $chars[$i] === 'N')) {
                    $inProperty = true;
                }
                continue;
            }
            if (!$inProperty && $c === '[' && ($chars[$i + 1] ?? '') === ':') {
                $inProperty = true;
            } elseif ($inProperty && ($c === '}' || ($c === ']' && \substr($out, -1) === ':'))) {
                $inProperty = false;
            } elseif (!$inProperty && Pattern::isWhitespace($c)) {
                continue;
            }
            $out .= $c;
        }

        return $out;
    }

    /**
     * @param list<string>                                    $chars
     * @param callable(string): (UnicodeSet|string|null)|null $variables
     */
    private static function doParse(array $chars, int &$pos, ?callable $variables = null): self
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
        /** @var bool $lastIsSet whether the last item was a set: only a set can come before "&" */
        $lastIsSet = false;
        /** @var int $shift how much longer $chars got by the text of variables */
        $shift = 0;
        /** @var int $substituted the end of the last variable's text: no "$name" inside it */
        $substituted = 0;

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
            } elseif ($c === '$' && $variables !== null && $pos >= $substituted
                && Pattern::isIdentifierStart($chars[$pos + 1] ?? '', true)
            ) {
                $nested = self::readVariable($chars, $pos, $shift, $substituted, $variables);
                if ($nested === null) {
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
                $lastIsSet = true;
                continue;
            }

            if ($c === '-' && !$first && $operator === null) {
                ++$pos;
                Pattern::skipWhitespace($chars, $pos);
                if ($variables !== null && $pos >= $substituted && ($chars[$pos] ?? '') === '$'
                    && Pattern::isIdentifierStart($chars[$pos + 1] ?? '', true)
                ) {
                    // the text of a variable can end a range; a set after "-" is read again below
                    $reference = $pos;
                    if (self::readVariable($chars, $pos, $shift, $substituted, $variables) !== null) {
                        $pos = $reference;
                    }
                }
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

            if ($c === '^') {
                // UnicodeSet::applyPattern(): "^" is special only right after "["
                throw new \InvalidArgumentException('"^" inside a set');
            }

            if ($c === '&') {
                if (!$lastIsSet || $operator !== null) {
                    // UnicodeSet::applyPattern(): "'&' not after set"
                    throw new \InvalidArgumentException('"&" not after a set');
                }
                ++$pos;
                $operator = '&';
                continue;
            }
            $lastIsSet = false;

            if ($c === '{') {
                $addPending();
                ++$pos;
                $string = '';
                while (($chars[$pos] ?? '}') !== '}') {
                    if (Pattern::isWhitespace($chars[$pos])) {
                        ++$pos;
                        continue;
                    }
                    $string .= UTF8::chr(self::readCodePoint($chars, $pos));
                }
                ++$pos;
                if (UTF8::strlen($string) === 1) {
                    $cp = UTF8::ord($string);
                    $ranges = RangeSet::union($ranges, [$cp, $cp]);
                } elseif ($string !== '') {
                    $strings[] = $string;
                }
                $first = false;
                continue;
            }

            if ($c === '$') {
                // "$]" is the end-of-text anchor; any other "$" not followed by a variable name is literal
                // without variables (filters in IDs) and an error in rules, like UnicodeSet::applyPattern()
                $next = $pos + 1;
                Pattern::skipWhitespace($chars, $next);
                if (($chars[$next] ?? '') === ']' && $operator === null) {
                    $pos = $next;
                    $addPending();
                    $pending = self::ETHER;
                    $first = false;
                    continue;
                }
                if ($variables !== null && $pos >= $substituted) {
                    throw new \InvalidArgumentException('unquoted "$" at offset ' . $pos);
                }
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
        // the caller's offset, in $chars without the text of variables
        $pos -= $shift;

        return new self($ranges, $strings);
    }

    /**
     * Reads "$name" at $pos: a set is returned (and $pos is after the name); text goes into $chars in place of the
     * reference, to be read as if it stood there, as ICU's RuleCharacterIterator does (and null is returned).
     *
     * @param list<string>                             $chars
     * @param callable(string): (UnicodeSet|string|null) $variables
     */
    private static function readVariable(array &$chars, int &$pos, int &$shift, int &$substituted, callable $variables): ?self
    {
        $reference = $pos;
        $name = Pattern::readIdentifier($chars, $pos);
        $value = $variables($name);
        if ($value === null) {
            throw new \InvalidArgumentException('undefined variable "$' . $name . '"');
        }
        if ($value instanceof self) {
            return $value;
        }
        $text = $value === '' ? [] : UTF8::str_split($value);
        \array_splice($chars, $reference, $pos - $reference, $text);
        $shift += \count($text) - ($pos - $reference);
        $pos = $reference;
        $substituted = $reference + \count($text);

        return null;
    }

    public function contains(int $cp): bool
    {
        return ($this->blocks[$cp >> 8] ?? $this->buildBlock($cp >> 8))[$cp & 0xFF] === '1';
    }

    private function buildBlock(int $number): string
    {
        $ranges = $this->ranges;
        $next = $number << 8;
        $end = $next + 0xFF;

        // binary search: the first range that does not end before the block
        $low = 0;
        $high = \count($ranges) >> 1;
        while ($low < $high) {
            $mid = ($low + $high) >> 1;
            if ($ranges[$mid * 2 + 1] < $next) {
                $low = $mid + 1;
            } else {
                $high = $mid;
            }
        }

        $block = '';
        for ($i = $low * 2, $n = \count($ranges); $i < $n && $ranges[$i] <= $end; $i += 2) {
            $from = \max($ranges[$i], $next);
            $to = \min($ranges[$i + 1], $end);
            $block .= \str_repeat('0', $from - $next) . \str_repeat('1', $to - $from + 1);
            $next = $to + 1;
        }

        return $this->blocks[$number] = $block === '' ? self::NONE_OF_256 : $block . \str_repeat('0', $end + 1 - $next);
    }

    /**
     * Matches one code point of the set, or the longest of its strings; at the end of the text ($offset === $limit) a
     * set with U+FFFF ("$") matches without moving.
     */
    public function matches(Text $text, int &$offset, int $limit): bool
    {
        if ($offset === $limit) {
            return $this->contains(self::ETHER);
        }
        $forward = $offset < $limit;
        if ($this->strings !== []) {
            if ($this->stringCodePoints === null) {
                $this->stringCodePoints = [];
                foreach ($this->strings as $string) {
                    $this->stringCodePoints[] = UTF8::codepoints($string);
                }
            }
            // longest first
            foreach ($this->stringCodePoints as $trial) {
                $n = \count($trial);
                if ($forward) {
                    if ($limit - $offset < $n) {
                        continue;
                    }
                    for ($i = 0; $i < $n; ++$i) {
                        if ($text->at($offset + $i) !== $trial[$i]) {
                            continue 2;
                        }
                    }
                    $offset += $n;
                } else {
                    if ($offset - $limit < $n) {
                        continue;
                    }
                    for ($i = 0; $i < $n; ++$i) {
                        if ($text->at($offset - $i) !== $trial[$n - 1 - $i]) {
                            continue 2;
                        }
                    }
                    $offset -= $n;
                }

                return true;
            }
        }
        $c = $offset < $text->gap ? $text->left[$offset] : $text->right[$text->last - $offset];
        if (($this->blocks[$c >> 8] ?? $this->buildBlock($c >> 8))[$c & 0xFF] === '1') {
            $offset += $forward ? 1 : -1;

            return true;
        }

        return false;
    }

    public function matchesIndexValue(int $v): bool
    {
        $ranges = $this->ranges;
        for ($i = 0, $n = \count($ranges); $i < $n; $i += 2) {
            $low = $ranges[$i];
            $high = $ranges[$i + 1];
            if (($low & ~0xFF) === ($high & ~0xFF)) {
                if (($low & 0xFF) <= $v && $v <= ($high & 0xFF)) {
                    return true;
                }
            } elseif (($low & 0xFF) <= $v || $v <= ($high & 0xFF)) {
                return true;
            }
        }
        foreach ($this->strings as $string) {
            if ((UTF8::ord($string) & 0xFF) === $v) {
                return true;
            }
        }

        return false;
    }

    public function mayStartWith(int $c): bool
    {
        if ($this->contains($c)) {
            return true;
        }
        foreach ($this->strings as $string) {
            if ($string === '' || UTF8::ord($string) === $c) {
                return true;
            }
        }

        return false;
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
     * A property set as ICU's UnicodeSet::applyPropertyPattern() reads it: "[:name:]", "[:^name=value:]",
     * "\p{name}", "\P{name=value}" or "\N{character name}" (the same as "[:na=character name:]").
     *
     * @param list<string> $chars
     */
    private static function parseProperty(array $chars, int &$pos): self
    {
        $negate = false;
        $isName = false;
        if ($chars[$pos] === '[') {
            $pos += 2;
            Pattern::skipWhitespace($chars, $pos);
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
            $negate = $chars[$pos + 1] === 'P';
            $isName = $chars[$pos + 1] === 'N';
            $pos += 2;
            Pattern::skipWhitespace($chars, $pos);
            if (($chars[$pos] ?? '') !== '{') {
                throw new \InvalidArgumentException('\\' . $chars[$pos - 1] . ' must be followed by "{"');
            }
            ++$pos;
            $body = '';
            while (isset($chars[$pos]) && $chars[$pos] !== '}') {
                $body .= $chars[$pos++];
            }
            if (!isset($chars[$pos])) {
                throw new \InvalidArgumentException('unterminated property');
            }
            ++$pos;
        }

        if ($isName) {
            $ranges = UnicodeProperties::ranges('na', $body);
        } else {
            $equals = \strpos($body, '=');
            $ranges = $equals === false
                ? UnicodeProperties::ranges($body, null)
                : UnicodeProperties::ranges(\substr($body, 0, $equals), \substr($body, $equals + 1));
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

        return UTF8::ord($chars[$pos++]);
    }

    /**
     * UnicodeSet::toPattern(): the parsed pattern, or one generated from the ranges.
     */
    public function toPattern(bool $escapeUnprintable = false): string
    {
        if ($this->pattern !== null) {
            $out = '';
            $backslashes = 0;
            foreach (UTF8::codepoints($this->pattern) as $c) {
                if ($escapeUnprintable ? RuleWriter::isUnprintable($c) : self::shouldAlwaysBeEscaped($c)) {
                    if ($backslashes % 2 === 1) {
                        $out = \substr($out, 0, -1);
                    }
                    $out .= RuleWriter::escape($c);
                    $backslashes = 0;
                } else {
                    $out .= UTF8::chr($c);
                    $backslashes = $c === 0x5C ? $backslashes + 1 : 0;
                }
            }

            return $out;
        }

        $out = '[';
        $ranges = $this->ranges;
        $count = \count($ranges);
        $i = 0;
        if ($count >= 4 && $ranges[0] === 0 && $ranges[$count - 1] === 0x10FFFF && $this->strings === []) {
            // the complement is shorter
            $out .= '^';
            $complement = [];
            for ($j = 1; $j + 1 < $count; $j += 2) {
                $complement[] = $ranges[$j] + 1;
                $complement[] = $ranges[$j + 1] - 1;
            }
            $ranges = $complement;
            $count = \count($ranges);
        }
        for (; $i < $count; $i += 2) {
            $out .= self::appendToPattern($ranges[$i], $escapeUnprintable);
            if ($ranges[$i] !== $ranges[$i + 1]) {
                if ($ranges[$i] + 1 !== $ranges[$i + 1] || $ranges[$i] === 0xDBFF) {
                    $out .= '-';
                }
                $out .= self::appendToPattern($ranges[$i + 1], $escapeUnprintable);
            }
        }
        foreach ($this->strings as $string) {
            $out .= '{';
            foreach (UTF8::codepoints($string) as $c) {
                $out .= self::appendToPattern($c, $escapeUnprintable);
            }
            $out .= '}';
        }

        return $out . ']';
    }

    private static function appendToPattern(int $c, bool $escapeUnprintable): string
    {
        if ($escapeUnprintable ? RuleWriter::isUnprintable($c) : self::shouldAlwaysBeEscaped($c)) {
            return RuleWriter::escape($c);
        }
        $char = Text::char($c);
        if (\strpos('[]-^&\\{}:$', $char) !== false || Pattern::isWhitespace($char)) {
            return '\\' . $char;
        }

        return $char;
    }

    private static function shouldAlwaysBeEscaped(int $c): bool
    {
        return $c < 0x20 || ($c >= 0x7F && $c <= 0x9F) || ($c >= 0xD800 && $c <= 0xDFFF)
            || ($c >= 0xFDD0 && $c <= 0xFDEF) || ($c & 0xFFFE) === 0xFFFE || $c > 0x10FFFF;
    }
}
