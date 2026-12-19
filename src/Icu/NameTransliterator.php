<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

use voku\helper\UTF8;

/**
 * Any-Name ("A" => "\N{LATIN CAPITAL LETTER A}") and Name-Any (the reverse), ports of ICU's
 * UnicodeNameTransliterator and NameUnicodeTransliterator.
 *
 * @internal
 */
final class NameTransliterator extends BaseTransliterator
{
    /**
     * @var bool
     */
    private $toName;

    public function __construct(string $id, bool $toName)
    {
        $this->id = $id;
        $this->toName = $toName;
    }

    public function handleTransliterate(Text $text, Position $pos): void
    {
        if ($this->toName) {
            $this->toNames($text, $pos);
        } else {
            $this->fromNames($text, $pos);
        }
    }

    private function toNames(Text $text, Position $pos): void
    {
        $cursor = $pos->start;
        $limit = $pos->limit;
        while ($cursor < $limit) {
            $name = Text::fromString('\\N{' . CharNames::name($text->at($cursor)) . '}');
            $len = $name->length();
            $text->replace($cursor, $cursor + 1, $name->codePoints());
            $cursor += $len;
            $limit += $len - 1;
        }
        $pos->contextLimit += $limit - $pos->limit;
        $pos->limit = $limit;
        $pos->start = $cursor;
    }

    private function fromNames(Text $text, Position $pos): void
    {
        $maxLen = CharNames::maxLength() + 1; // room for a temporary trailing space
        $cursor = $pos->start;
        $limit = $pos->limit;
        $mode = 0; // 0: looking for "\N{", 1: inside the name
        $openPos = -1;
        $name = '';

        while ($cursor < $limit) {
            $c = $text->at($cursor);
            if ($mode === 0) {
                if ($c === 0x5C) {
                    $openPos = $cursor;
                    $i = self::parseOpen($text, $cursor, $limit);
                    if ($i >= 0 && $i < $limit) {
                        $mode = 1;
                        $name = '';
                        $cursor = $i;

                        continue;
                    }
                }
                ++$cursor;

                continue;
            }

            $char = Text::char($c);
            if (Pattern::isWhitespace($char)) {
                // white space runs become one space; leading white space is ignored
                if ($name !== '' && \substr($name, -1) !== ' ') {
                    $name .= ' ';
                    if (\strlen($name) > $maxLen) {
                        $mode = 0;
                    }
                }
                ++$cursor;

                continue;
            }
            if ($c === 0x7D) {
                $lookup = \rtrim($name, ' ') === $name ? $name : \substr($name, 0, -1);
                $found = $lookup === '' ? null : CharNames::fromName($lookup);
                if ($found !== null) {
                    ++$cursor;
                    $text->replace($openPos, $cursor, [$found]);
                    $delta = $cursor - $openPos - 1;
                    $cursor -= $delta;
                    $limit -= $delta;
                }
                // a name that does not exist stays as it is
                $mode = 0;
                $openPos = -1;

                continue;
            }
            if (CharNames::isNameCharacter($char)) {
                $name .= $char;
                if (\strlen($name) >= $maxLen) {
                    $mode = 0;
                }
                ++$cursor;
            } else {
                // reprocess this character outside a name
                $mode = 0;
            }
        }

        $pos->contextLimit += $limit - $pos->limit;
        $pos->limit = $limit;
        $pos->start = $cursor;
    }

    /**
     * ICU_Utility::parsePattern() with "\N~{~" ("~": optional white space): the index after it, or -1.
     */
    private static function parseOpen(Text $text, int $index, int $limit): int
    {
        $pattern = [0x5C, 0x4E, -1, 0x7B, -1];
        $p = 0;
        while ($index < $limit) {
            $c = $text->at($index);
            if ($pattern[$p] === -1) {
                if (Pattern::isWhitespace(Text::char($c))) {
                    ++$index;

                    continue;
                }
                if (++$p === \count($pattern)) {
                    return $index;
                }
            }
            if ($c !== $pattern[$p]) {
                return -1;
            }
            ++$index;
            if (++$p === \count($pattern)) {
                return $index;
            }
        }

        return -1;
    }
}
