<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

use Voku\Transliterator\Transliterator;

/**
 * Runs the test vectors from ICU4C's own transliterator tests (tests/fixtures/icu-testsuite/vectors.json) through
 * the polyfill. baseline.json lists the vectors the polyfill does not pass yet; IcuTestSuiteTest fails when a vector
 * outside it fails (a regression) and when a vector in it passes (then run
 * tests/tools/update-conformance-baseline.php).
 *
 * @internal
 */
final class IcuTestSuite
{
    public const DIR = __DIR__ . '/fixtures/icu-testsuite';

    /**
     * @return list<array{file: string, test: string, line: int, kind: string, spec: string, direction: string, input: string, expected: string, start?: int, limit?: int, note?: string}>
     */
    public static function vectors(): array
    {
        $data = \json_decode((string) \file_get_contents(self::DIR . '/vectors.json'), true);
        if (!\is_array($data) || !isset($data['vectors'])) {
            throw new \RuntimeException('vectors.json is not valid');
        }

        return $data['vectors'];
    }

    /**
     * What the polyfill returns for a vector (null: the transliterator could not be created).
     *
     * @param array{kind: string, spec: string, direction: string, input: string, start?: int, limit?: int} $vector
     *
     * @return string|false|null
     */
    public static function run(array $vector)
    {
        \set_error_handler(static function (): bool {
            return true;
        });

        try {
            $direction = $vector['direction'] === 'reverse' ? Transliterator::REVERSE : Transliterator::FORWARD;
            $transliterator = $vector['kind'] === 'rules'
                ? Transliterator::createFromRules($vector['spec'], $direction)
                : Transliterator::create($vector['spec'], $direction);
            if ($transliterator === null) {
                return null;
            }

            return isset($vector['start'], $vector['limit'])
                ? $transliterator->transliterate($vector['input'], $vector['start'], $vector['limit'])
                : $transliterator->transliterate($vector['input']);
        } catch (\Throwable $exception) {
            return null;
        } finally {
            \restore_error_handler();
        }
    }

    /**
     * @return list<int> the indexes of the vectors the polyfill does not pass
     */
    public static function failures(): array
    {
        $failures = [];
        foreach (self::vectors() as $index => $vector) {
            if (self::needsIntl($vector)) {
                continue;
            }
            if (self::run($vector) !== $vector['expected']) {
                $failures[] = $index;
            }
        }

        return $failures;
    }

    /**
     * Whether a vector cannot pass in this PHP: ICU breaks Thai, Lao, Khmer and Burmese words with dictionaries,
     * which the polyfill takes from ext-intl's BreakIterator, so without ext-intl those words are not broken.
     *
     * @param array<string, mixed> $vector
     */
    public static function needsIntl(array $vector): bool
    {
        return !\class_exists(\IntlBreakIterator::class)
            // the Thai, Lao, Myanmar and Khmer blocks (\p{Thai} also matches Script_Extensions in newer PCRE2)
            && \preg_match('/[\x{0E00}-\x{0EFF}\x{1000}-\x{109F}\x{1780}-\x{17FF}\x{19E0}-\x{19FF}\x{A9E0}-\x{A9FF}\x{AA60}-\x{AA7F}]/u', (string) $vector['input']) === 1
            && \preg_match('/latin|break/i', (string) $vector['spec']) === 1;
    }

    /**
     * The ICU test cases that PHP's API cannot express (skipped.json).
     *
     * @return list<array{file: string, test: string, line: int, reason: string}>
     */
    public static function skipped(): array
    {
        $data = \json_decode((string) \file_get_contents(self::DIR . '/skipped.json'), true);
        if (!\is_array($data)) {
            throw new \RuntimeException('skipped.json is not valid');
        }

        /** @var list<array{file: string, test: string, line: int, reason: string}> $data */
        return $data;
    }

    /**
     * @return list<int>
     */
    public static function loadBaseline(): array
    {
        $file = self::DIR . '/baseline.json';
        if (!\is_file($file)) {
            return [];
        }
        $data = \json_decode((string) \file_get_contents($file), true);

        return \is_array($data) && isset($data['failing']) ? $data['failing'] : [];
    }
}
