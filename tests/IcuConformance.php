<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

use Voku\Transliterator\TransliteratorPolyfill;

/**
 * Reads the ICU conformance fixtures (tests/fixtures/icu-conformance/) and compares the polyfill with them.
 *
 * A suite is one CLDR word list (suites/<name>.tsv); each of its columns is one transliterator ID with ICU's output
 * for every word. baseline.json lists, per suite and ID, the lines where the polyfill does not give ICU's output
 * yet. IcuConformanceTest fails when a line outside the baseline stops matching (a regression) and when a line in
 * the baseline starts matching (then update the baseline, see tests/tools/update-conformance-baseline.php).
 *
 * @internal
 */
final class IcuConformance
{
    public const DIR = __DIR__ . '/fixtures/icu-conformance';

    public const BASELINE_FILE = self::DIR . '/baseline.json';

    /**
     * @return list<string>
     */
    public static function suiteNames(): array
    {
        $names = [];
        foreach (\glob(self::DIR . '/suites/*.tsv') ?: [] as $file) {
            $names[] = \basename($file, '.tsv');
        }
        \sort($names);

        return $names;
    }

    /**
     * @return array{icu: string, ids: list<string>, rows: array<int, array{source: string, expected: list<string>}>}
     *                rows are keyed by their line number in the .tsv file
     */
    public static function loadSuite(string $name): array
    {
        $lines = \file(self::DIR . '/suites/' . $name . '.tsv', \FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new \RuntimeException('missing conformance suite ' . $name);
        }

        $icu = '';
        $ids = [];
        $rows = [];
        foreach ($lines as $index => $line) {
            if (\strpos($line, '# icu: ') === 0) {
                $icu = \substr($line, 7);
            } elseif (\strpos($line, "# columns: source\t") === 0) {
                $ids = \explode("\t", \substr($line, 18));
            } elseif ($line !== '' && $line[0] !== '#') {
                $fields = \explode("\t", $line);
                $source = (string) \array_shift($fields);
                if (\count($fields) !== \count($ids)) {
                    throw new \RuntimeException($name . '.tsv:' . ($index + 1) . ' has the wrong number of columns');
                }

                $rows[$index + 1] = ['source' => $source, 'expected' => \array_values($fields)];
            }
        }

        if ($icu === '' || $ids === []) {
            throw new \RuntimeException($name . '.tsv has no "# icu:" or "# columns:" header');
        }

        return ['icu' => $icu, 'ids' => $ids, 'rows' => $rows];
    }

    /**
     * The lines of a suite where the polyfill does not return ICU's output for the given ID.
     *
     * @param array{icu: string, ids: list<string>, rows: array<int, array{source: string, expected: list<string>}>} $suite
     *
     * @return array<int, string|false> line number => what the polyfill returned
     */
    public static function mismatches(array $suite, int $column): array
    {
        $id = $suite['ids'][$column];
        $mismatches = [];
        foreach ($suite['rows'] as $line => $row) {
            $actual = TransliteratorPolyfill::transliterate($id, $row['source']);
            if ($actual !== $row['expected'][$column]) {
                $mismatches[$line] = $actual;
            }
        }

        return $mismatches;
    }

    /**
     * @return array<string, array<string, list<int>>> suite => ID => lines
     */
    public static function loadBaseline(): array
    {
        if (!\is_file(self::BASELINE_FILE)) {
            return [];
        }

        $baseline = \json_decode((string) \file_get_contents(self::BASELINE_FILE), true);
        if (!\is_array($baseline)) {
            throw new \RuntimeException('baseline.json is not valid JSON');
        }

        unset($baseline['_comment']);

        /** @var array<string, array<string, list<int>>> $baseline */
        return $baseline;
    }
}
