<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

use Voku\Transliterator\Icu\UnicodeSet;
use Voku\Transliterator\Transliterator;

/**
 * ICU4C's round-trip tests (transrt.cpp), see IcuRoundTrip.
 *
 * @internal
 */
final class IcuRoundTripTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @return array<string, array{int}>
     */
    public static function provideTests(): array
    {
        $cases = [];
        foreach (IcuRoundTrip::tests() as $index => $test) {
            $cases[\sprintf('%02d %s', $index, $test['id'])] = [$index];
        }

        return $cases;
    }

    public function testFixturesBelongToTheTestList(): void
    {
        $ids = static function (array $tests): array {
            return \array_column($tests, 'id');
        };

        static::assertSame($ids(IcuRoundTrip::tests()), $ids(IcuRoundTrip::recorded()));
    }

    /**
     * transrt.cpp's source and target sets resolve to the code points ICU gives them.
     *
     * @dataProvider provideTests
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideTests')]
    public function testSetsMatchIcu(int $index): void
    {
        $test = IcuRoundTrip::tests()[$index];
        $recorded = IcuRoundTrip::recorded()[$index];

        foreach (['source', 'target'] as $part) {
            $ranges = UnicodeSet::fromPattern($test[$part])->ranges();
            $exclusive = [];
            for ($i = 0; $i < \count($ranges); $i += 2) {
                // ICU's filter never sees a lone surrogate
                $start = $ranges[$i];
                $end = $ranges[$i + 1] + 1;
                if ($start < 0xE000 && $end > 0xD800) {
                    if ($start < 0xD800) {
                        $exclusive[] = $start;
                        $exclusive[] = 0xD800;
                    }
                    if ($end <= 0xE000) {
                        continue;
                    }
                    $start = 0xE000;
                }
                $n = \count($exclusive);
                if ($n > 0 && $exclusive[$n - 1] === $start) {
                    $exclusive[$n - 1] = $end;
                } else {
                    $exclusive[] = $start;
                    $exclusive[] = $end;
                }
            }

            static::assertSame($recorded[$part], $exclusive, $part . ' set ' . $test[$part]);
        }
    }

    /**
     * The ID and its inverse give ICU's results for every string of the test.
     *
     * @dataProvider provideTests
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideTests')]
    public function testResultsMatchIcu(int $index): void
    {
        $test = IcuRoundTrip::tests()[$index];
        $recorded = IcuRoundTrip::recorded()[$index];

        $forward = Transliterator::create($test['id']);
        static::assertNotNull($forward, $test['id']);
        $backward = $forward->createInverse();
        static::assertNotNull($backward, $test['id'] . ' inverse');

        $sourceStrings = IcuRoundTrip::strings($recorded['source'], $test['density']);
        $targetStrings = IcuRoundTrip::strings($recorded['target'], $test['density']);
        static::assertSame($recorded['strings'], \count($sourceStrings) + \count($targetStrings));

        $hashes = [];
        foreach (IcuRoundTrip::results($forward, $backward, $sourceStrings, $targetStrings) as $part => $results) {
            $hashes[$part] = IcuRoundTrip::hash($results);
        }

        static::assertSame($recorded['hashes'], $hashes, $test['id']);
    }
}
