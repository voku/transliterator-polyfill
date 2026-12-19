<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * Ordered rules, indexed by the low byte of the first key code point (ICU's TransliterationRuleSet).
 *
 * @internal
 */
final class RuleSet
{
    /** @var list<Rule> */
    private $rules = [];

    /** @var array<int, list<Rule>>|null */
    private $index;

    /** @var array<int, list<Rule>> per code point: the rules of its bin that can match it */
    private $byCodePoint = [];

    public function addRule(Rule $rule): void
    {
        $this->rules[] = $rule;
        $this->index = null;
        $this->byCodePoint = [];
    }

    /**
     * Builds the index; with $checkMasking, a rule that masks a later one in its bin is an error, as in ICU
     * (ICU's own rule files pass this check, so the registry skips it).
     *
     * @throws RuleSyntaxException
     */
    public function freeze(bool $checkMasking = false): void
    {
        // Bins keep the rules' order; a rule whose key starts with a matcher goes into every bin it can match.
        $index = \array_fill(0, 256, []);
        foreach ($this->rules as $r) {
            $v = $r->getIndexValue();
            if ($v >= 0) {
                $index[$v][] = $r;
                continue;
            }
            for ($x = 0; $x < 256; ++$x) {
                if ($r->matchesIndexValue($x)) {
                    $index[$x][] = $r;
                }
            }
        }
        $this->index = $index;
        if (!$checkMasking) {
            return;
        }
        foreach ($index as $bin) {
            $n = \count($bin);
            for ($j = 0; $j < $n - 1; ++$j) {
                for ($k = $j + 1; $k < $n; ++$k) {
                    if ($bin[$j]->masks($bin[$k])) {
                        $e = new RuleSyntaxException('U_RULE_MASK_ERROR', 'a rule masks a later one', RuleSyntaxException::NO_POSITION);
                        $e->preContext = $bin[$j]->toRule();
                        $e->postContext = $bin[$k]->toRule();

                        throw $e;
                    }
                }
            }
        }
    }

    /**
     * Applies the first rule that matches at $pos->start, or moves past one code point.
     */
    public function transliterate(Text $text, Position $pos): void
    {
        $start = $pos->start;
        $c = ($start < $text->gap ? $text->left[$start] : $text->right[$text->last - $start]);
        $rules = $this->byCodePoint[$c] ?? $this->rulesFor($c);
        foreach ($rules as $rule) {
            if ($rule->matchAndReplace($text, $pos)) {
                return;
            }
        }
        ++$pos->start;
    }

    /**
     * ICU tries the rules of the code point's bin in order; the ones that cannot match it are left out here.
     *
     * @return list<Rule>
     */
    private function rulesFor(int $c): array
    {
        if ($this->index === null) {
            $this->freeze();
        }
        \assert($this->index !== null);
        $rules = [];
        foreach ($this->index[$c & 0xFF] as $rule) {
            if ($rule->mayStartWith($c)) {
                $rules[] = $rule;
            }
        }
        if (\count($this->byCodePoint) >= 4096) {
            $this->byCodePoint = [];
        }

        return $this->byCodePoint[$c] = $rules;
    }
}
