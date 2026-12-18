<?php

declare(strict_types=1);

/*
 * IcuConformanceTest, IcuTestSuiteTest and ExtIntlFixturesTest without PHPUnit, for the CI job without ext-mbstring
 * (PHPUnit needs mbstring):
 * exits with 1 when the polyfill's mismatches with ICU differ from baseline.json.
 *
 *   php tests/tools/check-conformance.php
 */

use Voku\Transliterator\Tests\IcuConformance;

require __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../IcuConformance.php';

$baseline = IcuConformance::loadBaseline();
$failed = 0;
$checked = 0;

foreach (IcuConformance::suiteNames() as $name) {
    $suite = IcuConformance::loadSuite($name);
    foreach ($suite['ids'] as $column => $id) {
        ++$checked;
        $mismatches = \array_keys(IcuConformance::mismatches($suite, $column));
        $expected = $baseline[$name][$id] ?? [];

        $regressions = \array_diff($mismatches, $expected);
        $fixed = \array_diff($expected, $mismatches);
        if ($regressions !== [] || $fixed !== []) {
            ++$failed;
            \fprintf(
                \STDERR,
                "%s | %s: %d regression(s) (lines %s), %d fixed (lines %s)\n",
                $name,
                $id,
                \count($regressions),
                \implode(', ', \array_slice($regressions, 0, 10)),
                \count($fixed),
                \implode(', ', \array_slice($fixed, 0, 10))
            );
        }
    }
}

// ICU4C's own test vectors
require_once __DIR__ . '/../IcuTestSuite.php';
++$checked;
$failures = \Voku\Transliterator\Tests\IcuTestSuite::failures();
$suiteBaseline = \Voku\Transliterator\Tests\IcuTestSuite::loadBaseline();
$regressions = \array_diff($failures, $suiteBaseline);
$fixed = \array_diff($suiteBaseline, $failures);
if ($regressions !== [] || $fixed !== []) {
    ++$failed;
    \fprintf(
        \STDERR,
        "ICU test suite: %d regression(s) (vectors %s), %d fixed (vectors %s)\n",
        \count($regressions),
        \implode(', ', \array_slice($regressions, 0, 10)),
        \count($fixed),
        \implode(', ', \array_slice($fixed, 0, 10))
    );
}

// ext-intl's recorded output
require_once __DIR__ . '/../ExtIntlFixtures.php';
foreach (\Voku\Transliterator\Tests\ExtIntlFixtures::NAMES as $name) {
    ++$checked;
    $recorded = \Voku\Transliterator\Tests\ExtIntlFixtures::load($name);
    $replayed = \Voku\Transliterator\Tests\ExtIntlFixtures::replay($name, $recorded);
    $differences = 0;
    foreach ($recorded as $i => $entry) {
        if (\Voku\Transliterator\Tests\ExtIntlFixtures::withoutIntl($entry) !== \Voku\Transliterator\Tests\ExtIntlFixtures::withoutIntl($replayed[$i])) {
            ++$differences;
        }
    }
    if ($differences > 0) {
        ++$failed;
        \fprintf(\STDERR, "ext-intl fixture %s: %d of %d entries differ\n", $name, $differences, \count($recorded));
    }
}

if ($failed > 0) {
    \fwrite(\STDERR, $failed . ' of ' . $checked . " conformance checks differ from baseline.json\n");
    exit(1);
}

echo $checked . " conformance checks match baseline.json\n";
