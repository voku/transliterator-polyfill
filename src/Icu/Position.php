<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * ICU's UTransPosition, in code points: rules see [contextStart, contextLimit) and change [start, limit).
 *
 * @internal
 */
final class Position
{
    /** @var int */
    public $contextStart;

    /** @var int */
    public $start;

    /** @var int */
    public $limit;

    /** @var int */
    public $contextLimit;

    public function __construct(int $contextStart, int $start, int $limit, int $contextLimit)
    {
        $this->contextStart = $contextStart;
        $this->start = $start;
        $this->limit = $limit;
        $this->contextLimit = $contextLimit;
    }
}
