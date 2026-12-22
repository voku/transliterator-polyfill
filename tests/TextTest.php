<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

use Voku\Transliterator\Icu\Text;

/**
 * Text is a gap buffer; these tests compare it with a plain array on random changes, on short texts (one array)
 * and long ones (the gap moves).
 *
 * @internal
 */
final class TextTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @return array<string, array{int, int}>
     */
    public static function provideSizes(): array
    {
        return [
            'short' => [20, 1],
            'around the short limit' => [250, 2],
            'long' => [1000, 3],
        ];
    }

    /**
     * @dataProvider provideSizes
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideSizes')]
    public function testRandomChangesMatchAnArray(int $size, int $seed): void
    {
        \mt_srand($seed);
        $expected = [];
        for ($i = 0; $i < $size; ++$i) {
            $expected[] = \mt_rand(0x61, 0x7A);
        }
        $text = new Text($expected);

        for ($step = 0; $step < 2000; ++$step) {
            $length = \count($expected);
            $start = \mt_rand(0, $length);
            $limit = \min($length, $start + \mt_rand(0, 3));
            switch (\mt_rand(0, 4)) {
                case 0:
                    // the same length
                    $replacement = \array_fill(0, $limit - $start, \mt_rand(0x41, 0x5A));
                    break;
                case 1:
                    $replacement = [];
                    break;
                default:
                    $replacement = \array_fill(0, \mt_rand(0, 4), \mt_rand(0x41, 0x5A));
            }
            \array_splice($expected, $start, $limit - $start, $replacement);
            $text->replace($start, $limit, $replacement);

            $i = \mt_rand(-1, \count($expected));
            static::assertSame($expected[$i] ?? 0xFFFF, $text->at($i), 'at(' . $i . ') after step ' . $step);
            static::assertSame($expected[$i] ?? null, $text->get($i));
            $sliceStart = \mt_rand(0, \count($expected));
            $sliceLimit = \mt_rand($sliceStart, \count($expected));
            static::assertSame(\array_slice($expected, $sliceStart, $sliceLimit - $sliceStart), $text->slice($sliceStart, $sliceLimit));
            if (\count($expected) > 0 && \mt_rand(0, 9) === 0) {
                $i = \mt_rand(0, \count($expected) - 1);
                $expected[$i] = 0x2A;
                $text->set($i, 0x2A);
            }
        }

        static::assertSame(\count($expected), $text->length());
        static::assertSame($expected, $text->codePoints());
        static::assertSame(\implode('', \array_map('chr', $expected)), Text::encode($text->codePoints()));
    }

    /**
     * @return array<string, array{array<int, int>, string|null}>
     */
    public static function provideCodePoints(): array
    {
        // more than UTF8::string() takes one by one
        $long = \array_fill(0, 40, 0x4E00);
        $longString = \str_repeat("\u{4E00}", 40);

        return [
            'empty' => [[], ''],
            'ASCII' => [[0x61, 0x0, 0x62], "a\0b"],
            'BMP' => [[0x61, 0xE9, 0x4E00, 0xFFFF], "a\u{E9}\u{4E00}\u{FFFF}"],
            'supplementary' => [[0x1F600, 0x10FFFF], "\u{1F600}\u{10FFFF}"],
            'surrogate pair' => [[0xD83D, 0xDE00], "\u{1F600}"],
            'two surrogate pairs' => [[0xD83D, 0xDE00, 0xD83D, 0xDE01], "\u{1F600}\u{1F601}"],
            'surrogate pair in a long text' => [\array_merge($long, [0xD83D, 0xDE00], $long), $longString . "\u{1F600}" . $longString],
            'high surrogate' => [[0x61, 0xD83D], null],
            'high surrogate before a letter' => [[0xD83D, 0x61], null],
            'low surrogate' => [[0xDE00, 0x61], null],
            'surrogates in the wrong order' => [[0xDE00, 0xD83D], null],
            'high surrogate before a pair' => [[0xD83D, 0xD83D, 0xDE00], null],
            'low surrogate after a pair' => [[0xD83D, 0xDE00, 0xDE00], null],
            'low surrogate in a long text' => [\array_merge($long, [0xDE00], $long), null],
        ];
    }

    /**
     * @dataProvider provideCodePoints
     *
     * @param array<int, int> $codePoints
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideCodePoints')]
    public function testEncode(array $codePoints, ?string $expected): void
    {
        static::assertSame($expected, Text::encode($codePoints));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideIds(): array
    {
        $ids = [];
        foreach (['Latin-ASCII', 'Any-Latin; Latin-ASCII', 'Greek-Latin', 'Latin-Greek', 'Cyrillic-Latin', 'Devanagari-Latin', 'Any-Upper', 'Any-Title', 'NFD', 'NFC', 'Any-Hex', 'Hex-Any', 'Any-Name', '[:L:] Remove', 'de-ASCII'] as $id) {
            $ids[$id] = [$id];
        }

        return $ids;
    }

    /**
     * A long text gives what its lines give one by one (they are separated by "\n", which none of these IDs looks
     * across), and what ICU gives for it when ext-intl has ICU 74.
     *
     * @dataProvider provideIds
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideIds')]
    public function testLongTextMatchesItsLines(string $id): void
    {
        $lines = [
            'Ünïcödé café Straße Æsir œuvre', 'Ελληνικά: Ἀθῆναι, ὁ θεός', 'Русский язык, щука, объём', 'हिन्दी भाषा',
            '¼ ½ “quotes” — ‘dash’ ™ ©', 'ﬁ ﬂ Ⅻ ⑴ ㎏', 'hello world 123', 'ǅemal Ǉubljana', '\\u0041\\x{42}&#x43;',
        ];
        $lines = \array_merge(...\array_fill(0, 20, $lines));
        $long = \implode("\n", $lines);

        $transliterator = \Voku\Transliterator\Transliterator::create($id);
        static::assertNotNull($transliterator);
        $expected = [];
        foreach ($lines as $line) {
            $expected[] = $transliterator->transliterate($line);
        }
        $result = $transliterator->transliterate($long);

        static::assertSame(\implode((string) $transliterator->transliterate("\n"), $expected), $result);
        if (\class_exists(\Transliterator::class) && (int) \INTL_ICU_VERSION === 74) {
            $icu = \Transliterator::create($id);
            static::assertNotNull($icu);
            static::assertSame($icu->transliterate($long), $result);
        }
    }
}
