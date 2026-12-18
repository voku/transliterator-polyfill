<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

use voku\helper\UTF8;

/**
 * Any-Lower, Any-Upper and Any-Title with full case mappings in the root locale (ICU's CaseMapTransliterator and
 * TitlecaseTransliterator).
 *
 * The lower- and uppercase mappings come from voku/portable-utf8 (UTF8::strtolower() / UTF8::strtoupper(): the default
 * mappings of Unicode 15.1 on every PHP version, with or without mbstring), one call per run of characters; only the
 * titlecase mappings that differ from the uppercase ones are our own data. The final sigma, whose context may reach
 * beyond the run, is mapped here.
 *
 * @internal
 */
final class CaseTransliterator extends BaseTransliterator
{
    private const ASCII_UPPER = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    private const ASCII_LOWER = 'abcdefghijklmnopqrstuvwxyz';

    /** @var "lower"|"upper"|"title" */
    private $mode;

    /** @var array<int, string>|null */
    private static $title;

    /** @var array<int, list<int>> the titlecase mappings used so far */
    private static $titleCache = [];

    /** @var UnicodeSet|null */
    private static $cased;

    /** @var UnicodeSet|null */
    private static $ignorable;

    /** @var array<int, int> type() of the code points seen so far */
    private static $types = [];

    /**
     * @param "lower"|"upper"|"title" $mode
     */
    public function __construct(string $id, string $mode)
    {
        parent::__construct($id);
        $this->mode = $mode;
    }

    /**
     * ICU's ucase_getTypeOrIgnorable(): 0 uncased and not case-ignorable, 1 cased, 4 case-ignorable (5 both).
     */
    private static function type(int $c): int
    {
        if (isset(self::$types[$c])) {
            return self::$types[$c];
        }
        if (self::$cased === null) {
            self::$cased = new UnicodeSet(UnicodeProperties::ranges('Cased', null));
            self::$ignorable = new UnicodeSet(UnicodeProperties::ranges('Case_Ignorable', null));
        }
        \assert(self::$ignorable !== null);

        $type = (self::$cased->contains($c) ? 1 : 0) | (self::$ignorable->contains($c) ? 4 : 0);
        if (\count(self::$types) < 4096) {
            self::$types[$c] = $type;
        }

        return $type;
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
     * Whether the code point is mapped one by one here: the Greek capital sigma (final sigma) and the surrogates,
     * which are no UTF-8 and map to themselves.
     */
    private static function isSpecial(int $c): bool
    {
        return $c === 0x3A3 || ($c >= 0xD800 && $c <= 0xDFFF);
    }

    /**
     * Maps [$start, $end) of the text to lower or upper case with one call and returns where the mapped run ends.
     */
    private static function mapRun(Text $text, Position $pos, int $start, int $end, bool $lower): int
    {
        $run = '';
        $ascii = true;
        for ($i = $start; $i < $end; ++$i) {
            $c = $text->cp[$i];
            if ($c < 0x80) {
                $run .= \chr($c);
            } else {
                $run .= Text::char($c);
                $ascii = false;
            }
        }
        if ($ascii) {
            // ASCII (e.g. most words in Any-Title): only A-Z / a-z change, and as many bytes come back
            $mapped = $lower
                ? \strtr($run, self::ASCII_UPPER, self::ASCII_LOWER)
                : \strtr($run, self::ASCII_LOWER, self::ASCII_UPPER);
            if ($mapped === $run) {
                return $end;
            }

            return self::replace($text, $pos, $start, $end, \array_map('\ord', \str_split($mapped)));
        }
        $mapped = $lower ? UTF8::strtolower($run) : UTF8::strtoupper($run);
        if ($mapped === $run) {
            return $end;
        }

        return self::replace($text, $pos, $start, $end, UTF8::codepoints($mapped));
    }

    /**
     * @param list<int> $replacement
     */
    private static function replace(Text $text, Position $pos, int $start, int $end, array $replacement): int
    {
        $text->replace($start, $end, $replacement);
        $delta = \count($replacement) - ($end - $start);
        $pos->limit += $delta;
        $pos->contextLimit += $delta;

        return $start + \count($replacement);
    }

    /**
     * The Greek capital sigma at $i: final sigma after a cased letter, unless one follows.
     */
    private static function lowerSigma(Text $text, int $i, Position $pos): int
    {
        if (!self::isFollowedByCasedLetter($text, $i + 1, 1, $pos->contextStart, $pos->contextLimit)
            && self::isFollowedByCasedLetter($text, $i - 1, -1, $pos->contextStart, $pos->contextLimit)) {
            return 0x3C2;
        }

        return 0x3C3;
    }

    /**
     * @return list<int>
     */
    private static function titleOf(int $c): array
    {
        if (isset(self::$titleCache[$c])) {
            return self::$titleCache[$c];
        }
        if (self::$title === null) {
            /** @var array<int, string> $data */
            $data = require __DIR__ . '/../../resources/unicode/title.php';
            self::$title = $data;
        }
        $string = self::$title[$c] ?? UTF8::strtoupper(Text::char($c));
        $title = UTF8::codepoints($string);
        if (\count(self::$titleCache) < 1000) {
            self::$titleCache[$c] = $title;
        }

        return $title;
    }

    public function handleTransliterate(Text $text, Position $pos): void
    {
        if ($pos->start >= $pos->limit) {
            return;
        }

        $title = $this->mode === 'title';
        $doTitle = $title;
        if ($title) {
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

        $lower = $this->mode !== 'upper';
        $i = $pos->start;
        while ($i < $pos->limit) {
            $c = $text->cp[$i];
            if ($doTitle) {
                $mapped = self::isSpecial($c) && $c !== 0x3A3 ? [$c] : self::titleOf($c);
                $doTitle = self::type($c) === 0;
                $i = $mapped === [$c] ? $i + 1 : self::replace($text, $pos, $i, $i + 1, $mapped);
                continue;
            }
            if (self::isSpecial($c)) {
                if ($c === 0x3A3 && $lower) {
                    $text->cp[$i] = self::lowerSigma($text, $i, $pos);
                }
                $doTitle = $title && self::type($c) === 0;
                ++$i;
                continue;
            }

            // a run up to the next special code point, in Any-Title up to and including the next uncased one
            $end = $i;
            while ($end < $pos->limit && !self::isSpecial($text->cp[$end])) {
                ++$end;
                if ($title && self::type($text->cp[$end - 1]) === 0) {
                    $doTitle = true;
                    break;
                }
            }
            $i = self::mapRun($text, $pos, $i, $end, $lower);
        }
        $pos->start = $i;
    }
}
