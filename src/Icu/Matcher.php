<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * ICU's UnicodeMatcher (non-incremental): matches forward when $offset < $limit, backward when $offset > $limit.
 *
 * @internal
 */
interface Matcher
{
    /**
     * On a match, moves $offset past the matched text and returns true.
     */
    public function matches(Text $text, int &$offset, int $limit): bool;

    /**
     * Whether this can match text whose first code point has $v as its low byte.
     */
    public function matchesIndexValue(int $v): bool;

    /**
     * Whether this can match text that starts with $c (false only if it cannot).
     */
    public function mayStartWith(int $c): bool;

    /**
     * The matcher as rule text (ICU's toPattern()).
     */
    public function toPattern(bool $escapeUnprintable = false): string;
}
