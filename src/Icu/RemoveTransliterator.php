<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * Any-Remove: deletes the text.
 *
 * @internal
 */
final class RemoveTransliterator extends BaseTransliterator
{
    public function handleTransliterate(Text $text, Position $pos): void
    {
        $len = $pos->limit - $pos->start;
        $text->replace($pos->start, $pos->limit, []);
        $pos->contextLimit -= $len;
        $pos->limit -= $len;
    }
}
