<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * ICU's UnicodeReplacer, as the text it puts into a rule's output.
 *
 * @internal
 */
interface Replacer
{
    /**
     * @return list<int>
     */
    public function produce(Text $text): array;

    /**
     * The replacer as rule text (ICU's toReplacerPattern()).
     */
    public function toReplacerPattern(bool $escapeUnprintable = false): string;
}
