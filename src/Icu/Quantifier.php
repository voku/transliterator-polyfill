<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * "x*", "x+" and "x?": greedy and possessive, as ICU's Quantifier (no backtracking).
 *
 * @internal
 */
final class Quantifier implements Matcher
{
    public const MAX = 0x7FFFFFFF;

    /** @var Matcher */
    private $matcher;

    /** @var int */
    private $min;

    /** @var int */
    private $max;

    public function __construct(Matcher $matcher, int $min, int $max)
    {
        $this->matcher = $matcher;
        $this->min = $min;
        $this->max = $max;
    }

    public function matches(Text $text, int &$offset, int $limit): bool
    {
        $start = $offset;
        $count = 0;
        while ($count < $this->max) {
            $pos = $offset;
            if (!$this->matcher->matches($text, $offset, $limit)) {
                break;
            }
            ++$count;
            if ($pos === $offset) {
                // zero-width match: don't repeat it forever
                break;
            }
        }
        if ($count >= $this->min) {
            return true;
        }
        $offset = $start;

        return false;
    }

    public function matchesIndexValue(int $v): bool
    {
        return $this->min === 0 || $this->matcher->matchesIndexValue($v);
    }

    public function mayStartWith(int $c): bool
    {
        return $this->min === 0 || $this->matcher->mayStartWith($c);
    }

    /**
     * Quantifier::toPattern().
     */
    public function toPattern(bool $escapeUnprintable = false): string
    {
        $out = $this->matcher->toPattern($escapeUnprintable);
        if ($this->min === 0 && $this->max === 1) {
            return $out . '?';
        }
        if ($this->min === 0 && $this->max === self::MAX) {
            return $out . '*';
        }
        if ($this->min === 1 && $this->max === self::MAX) {
            return $out . '+';
        }

        return $out . '{' . $this->min . ',' . ($this->max !== self::MAX ? $this->max : '') . '}';
    }
}
