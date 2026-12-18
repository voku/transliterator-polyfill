<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

/**
 * ICU4C's own transliterator test vectors, see IcuTestSuite.
 *
 * @internal
 */
final class IcuTestSuiteTest extends \PHPUnit\Framework\TestCase
{
    public function testPolyfillPassesTheIcuVectorsExceptForTheBaseline(): void
    {
        $vectors = IcuTestSuite::vectors();
        $failures = IcuTestSuite::failures();
        $baseline = IcuTestSuite::loadBaseline();

        $regressions = [];
        foreach (\array_diff($failures, $baseline) as $index) {
            $vector = $vectors[$index];
            $regressions[] = \sprintf(
                '#%d %s:%d %s %s "%s" on "%s": expected "%s", got %s',
                $index,
                $vector['file'],
                $vector['line'],
                $vector['kind'],
                $vector['direction'],
                $vector['spec'],
                $vector['input'],
                $vector['expected'],
                \var_export(IcuTestSuite::run($vector), true)
            );
        }
        $fixed = \array_values(\array_diff($baseline, $failures));

        static::assertSame([], \array_slice($regressions, 0, 15), \count($regressions) . ' ICU vector(s) that passed now fail:');
        static::assertSame(
            [],
            \array_slice($fixed, 0, 15),
            \count($fixed) . ' ICU vector(s) in the baseline pass now: run "php tests/tools/update-conformance-baseline.php"'
        );
    }

    public function testOnlyTheDictionaryWordBreakVectorsNeedExtIntl(): void
    {
        $needIntl = [];
        foreach (IcuTestSuite::vectors() as $index => $vector) {
            if (IcuTestSuite::needsIntl($vector)) {
                $needIntl[] = $index;
            }
        }

        // without ext-intl, IcuTestSuite::failures() leaves out the Thai Any-Latin vector: ICU breaks its words
        static::assertSame(\class_exists(\IntlBreakIterator::class) ? [] : [471], $needIntl);
    }

    public function testTheVectorsMatchTheInstalledIcu(): void
    {
        if (!\extension_loaded('intl')) {
            static::markTestSkipped('needs ext-intl');
        }
        if ((int) \INTL_ICU_VERSION !== 74) {
            static::markTestSkipped('the vectors were checked with ICU 74, this PHP has ICU ' . \INTL_ICU_VERSION);
        }

        $differences = [];
        foreach (IcuTestSuite::vectors() as $index => $vector) {
            $direction = $vector['direction'] === 'reverse' ? \Transliterator::REVERSE : \Transliterator::FORWARD;
            $transliterator = $vector['kind'] === 'rules'
                ? \Transliterator::createFromRules($vector['spec'], $direction)
                : \Transliterator::create($vector['spec'], $direction);
            $actual = $transliterator === null ? null : (isset($vector['start'], $vector['limit'])
                ? $transliterator->transliterate($vector['input'], $vector['start'], $vector['limit'])
                : $transliterator->transliterate($vector['input']));
            if ($actual !== $vector['expected']) {
                $differences[] = '#' . $index . ' ' . $vector['spec'];
            }
        }

        static::assertSame([], $differences);
    }
}
