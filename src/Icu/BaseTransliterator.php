<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * ICU's Transliterator: an ID, an optional filter, and handleTransliterate() on a Position.
 *
 * Only ICU's non-incremental mode exists here; that is all PHP's Transliterator API uses.
 *
 * @internal
 */
abstract class BaseTransliterator
{
    /** @var string */
    public $id;

    /** @var UnicodeSet|null */
    public $filter;

    public function __construct(string $id, ?UnicodeSet $filter = null)
    {
        $this->id = $id;
        $this->filter = $filter;
    }

    /**
     * Transliterates [$pos->start, $pos->limit), seeing [$pos->contextStart, $pos->contextLimit), and moves
     * $pos->start to $pos->limit; $pos->limit and $pos->contextLimit follow the change in length.
     */
    abstract public function handleTransliterate(Text $text, Position $pos): void;

    /**
     * Runs handleTransliterate() on each run of text that the filter accepts.
     */
    public function filteredTransliterate(Text $text, Position $pos): void
    {
        if ($this->filter === null) {
            $this->handleTransliterate($text, $pos);

            return;
        }
        $filter = $this->filter;
        $globalLimit = $pos->limit;
        while (true) {
            while ($pos->start < $globalLimit && !$filter->contains(($pos->start < $text->gap ? $text->left[$pos->start] : $text->right[$text->last - $pos->start]))) {
                ++$pos->start;
            }
            $pos->limit = $pos->start;
            while ($pos->limit < $globalLimit && $filter->contains(($pos->limit < $text->gap ? $text->left[$pos->limit] : $text->right[$text->last - $pos->limit]))) {
                ++$pos->limit;
            }
            if ($pos->limit === $pos->start) {
                break;
            }
            $limit = $pos->limit;
            $this->handleTransliterate($text, $pos);
            $delta = $pos->limit - $limit;
            if ($pos->start !== $pos->limit) {
                $pos->start = $pos->limit;
            }
            $globalLimit += $delta;
        }
        $pos->limit = $globalLimit;
    }

    /**
     * Transliterates $text[$start, $limit) with nothing around it as context; returns the new limit.
     */
    public function transliterateRange(Text $text, int $start, int $limit): int
    {
        $pos = new Position($start, $start, $limit, $limit);
        $this->filteredTransliterate($text, $pos);

        return $pos->limit;
    }

    public function transliterateString(string $string): string
    {
        $text = Text::fromString($string);
        $this->transliterateRange($text, 0, $text->length());

        return $text->toString();
    }
}
