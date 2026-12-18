<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

/**
 * Compares the polyfill with ICU on Unicode CLDR's transform test words, see IcuConformance and
 * tests/fixtures/icu-conformance/README.md.
 *
 * @internal
 */
final class IcuConformanceTest extends \PHPUnit\Framework\TestCase
{
    private const MAX_REPORTED_LINES = 15;

    /**
     * @return array<string, array{string, int}>
     */
    public static function provideSuiteColumns(): array
    {
        $cases = [];
        foreach (IcuConformance::suiteNames() as $name) {
            foreach (IcuConformance::loadSuite($name)['ids'] as $column => $id) {
                $cases[$name . ' | ' . $id] = [$name, $column];
            }
        }

        return $cases;
    }

    /**
     * @dataProvider provideSuiteColumns
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideSuiteColumns')]
    public function testPolyfillMatchesIcuExceptForTheBaseline(string $name, int $column): void
    {
        $suite = IcuConformance::loadSuite($name);
        $id = $suite['ids'][$column];
        $baseline = \array_flip(IcuConformance::loadBaseline()[$name][$id] ?? []);
        $mismatches = IcuConformance::mismatches($suite, $column);

        $regressions = [];
        foreach ($mismatches as $line => $actual) {
            if (!isset($baseline[$line])) {
                $row = $suite['rows'][$line];
                $regressions[] = \sprintf(
                    '%s.tsv:%d  %s  ICU: %s  polyfill: %s',
                    $name,
                    $line,
                    $row['source'],
                    $row['expected'][$column],
                    \var_export($actual, true)
                );
            }
        }

        $fixed = \array_keys(\array_diff_key($baseline, $mismatches));

        static::assertSame(
            [],
            \array_slice($regressions, 0, self::MAX_REPORTED_LINES),
            \sprintf('"%s" no longer matches ICU on %d word(s) that matched before:', $id, \count($regressions))
        );
        static::assertSame(
            [],
            \array_slice($fixed, 0, self::MAX_REPORTED_LINES),
            \sprintf(
                '"%s" now matches ICU on %d more word(s) of %s.tsv: run "php tests/tools/update-conformance-baseline.php"',
                $id,
                \count($fixed),
                $name
            )
        );
    }

    /**
     * The fixtures hold ICU's output; check that against the ICU of this PHP when it is the same ICU major version
     * (other versions transliterate some words differently).
     *
     * @dataProvider provideSuiteColumns
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideSuiteColumns')]
    public function testFixturesMatchTheInstalledIcu(string $name, int $column): void
    {
        if (!\extension_loaded('intl')) {
            static::markTestSkipped('needs ext-intl');
        }

        $suite = IcuConformance::loadSuite($name);
        if ((int) $suite['icu'] !== (int) \INTL_ICU_VERSION) {
            static::markTestSkipped('fixtures are from ICU ' . $suite['icu'] . ', this PHP has ICU ' . \INTL_ICU_VERSION);
        }

        $transliterator = \Transliterator::create($suite['ids'][$column]);
        static::assertNotNull($transliterator);

        $differences = [];
        foreach ($suite['rows'] as $line => $row) {
            $icu = $transliterator->transliterate($row['source']);
            if ($icu !== $row['expected'][$column]) {
                $differences[] = $name . '.tsv:' . $line . '  ' . $row['source'] . '  fixture: ' . $row['expected'][$column] . '  ICU: ' . \var_export($icu, true);
            }
        }

        static::assertSame([], \array_slice($differences, 0, self::MAX_REPORTED_LINES));
    }
}
