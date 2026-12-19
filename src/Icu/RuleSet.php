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

    /**
     * @var list<int>|null code points some rules need that the rules never insert: when the text lacks one, those
     *                     rules cannot match (null: not looked at yet)
     */
    private $rare;

    /** @var array<int, list<int>> per rule (spl_object_id), the indexes into $rare it needs */
    private $needs = [];

    /** @var array<int, true> the indexes into $rare of the code points the text never held */
    private $absent = [];

    /** @var string the indexes in $absent, as a key of $byAbsent */
    private $absentKey = '';

    /** @var array<string, array<int, list<Rule>>> the candidate rules by code point for each $absentKey seen */
    private $byAbsent = [];

    public function addRule(Rule $rule): void
    {
        $this->rules[] = $rule;
        $this->index = null;
        $this->byCodePoint = [];
        $this->rare = null;
        $this->byAbsent = [];
        $this->absent = [];
        $this->absentKey = '';
    }

    /**
     * Before the rules run over $text: leaves out the rules that need a code point the text never held, as no rule
     * inserts it (a rule sees only the text).
     */
    public function prepare(Text $text): void
    {
        if ($this->rare === null) {
            $this->findRare();
        }
        if ($this->rare === []) {
            return;
        }
        $seen = $text->seen ?? $text->seen();
        $absent = [];
        $key = '';
        foreach ($this->rare as $i => $c) {
            if (!isset($seen[$c])) {
                $absent[$i] = true;
                $key .= ',' . $i;
            }
        }
        if ($key !== $this->absentKey) {
            $this->byAbsent[$this->absentKey] = $this->byCodePoint;
            $this->byCodePoint = $this->byAbsent[$key] ?? [];
            $this->absentKey = $key;
            $this->absent = $absent;
        }
    }

    private function findRare(): void
    {
        $inserted = [];
        foreach ($this->rules as $rule) {
            $out = $rule->insertedCodePoints();
            if ($out === null) {
                // a function call can insert any code point
                $this->rare = [];

                return;
            }
            foreach ($out as $c) {
                $inserted[$c] = true;
            }
        }
        $rare = [];
        foreach ($this->rules as $rule) {
            $needs = [];
            foreach ($rule->requiredCodePoints() as $c) {
                if (!isset($inserted[$c])) {
                    if (!isset($rare[$c])) {
                        $rare[$c] = \count($rare);
                    }
                    $needs[$rare[$c]] = $rare[$c];
                }
            }
            if ($needs !== []) {
                $this->needs[\spl_object_id($rule)] = \array_values($needs);
            }
        }
        $this->rare = \array_keys($rare);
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
                if ($this->absent !== []) {
                    foreach ($this->needs[\spl_object_id($rule)] ?? [] as $i) {
                        if (isset($this->absent[$i])) {
                            continue 2;
                        }
                    }
                }
                $rules[] = $rule;
            }
        }
        if (\count($this->byCodePoint) >= 4096) {
            $this->byCodePoint = [];
        }

        return $this->byCodePoint[$c] = $rules;
    }
}
