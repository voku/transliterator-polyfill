<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

use voku\helper\UTF8;

/**
 * Any-Lower, Any-Upper and Any-Title with full case mappings in the root locale (ICU's CaseMapTransliterator and
 * TitlecaseTransliterator).
 *
 * @internal
 */
final class CaseTransliterator extends BaseTransliterator
{
    /** @var string "lower", "upper" or "title" */
    private $mode;

    /** @var array{lower: array<int, string>, upper: array<int, string>, title: array<int, string>}|null */
    private static $maps;

    /** @var UnicodeSet|null */
    private static $cased;

    /** @var UnicodeSet|null */
    private static $ignorable;

    public function __construct(string $id, string $mode)
    {
        parent::__construct($id);
        $this->mode = $mode;
    }

    /**
     * @param 'lower'|'upper'|'title' $kind
     *
     * @return list<int>|null the full mapping, or null if $c maps to itself
     */
    private static function map(string $kind, int $c): ?array
    {
        if (self::$maps === null) {
            self::$maps = require __DIR__ . '/../../resources/unicode/case.php';
        }
        $s = self::$maps[$kind][$c] ?? null;

        return \is_string($s) ? UTF8::codepoints($s) : null;
    }

    /**
     * ICU's ucase_getTypeOrIgnorable(): 0 uncased and not case-ignorable, 1 cased, 4 case-ignorable (5 both).
     */
    private static function type(int $c): int
    {
        if (self::$cased === null) {
            self::$cased = new UnicodeSet(UnicodeProperties::ranges('Cased', null));
            self::$ignorable = new UnicodeSet(UnicodeProperties::ranges('Case_Ignorable', null));
        }
        \assert(self::$ignorable !== null);

        return (self::$cased->contains($c) ? 1 : 0) | (self::$ignorable->contains($c) ? 4 : 0);
    }

    /**
     * Whether a cased letter comes first, skipping case-ignorable ones, going from $from in $dir (+1 or -1) within
     * [$start, $limit).
     */
    private static function isFollowedByCasedLetter(Text $text, int $from, int $dir, int $start, int $limit): bool
    {
        for ($i = $from; $i >= $start && $i < $limit; $i += $dir) {
            $type = self::type($text->cp[$i]);
            if (($type & 4) !== 0) {
                continue;
            }

            return $type !== 0;
        }

        return false;
    }

    /**
     * @return list<int>|null
     */
    private function lower(Text $text, int $i, Position $pos): ?array
    {
        $c = $text->cp[$i];
        if ($c === 0x3A3) {
            // Greek capital sigma: final sigma after a cased letter, unless one follows
            if (!self::isFollowedByCasedLetter($text, $i + 1, 1, $pos->contextStart, $pos->contextLimit)
                && self::isFollowedByCasedLetter($text, $i - 1, -1, $pos->contextStart, $pos->contextLimit)) {
                return [0x3C2];
            }
        }

        return self::map('lower', $c);
    }

    public function handleTransliterate(Text $text, Position $pos): void
    {
        if ($pos->start >= $pos->limit) {
            return;
        }

        $doTitle = true;
        if ($this->mode === 'title') {
            for ($i = $pos->start - 1; $i >= $pos->contextStart; --$i) {
                $type = self::type($text->cp[$i]);
                if ($type > 0) {
                    // ICU counts case-ignorable code points as cased here
                    $doTitle = false;
                    break;
                }
                if ($type === 0) {
                    break;
                }
            }
        }

        $i = $pos->start;
        while ($i < $pos->limit) {
            $c = $text->cp[$i];
            if ($this->mode === 'lower') {
                $mapped = $this->lower($text, $i, $pos);
            } elseif ($this->mode === 'upper') {
                $mapped = self::map('upper', $c);
            } else {
                $mapped = $doTitle ? self::map('title', $c) : $this->lower($text, $i, $pos);
                $doTitle = self::type($c) === 0;
            }
            if ($mapped === null) {
                ++$i;
                continue;
            }
            $text->replace($i, $i + 1, $mapped);
            $delta = \count($mapped) - 1;
            $i += \count($mapped);
            $pos->limit += $delta;
            $pos->contextLimit += $delta;
        }
        $pos->start = $i;
    }
}
