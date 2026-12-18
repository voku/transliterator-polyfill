<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * One parsed element of a compound ID (ICU's TransliteratorIDParser::SingleID).
 *
 * @internal
 */
final class SingleId
{
    /** @var string canonical ID with filter, e.g. "[:Greek:]Greek-Latin" */
    public $canonId;

    /** @var string ID to look up, e.g. "Greek-Latin"; "" for an inactive "(Foo)" */
    public $basicId;

    /** @var string filter pattern, or "" */
    public $filter = '';

    public function __construct(string $canonId, string $basicId)
    {
        $this->canonId = $canonId;
        $this->basicId = $basicId;
    }
}
