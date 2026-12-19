<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

use voku\helper\UTF8;

/**
 * Any-BreakInternal: inserts a space at word boundaries between letters or marks, as Thai-Latin and Khmer-Latin
 * need (ICU's BreakTransliterator).
 *
 * Word boundaries in Thai, Lao, Khmer and Burmese come from ICU's dictionaries, so they need ext-intl's
 * IntlBreakIterator; without it no space is inserted.
 *
 * @internal
 */
final class BreakTransliterator extends BaseTransliterator
{
    /** @var UnicodeSet|null */
    private static $letterOrMark;

    public function handleTransliterate(Text $text, Position $pos): void
    {
        $boundaries = [];
        if (\class_exists(\IntlBreakIterator::class)) {
            if (self::$letterOrMark === null) {
                self::$letterOrMark = UnicodeSet::fromPattern('[[:L:][:M:]]');
            }
            // the iterator counts UTF-8 bytes; map them to code point indexes
            $string = '';
            $byteToIndex = [];
            foreach ($text->codePoints() as $i => $c) {
                $byteToIndex[\strlen($string)] = $i;
                $string .= UTF8::chr($c);
            }
            $byteToIndex[\strlen($string)] = $text->length();

            $bi = \IntlBreakIterator::createWordInstance('en');
            if ($bi !== null) {
                $bi->setText($string);
                $startByte = \array_search($pos->start, $byteToIndex, true);
                $bi->preceding((int) $startByte);
                for ($b = $bi->next(); $b !== \IntlBreakIterator::DONE; $b = $bi->next()) {
                    $boundary = $byteToIndex[$b] ?? null;
                    if ($boundary === null || $boundary >= $pos->limit) {
                        break;
                    }
                    if ($boundary === 0
                        || !self::$letterOrMark->contains($text->at($boundary - 1))
                        || !self::$letterOrMark->contains($text->at($boundary))) {
                        continue;
                    }
                    $boundaries[] = $boundary;
                }
            }
        }

        foreach (\array_reverse($boundaries) as $boundary) {
            $text->replace($boundary, $boundary, [0x20]);
        }
        $delta = \count($boundaries);
        $pos->contextLimit += $delta;
        $pos->limit += $delta;
        $pos->start = $pos->limit;
    }
}
