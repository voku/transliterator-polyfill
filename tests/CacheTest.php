<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

use Voku\Transliterator\Icu\Locales;
use Voku\Transliterator\Icu\NormalizationTransliterator;
use Voku\Transliterator\Icu\RangeSet;
use Voku\Transliterator\Icu\UnicodeProperties;
use Voku\Transliterator\Icu\UnicodeSet;
use Voku\Transliterator\TransliteratorPolyfill;
use voku\helper\UTF8;

/**
 * What the polyfill keeps for later calls must not grow with the texts and IDs of a long-running process, and must
 * not change a result.
 *
 * @internal
 */
final class CacheTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @return array<string, array{list<int>}>
     */
    public static function provideRanges(): array
    {
        \mt_srand(33);
        $random = [];
        for ($c = \mt_rand(0, 300); $c < 0x30000; $c = $end + 2 + \mt_rand(0, [1, 40, 900][\mt_rand(0, 2)])) {
            $end = $c + [0, 0, 1, 5, 255, 256, 700][\mt_rand(0, 6)];
            $random[] = $c;
            $random[] = $end;
        }

        return [
            'empty' => [[]],
            'all' => [[0, 0x10FFFF]],
            'first and last' => [[0, 0, 0x10FFFF, 0x10FFFF]],
            'one block' => [[0x100, 0x1FF]],
            'across a border' => [[0xFF, 0x100]],
            'around a border' => [[0xFE, 0xFE, 0x101, 0x101]],
            'some blocks' => [[0x41, 0x5A, 0xF0, 0x310, 0x4E00, 0x9FFF]],
            'random' => [$random],
        ];
    }

    /**
     * @param list<int> $ranges
     *
     * @dataProvider provideRanges
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideRanges')]
    public function testASetHasTheCodePointsOfItsRanges(array $ranges): void
    {
        $codePoints = \array_merge(\range(0, 0x30200), \range(0x10FE00, 0x10FFFF));
        $expected = [];
        foreach ($codePoints as $c) {
            if (RangeSet::contains($ranges, $c)) {
                $expected[] = $c;
            }
        }

        foreach ([$codePoints, \array_reverse($codePoints)] as $order) {
            $set = new UnicodeSet($ranges);
            $actual = [];
            foreach ($order as $c) {
                if ($set->contains($c)) {
                    $actual[] = $c;
                }
            }
            \sort($actual);
            self::assertTrue($expected === $actual);
        }
    }

    public function testASetKeepsLittleForManyCharacters(): void
    {
        // about the set of one reading in the rules for Chinese, which has hundreds of them: some characters of each
        // block; before, one array entry for each character (1.3 MB)
        $ranges = [];
        for ($c = 0x4E00; $c <= 0x9FFF; $c += 300) {
            $ranges[] = $c;
            $ranges[] = $c;
        }
        $set = new UnicodeSet($ranges);
        $set->contains(0x4E00);

        $memory = \memory_get_usage();
        $found = 0;
        for ($c = 0x4E00; $c <= 0x9FFF; ++$c) {
            $found += $set->contains($c) ? 1 : 0;
        }
        $memory = \memory_get_usage() - $memory;
        self::assertSame(\count($ranges) / 2, $found);
        self::assertLessThan(100 * 1024, $memory);
    }

    public function testPairsOfCharactersForFccAreBounded(): void
    {
        for ($c = 0x4E00; $c < 0x4E00 + 12000; $c += 100) {
            $text = '';
            for ($i = 0; $i < 100; ++$i) {
                $text .= UTF8::chr($c + $i) . "\u{0301}";
            }
            self::assertSame($text, TransliteratorPolyfill::transliterate('Any-FCC', $text));
            self::assertSame('é', TransliteratorPolyfill::transliterate('Any-FCC', "e\u{0301}"));
        }
        self::assertLessThanOrEqual(10000, self::countCached(NormalizationTransliterator::class, 'composites'));
    }

    public function testSpellingsOfPropertiesAreBounded(): void
    {
        for ($i = 0; $i < 1200; ++$i) {
            // 0, 0.0, 0.00, ...
            $value = '0.' . \str_repeat('0', $i);
            self::assertSame([0x30, 0x30], \array_slice(UnicodeProperties::ranges('nv', $value), 0, 2));
        }
        self::assertLessThanOrEqual(500, self::countCached(UnicodeProperties::class, 'cache'));
        self::assertSame('Ab', TransliteratorPolyfill::transliterate('[:Script=Latin:] Any-Title', 'ab'));
    }

    public function testLocalesOfIdsAreBounded(): void
    {
        for ($i = 0; $i < 2500; ++$i) {
            self::assertFalse(@TransliteratorPolyfill::transliterate('x' . $i . 'y-Latin', 'a'));
        }
        self::assertLessThanOrEqual(1000, self::countCached(Locales::class, 'cache'));
        self::assertSame('kósme', TransliteratorPolyfill::transliterate('el-en_US', 'κόσμε'));
    }

    /**
     * @param class-string $class
     */
    private static function countCached(string $class, string $property): int
    {
        $reflection = new \ReflectionProperty($class, $property);
        if (\PHP_VERSION_ID < 80100) {
            $reflection->setAccessible(true);
        }
        $value = $reflection->getValue();

        return \is_array($value) ? \count($value) : 0;
    }
}
