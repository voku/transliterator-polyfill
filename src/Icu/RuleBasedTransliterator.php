<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * Applies one rule set (ICU's RuleBasedTransliterator).
 *
 * @internal
 */
final class RuleBasedTransliterator extends BaseTransliterator
{
    /** @var RuleSet */
    private $ruleSet;

    public function __construct(string $id, RuleSet $ruleSet, ?UnicodeSet $filter = null)
    {
        parent::__construct($id, $filter);
        $this->ruleSet = $ruleSet;
    }

    public function handleTransliterate(Text $text, Position $pos): void
    {
        // A rule like "a > b | a" never ends; ICU stops after 16 steps per code point.
        $loopLimit = ($pos->limit - $pos->start) << 4;
        $loopCount = 0;
        $this->ruleSet->prepare($text);
        while ($pos->start < $pos->limit && $loopCount <= $loopLimit) {
            $this->ruleSet->transliterate($text, $pos);
            ++$loopCount;
        }
    }
}
