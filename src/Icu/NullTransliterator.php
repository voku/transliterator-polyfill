<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * Any-Null: leaves the text as it is.
 *
 * @internal
 */
final class NullTransliterator extends BaseTransliterator
{
    public function handleTransliterate(Text $text, Position $pos): void
    {
        $pos->start = $pos->limit;
    }
}
