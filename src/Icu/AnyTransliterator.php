<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * Any-<target>: splits the text into script runs and runs <script>-<target> on each (ICU's AnyTransliterator).
 *
 * @internal
 */
final class AnyTransliterator extends BaseTransliterator
{
    /** @var string target, with "/variant" */
    private $target;

    /** @var int|null */
    private $targetScript;

    /** @var array<int, BaseTransliterator|null> */
    private $cache = [];

    public function __construct(string $id, string $target, string $variant, ?int $targetScript)
    {
        parent::__construct($id);
        $this->target = $variant === '' ? $target : $target . '/' . $variant;
        $this->targetScript = $targetScript;
    }

    private function getTransliterator(?int $source): ?BaseTransliterator
    {
        if ($source === null || $source === $this->targetScript) {
            return null;
        }
        if (!\array_key_exists($source, $this->cache)) {
            $name = Scripts::getShortName($source);
            // ICU's anytrans.cpp then tries "<source>-Latn;Latn-<target>", but it passes on
            // the error code of the failed first attempt, so that pivot never succeeds:
            // Any-Cyrillic leaves Greek as it is.
            $this->cache[$source] = Registry::createInstance($name . '-' . $this->target, IdParser::FORWARD);
        }

        return $this->cache[$source];
    }

    public function handleTransliterate(Text $text, Position $pos): void
    {
        $allStart = $pos->start;
        $allLimit = $pos->limit;
        $textStart = $pos->contextStart;
        $textLimit = $pos->contextLimit;
        $limit = $textStart;

        // ICU's ScriptRunIterator: Common and Inherited code points join the run around them
        while ($limit !== $textLimit) {
            $scriptCode = null;
            $start = $limit;
            while ($start > $textStart) {
                $s = Scripts::of($text->cp[$start - 1]);
                if ($s === Scripts::COMMON || $s === Scripts::INHERITED) {
                    --$start;
                } else {
                    break;
                }
            }
            while ($limit < $textLimit) {
                $s = Scripts::of($text->cp[$limit]);
                if ($s !== Scripts::COMMON && $s !== Scripts::INHERITED) {
                    if ($scriptCode === null) {
                        $scriptCode = $s;
                    } elseif ($s !== $scriptCode) {
                        break;
                    }
                }
                ++$limit;
            }

            if ($limit <= $allStart) {
                continue;
            }
            $t = $this->getTransliterator($scriptCode);
            if ($t === null) {
                $pos->start = $limit;
                continue;
            }
            $pos->start = \max($allStart, $start);
            $pos->limit = \min($allLimit, $limit);
            $runLimit = $pos->limit;
            $t->filteredTransliterate($text, $pos);
            $delta = $pos->limit - $runLimit;
            $allLimit += $delta;
            $limit += $delta;
            $textLimit += $delta;
            if ($limit >= $allLimit) {
                break;
            }
        }
        $pos->limit = $allLimit;
    }
}
