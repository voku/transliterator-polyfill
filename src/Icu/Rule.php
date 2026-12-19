<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * One rule "ante { key } post > output" (ICU's TransliterationRule).
 *
 * @internal
 */
final class Rule
{
    /** @var list<int> pattern = ante + key + post, with stand-ins */
    private $pattern;

    /** @var int */
    private $anteContextLength;

    /** @var int */
    private $keyLength;

    /** @var StringMatcher|null */
    private $anteContext;

    /** @var StringMatcher|null */
    private $key;

    /** @var StringMatcher|null */
    private $postContext;

    /** @var StringReplacer */
    private $output;

    /** @var list<StringMatcher> */
    private $segments;

    /** @var bool */
    private $anchorStart;

    /** @var bool */
    private $anchorEnd;

    /** @var RuleData */
    private $data;

    /**
     * @param list<int>           $input
     * @param list<int>           $output
     * @param list<StringMatcher> $segments
     */
    public function __construct(
        array $input,
        int $anteContextPos,
        int $postContextPos,
        array $output,
        int $cursorPosition,
        int $cursorOffset,
        array $segments,
        bool $anchorStart,
        bool $anchorEnd,
        RuleData $data
    ) {
        $this->data = $data;
        $this->pattern = $input;
        $this->anteContextLength = $anteContextPos < 0 ? 0 : $anteContextPos;
        $this->keyLength = $postContextPos < 0
            ? \count($input) - $this->anteContextLength
            : $postContextPos - $this->anteContextLength;
        if ($cursorPosition < 0) {
            $cursorPosition = \count($output);
        }
        $this->segments = $segments;
        $this->anchorStart = $anchorStart;
        $this->anchorEnd = $anchorEnd;

        $a = $this->anteContextLength;
        $k = $this->keyLength;
        $this->anteContext = $a > 0 ? new StringMatcher(\array_slice($input, 0, $a), 0, $data) : null;
        $this->key = $k > 0 ? new StringMatcher(\array_slice($input, $a, $k), 0, $data) : null;
        $this->postContext = \count($input) - $k - $a > 0 ? new StringMatcher(\array_slice($input, $a + $k), 0, $data) : null;
        $this->output = new StringReplacer($output, $cursorPosition + $cursorOffset, $data);
    }

    /**
     * The low byte of the first key code point, or -1 if the key starts with a matcher or is empty.
     */
    public function getIndexValue(): int
    {
        if ($this->anteContextLength === \count($this->pattern)) {
            return -1;
        }
        $c = $this->pattern[$this->anteContextLength];

        return $this->data->lookupMatcher($c) === null ? ($c & 0xFF) : -1;
    }

    public function matchesIndexValue(int $v): bool
    {
        $m = $this->key ?? $this->postContext;

        return $m === null || $m->matchesIndexValue($v);
    }

    /**
     * Whether the rule can match text whose first code point after the ante context is $c.
     */
    public function mayStartWith(int $c): bool
    {
        $m = $this->key ?? $this->postContext;

        return $m === null || $m->mayStartWith($c);
    }

    /**
     * The code points every match of the rule contains, in its context or its key, but the one it starts with: the
     * rule is only tried at that one.
     *
     * @return list<int>
     */
    public function requiredCodePoints(): array
    {
        $out = [];
        foreach ([$this->anteContext, $this->key, $this->postContext] as $m) {
            if ($m !== null) {
                foreach ($m->requiredCodePoints() as $c) {
                    $out[] = $c;
                }
            }
        }
        $first = $this->key ?? $this->postContext;
        if ($first !== null && \is_int($start = $first->firstElement())) {
            $out = \array_values(\array_diff($out, [$start]));
        }

        return $out;
    }

    /**
     * @return list<int>|null see StringReplacer::insertedCodePoints()
     */
    public function insertedCodePoints(): ?array
    {
        return $this->output->insertedCodePoints();
    }

    public function matchAndReplace(Text $text, Position $pos): bool
    {
        foreach ($this->segments as $segment) {
            $segment->resetMatch();
        }

        $anteLimit = $pos->contextStart - 1;
        $oText = $pos->start - 1;
        if ($this->anteContext !== null && !$this->anteContext->matches($text, $oText, $anteLimit)) {
            return false;
        }
        $minOText = $oText + 1;
        if ($this->anchorStart && $oText !== $anteLimit) {
            return false;
        }

        $oText = $pos->start;
        if ($this->key !== null && !$this->key->matches($text, $oText, $pos->limit)) {
            return false;
        }
        $keyLimit = $oText;

        if ($this->postContext !== null && !$this->postContext->matches($text, $oText, $pos->contextLimit)) {
            return false;
        }
        if ($this->anchorEnd && $oText !== $pos->contextLimit) {
            return false;
        }

        $newStart = 0;
        $newLength = $this->output->replace($text, $pos->start, $keyLimit, $newStart);
        $lenDelta = $newLength - ($keyLimit - $pos->start);
        $oText += $lenDelta;
        $pos->limit += $lenDelta;
        $pos->contextLimit += $lenDelta;
        $pos->start = \max($minOText, \min($oText, $pos->limit, $newStart));

        return true;
    }

    /**
     * TransliterationRule::masks(): whether this rule, coming first, keeps $r2 from ever matching.
     */
    public function masks(self $r2): bool
    {
        // ICU compares UTF-16 strings
        $pattern = self::utf16($this->pattern);
        $pattern2 = self::utf16($r2->pattern);
        $len = \count($pattern);
        $left = \count(self::utf16(\array_slice($this->pattern, 0, $this->anteContextLength)));
        $left2 = \count(self::utf16(\array_slice($r2->pattern, 0, $r2->anteContextLength)));
        $right = $len - $left;
        $right2 = \count($pattern2) - $left2;
        $keyLength = \count(self::utf16(\array_slice($this->pattern, $this->anteContextLength, $this->keyLength)));
        $keyLength2 = \count(self::utf16(\array_slice($r2->pattern, $r2->anteContextLength, $r2->keyLength)));

        // r2.pattern.compare(left2 - left, len, pattern), with UnicodeString's index pinning
        $from = \min(\max(0, $left2 - $left), \count($pattern2));
        $equal = \array_slice($pattern2, $from, \min($len, \count($pattern2) - $from)) === $pattern;

        if ($left === $left2 && $right === $right2 && $keyLength <= $keyLength2 && $equal) {
            return ($this->anchorStart === $r2->anchorStart && $this->anchorEnd === $r2->anchorEnd)
                || (!$this->anchorStart && !$this->anchorEnd)
                || ($r2->anchorStart && $r2->anchorEnd);
        }

        return $left <= $left2 && ($right < $right2 || ($right === $right2 && $keyLength <= $keyLength2)) && $equal;
    }

    /**
     * TransliterationRule::toRule().
     */
    public function toRule(bool $escapeUnprintable = false): string
    {
        $w = new RuleWriter($escapeUnprintable);
        $emitBraces = $this->anteContext !== null || $this->postContext !== null;
        if ($this->anchorStart) {
            $w->rule .= '^';
        }
        $w->appendMatcher($this->anteContext);
        if ($emitBraces) {
            $w->append(0x7B, true);
        }
        $w->appendMatcher($this->key);
        if ($emitBraces) {
            $w->append(0x7D, true);
        }
        $w->appendMatcher($this->postContext);
        if ($this->anchorEnd) {
            $w->rule .= '$';
        }
        $w->appendText(' > ', true);
        $w->appendText($this->output->toReplacerPattern($escapeUnprintable), true);
        $w->append(0x3B, true);

        return $w->flush();
    }

    /**
     * @param list<int> $cps
     *
     * @return list<int>
     */
    private static function utf16(array $cps): array
    {
        $units = [];
        foreach ($cps as $c) {
            if ($c > 0xFFFF) {
                $units[] = 0xD7C0 + ($c >> 10);
                $units[] = 0xDC00 | ($c & 0x3FF);
            } else {
                $units[] = $c;
            }
        }

        return $units;
    }
}
