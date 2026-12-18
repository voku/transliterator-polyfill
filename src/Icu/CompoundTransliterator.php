<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * Runs transliterators one after the other over the same range (ICU's CompoundTransliterator).
 *
 * @internal
 */
final class CompoundTransliterator extends BaseTransliterator
{
    /** @var list<BaseTransliterator> */
    public $trans;

    /**
     * @param list<BaseTransliterator> $trans
     */
    public function __construct(string $id, array $trans, ?UnicodeSet $filter = null)
    {
        parent::__construct($id, $filter);
        $this->trans = $trans;
    }

    public function handleTransliterate(Text $text, Position $pos): void
    {
        if ($this->trans === []) {
            $pos->start = $pos->limit;

            return;
        }
        $compoundLimit = $pos->limit;
        $compoundStart = $pos->start;
        $delta = 0;
        foreach ($this->trans as $t) {
            $pos->start = $compoundStart;
            $limit = $pos->limit;
            if ($pos->start === $pos->limit) {
                break;
            }
            $t->filteredTransliterate($text, $pos);
            if ($pos->start !== $pos->limit) {
                $pos->start = $pos->limit;
            }
            $delta += $pos->limit - $limit;
        }
        $pos->limit = $compoundLimit + $delta;
    }
}
