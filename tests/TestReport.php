<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

/**
 * The table in the README's "What the tests check" section: which test suites the polyfill runs against, how many
 * of their cases it passes, and what is not checked. The counts come from the fixtures and the baselines;
 * TestReportTest fails when the README's table differs from markdown() (then run tests/tools/update-test-report.php).
 *
 * @internal
 */
final class TestReport
{
    public const README = __DIR__ . '/../README.md';

    public const START = '<!-- test-report:start -->';

    public const END = '<!-- test-report:end -->';

    /**
     * ICU4C's transliterator test files (icu4c/source/test/intltest/) that hold no vector in
     * tests/fixtures/icu-testsuite, and why.
     */
    private const ICU_FILES_NOT_EXTRACTED = [
        'reptest.cpp' => 'a custom C++ `Replaceable`, which PHP\'s API has no counterpart for',
    ];

    public static function markdown(): string
    {
        $rows = [];

        // ICU4C's own tests
        $vectors = IcuTestSuite::vectors();
        $files = [];
        foreach ($vectors as $vector) {
            $files[$vector['file']] = true;
        }
        $rows[] = [
            'ICU4C transliterator tests: ' . self::codeList(\array_keys($files)) . ' ([vectors](tests/fixtures/icu-testsuite/README.md))',
            \count($vectors),
            \count($vectors) - \count(IcuTestSuite::loadBaseline()),
        ];

        // ICU4C's round trips (transrt.cpp) and Unicode property sets; IcuRoundTripTest and IcuPropertiesTest have no
        // baseline, every case has to match
        $strings = 0;
        foreach (IcuRoundTrip::recorded() as $test) {
            $strings += $test['strings'];
        }
        $rows[] = [
            'ICU4C round trips: `transrt.cpp`, ' . \count(IcuRoundTrip::tests()) . ' IDs, each character of their source and target sets and pairs of a sample through the ID and its inverse ([sets and hashes](tests/fixtures/icu-roundtrip/README.md))',
            $strings,
            $strings,
        ];
        $rows[] = [
            'ICU4C error tests: `trnserr.cpp`, the cases PHP\'s API can express (offsets out of bounds, a bogus ID, malformed rules and sets, the inverse of unregistered rules) with ext-intl\'s errors (`IcuErrorTest`)',
            IcuErrorTest::CASES,
            IcuErrorTest::CASES,
        ];
        $rows[] = [
            'ICU 74.2 rule errors: ' . self::number(IcuRuleErrorTest::CASES) . ' random rule texts from pieces of rule syntax, ' . self::number(IcuRuleErrorTest::REJECTED) . ' of them malformed, with the error ext-intl reports, its offset and context ([rules](tests/fixtures/icu-rule-errors/README.md))',
            IcuRuleErrorTest::CASES,
            IcuRuleErrorTest::CASES,
        ];
        $properties = IcuProperties::recorded();
        $rows[] = [
            'ICU 74 Unicode property sets: every property and value as `[:name=value:]` (Age, Numeric_Value, Script_Extensions and `\\N{name}` included) and forms ICU rejects ([sets](tests/fixtures/icu-properties/README.md))',
            \count($properties),
            \count($properties),
        ];

        // CLDR's test words
        $baseline = IcuConformance::loadBaseline();
        $suites = IcuConformance::suiteNames();
        $comparisons = 0;
        $failing = 0;
        $words = 0;
        $anyLatinOnly = 0;
        foreach ($suites as $name) {
            $suite = IcuConformance::loadSuite($name);
            $words += \count($suite['rows']);
            $comparisons += \count($suite['rows']) * \count($suite['ids']);
            if ($suite['ids'] === ['Any-Latin; Latin-ASCII']) {
                ++$anyLatinOnly;
            }
            // only the IDs the word list has: a stale baseline entry is no failing word
            foreach ($suite['ids'] as $id) {
                $failing += \count($baseline[$name][$id] ?? []);
            }
        }
        $rows[] = [
            'Unicode CLDR transform test words: all ' . \count($suites) . ' word lists, ' . self::number($words) . ' words, each through the ID it was written for and, for IDs that write Latin, as ASCII ([word lists](tests/fixtures/icu-conformance/README.md))',
            $comparisons,
            $comparisons - $failing,
        ];

        // ext-intl's recorded output; ExtIntlFixturesTest has no baseline, every entry has to match
        $descriptions = [
            'ids' => 'every ID ICU lists, its inverse and invalid IDs: create(), createInverse() and %s transliterated sample texts',
            'rules' => 'createFromRules() with rule texts and their parse errors',
            'locales' => 'IDs with a locale as source or target',
            'case' => '`Any-Lower`, `Any-Upper`, `Any-Title` of every code point that changes, and the final sigma',
            'names' => '`Any-Name` / `Name-Any` of every 499th code point and the ranges with computed names',
            'normalization' => '`Any-FCD` / `Any-FCC` of generated text',
        ];
        foreach (ExtIntlFixtures::NAMES as $name) {
            $entries = ExtIntlFixtures::load($name);
            $description = $descriptions[$name] ?? $name;
            if ($name === 'ids') {
                $outputs = 0;
                foreach ($entries as $entry) {
                    $outputs += isset($entry['out']) && \is_array($entry['out']) ? \count($entry['out']) : 0;
                }
                $description = \sprintf($description, self::number($outputs));
            }
            $rows[] = [
                'ext-intl (ICU 74.2), recorded output: ' . $description . ' ([fixtures](tests/fixtures/ext-intl))',
                \count($entries),
                \count($entries),
            ];
        }

        $markdown = "| Test suite | Cases | The polyfill passes |\n| --- | ---: | ---: |\n";
        foreach ($rows as [$suite, $cases, $passing]) {
            $markdown .= '| ' . $suite . ' | ' . self::number($cases) . ' | ' . self::number($passing) . ' (' . self::percent($passing, $cases) . ") |\n";
        }

        $markdown .= "\nPHP's own `ext/intl` transliterator tests (PHPT) are ported in `TransliteratorPolyfillUpstreamCompatibilityTest`, apart from those that extend `Transliterator` or call `toRules()`.\n";

        $markdown .= "\nNot checked:\n\n";
        $skipped = IcuTestSuite::skipped();
        $markdown .= '- ' . \count($skipped) . ' ICU4C test cases that PHP\'s API cannot express (custom C++ filters and transliterators, incremental transliteration, `toRules()`), see [skipped.json](tests/fixtures/icu-testsuite/skipped.json)' . "\n";
        foreach (self::ICU_FILES_NOT_EXTRACTED as $file => $what) {
            $markdown .= '- ICU4C `' . $file . '`: ' . $what . "\n";
        }
        $markdown .= '- ' . $anyLatinOnly . ' of the ' . \count($suites) . ' CLDR word lists through the ID they were written for, which ICU 74 does not have (only through `Any-Latin; Latin-ASCII`)' . "\n";

        return $markdown;
    }

    /**
     * The README with the table replaced by markdown().
     */
    public static function readme(): string
    {
        $readme = (string) \file_get_contents(self::README);
        $start = \strpos($readme, self::START);
        $end = \strpos($readme, self::END);
        if ($start === false || $end === false || $end < $start) {
            throw new \RuntimeException('README.md has no ' . self::START . ' ... ' . self::END . ' section');
        }

        return \substr($readme, 0, $start + \strlen(self::START)) . "\n" . self::markdown() . \substr($readme, $end);
    }

    /**
     * @param list<string> $files
     */
    private static function codeList(array $files): string
    {
        return '`' . \implode('`, `', $files) . '`';
    }

    private static function number(int $number): string
    {
        return \number_format($number, 0, '.', ',');
    }

    private static function percent(int $part, int $whole): string
    {
        if ($whole === 0 || $part === $whole) {
            return '100 %';
        }

        // never round up to 100 %
        return \number_format(\floor($part / $whole * 1000) / 10, 1, '.', ',') . ' %';
    }
}
