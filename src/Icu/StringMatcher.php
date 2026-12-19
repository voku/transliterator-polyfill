<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * A sequence of code points and matchers; with a segment number it is a "( )" segment that "$n" copies (ICU's StringMatcher).
 *
 * @internal
 */
final class StringMatcher implements Matcher, Replacer
{
    /** @var list<int> */
    private $pattern;

    /** @var RuleData */
    private $data;

    /** @var list<int|Matcher>|null */
    private $elements;

    /** @var int */
    public $segmentNumber;

    /** @var int */
    private $matchStart = -1;

    /** @var int */
    private $matchLimit = 0;

    /**
     * @param list<int> $pattern
     */
    public function __construct(array $pattern, int $segmentNumber, RuleData $data)
    {
        $this->pattern = $pattern;
        $this->segmentNumber = $segmentNumber;
        $this->data = $data;
    }

    /**
     * @return list<int|Matcher>
     */
    private function elements(): array
    {
        if ($this->elements === null) {
            $this->elements = $this->data->matcherElements($this->pattern);
        }

        return $this->elements;
    }

    public function matches(Text $text, int &$offset, int $limit): bool
    {
        $cursor = $offset;
        $elements = $this->elements ?? $this->elements();
        if ($limit < $cursor) {
            for ($i = \count($elements) - 1; $i >= 0; --$i) {
                $e = $elements[$i];
                if (\is_int($e)) {
                    if ($cursor > $limit && $e === ($cursor < $text->gap ? $text->left[$cursor] : $text->right[$text->last - $cursor])) {
                        --$cursor;
                    } else {
                        return false;
                    }
                } elseif (!$e->matches($text, $cursor, $limit)) {
                    return false;
                }
            }
            // Record the match for the first (rightmost) match only, as ICU does when matching backwards.
            if ($this->matchStart < 0) {
                $this->matchStart = $cursor + 1;
                $this->matchLimit = $offset + 1;
            }
        } else {
            foreach ($elements as $e) {
                if (\is_int($e)) {
                    if ($cursor < $limit && $e === ($cursor < $text->gap ? $text->left[$cursor] : $text->right[$text->last - $cursor])) {
                        ++$cursor;
                    } else {
                        return false;
                    }
                } elseif (!$e->matches($text, $cursor, $limit)) {
                    return false;
                }
            }
            $this->matchStart = $offset;
            $this->matchLimit = $cursor;
        }
        $offset = $cursor;

        return true;
    }

    /**
     * The code points any match contains: the literal ones, also in nested segments (not under a quantifier).
     *
     * @return list<int>
     */
    public function requiredCodePoints(): array
    {
        $out = [];
        foreach ($this->elements ?? $this->elements() as $e) {
            if (\is_int($e)) {
                $out[] = $e;
            } elseif ($e instanceof self) {
                foreach ($e->requiredCodePoints() as $c) {
                    $out[] = $c;
                }
            }
        }

        return $out;
    }

    /**
     * @return int|Matcher|null the first code point or matcher of the pattern
     */
    public function firstElement()
    {
        return ($this->elements ?? $this->elements())[0] ?? null;
    }

    public function matchesIndexValue(int $v): bool
    {
        if ($this->pattern === []) {
            return true;
        }
        $e = $this->elements()[0];

        return \is_int($e) ? (($e & 0xFF) === $v) : $e->matchesIndexValue($v);
    }

    public function mayStartWith(int $c): bool
    {
        if ($this->pattern === []) {
            return true;
        }
        $e = $this->elements()[0];

        return \is_int($e) ? $e === $c : $e->mayStartWith($c);
    }

    public function resetMatch(): void
    {
        $this->matchStart = -1;
        $this->matchLimit = 0;
    }

    public function produce(Text $text): array
    {
        if ($this->matchStart >= 0 && $this->matchStart !== $this->matchLimit) {
            return $text->slice($this->matchStart, $this->matchLimit);
        }

        return [];
    }

    /**
     * StringMatcher::toPattern().
     */
    public function toPattern(bool $escapeUnprintable = false): string
    {
        $w = new RuleWriter($escapeUnprintable);
        if ($this->segmentNumber > 0) {
            $w->rule .= '(';
        }
        foreach ($this->pattern as $c) {
            $m = $this->data->lookupMatcher($c);
            if ($m === null) {
                $w->append($c, false);
            } else {
                $w->appendText($m->toPattern($escapeUnprintable), true);
            }
        }
        if ($this->segmentNumber > 0) {
            $w->rule .= ')';
        }

        return $w->flush();
    }

    /**
     * As the output of a rule, a segment is "$n".
     */
    public function toReplacerPattern(bool $escapeUnprintable = false): string
    {
        return '$' . $this->segmentNumber;
    }
}
