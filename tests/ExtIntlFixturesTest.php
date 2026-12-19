<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

use Voku\Transliterator\Transliterator;

/**
 * The polyfill against ext-intl's recorded output (tests/fixtures/ext-intl, see ExtIntlFixtures): every ID ICU lists
 * and its inverse on text in many scripts, createFromRules() with its parse errors, IDs with a locale as target,
 * character names, FCD / FCC, and Any-Lower / Any-Upper / Any-Title of every code point that changes when case
 * mapped and around the final sigma.
 *
 * @internal
 */
final class ExtIntlFixturesTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function provideFixtures(): iterable
    {
        foreach (ExtIntlFixtures::NAMES as $name) {
            yield $name => [$name];
        }
    }

    /**
     * @dataProvider provideFixtures
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideFixtures')]
    public function testThePolyfillGivesExtIntlsOutput(string $name): void
    {
        $recorded = ExtIntlFixtures::load($name);
        $replayed = ExtIntlFixtures::replay($name, $recorded);

        $differences = [];
        foreach ($recorded as $i => $entry) {
            $entry = ExtIntlFixtures::withoutIntl($entry);
            $actual = ExtIntlFixtures::withoutIntl($replayed[$i]);
            if ($entry !== $actual) {
                $differences[] = "expected:\n" . \json_encode($entry, \JSON_UNESCAPED_UNICODE) . "\ngot:\n" . \json_encode($actual, \JSON_UNESCAPED_UNICODE);
            }
        }

        static::assertGreaterThan(10, \count($recorded));
        static::assertSame([], \array_slice($differences, 0, 5), \count($differences) . ' of ' . \count($recorded) . ' entries differ');
    }

    public function testListIdsGivesTheIdsExtIntlLists(): void
    {
        $listed = [];
        foreach (ExtIntlFixtures::load('ids') as $entry) {
            if ($entry['listed']) {
                $listed[$entry['id']] = true;
            }
        }

        // the same IDs; ICU's order comes from its hash table
        $expected = \array_keys($listed);
        $actual = Transliterator::listIDs();
        \sort($expected);
        \sort($actual);
        static::assertSame($expected, $actual);
    }

    /**
     * @dataProvider provideFixtures
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideFixtures')]
    public function testTheFixtureMatchesTheInstalledIcu(string $name): void
    {
        if (!\class_exists(\Transliterator::class)) {
            static::markTestSkipped('needs ext-intl');
        }
        if ((int) \INTL_ICU_VERSION !== 74) {
            static::markTestSkipped('the fixtures were recorded with ICU 74, this PHP has ICU ' . \INTL_ICU_VERSION);
        }

        static::assertSame(ExtIntlFixtures::load($name), ExtIntlFixtures::record($name));
    }
}
