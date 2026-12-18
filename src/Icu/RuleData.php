<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * The matchers and replacers of one rule source, reached through stand-in code points (ICU's TransliterationRuleData).
 *
 * Rule text is kept as code points; a stand-in in [base, base + count(variables)) stands for variables[stand-in - base].
 *
 * @internal
 */
final class RuleData
{
    /** @var int */
    public $base = 0xF000;

    /** @var list<Matcher|Replacer|null> */
    public $variables = [];

    /**
     * @return Matcher|Replacer|null
     */
    public function lookup(int $c)
    {
        $i = $c - $this->base;

        return ($i >= 0 && $i < \count($this->variables)) ? $this->variables[$i] : null;
    }

    public function lookupMatcher(int $c): ?Matcher
    {
        $f = $this->lookup($c);

        return $f instanceof Matcher ? $f : null;
    }

    public function lookupReplacer(int $c): ?Replacer
    {
        $f = $this->lookup($c);

        return $f instanceof Replacer ? $f : null;
    }

    /**
     * Resolves stand-ins: each element is a code point to compare or a Matcher.
     *
     * @param list<int> $pattern
     *
     * @return list<int|Matcher>
     */
    public function matcherElements(array $pattern): array
    {
        $out = [];
        foreach ($pattern as $c) {
            $m = $this->lookupMatcher($c);
            $out[] = $m ?? $c;
        }

        return $out;
    }
}
