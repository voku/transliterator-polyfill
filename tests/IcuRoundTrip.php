<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

/**
 * ICU4C's round-trip tests (icu4c/source/test/intltest/transrt.cpp) as a comparison with ICU: for each of its IDs
 * (tests/fixtures/icu-roundtrip/tests.json: the ID, the source and target sets and the density of its sample), every
 * code point of the source set and every pair of the sampled source set goes through the ID, and its result through
 * the inverse; the same from the target set through the inverse and back. roundtrip.json holds the sets as ICU
 * 74.2 resolves them and a hash of ICU's results for each of the four lists, so the test runs without ext-intl.
 *
 * transrt.cpp checks properties of the results (all target characters, round trip gives the source); ICU passes
 * those, so a polyfill that gives ICU's results passes them as well.
 *
 * @internal
 */
final class IcuRoundTrip
{
    public const DIR = __DIR__ . '/fixtures/icu-roundtrip';

    public const PARTS = ['source', 'source back', 'target', 'target back'];

    /**
     * @return list<array{id: string, source: string, target: string, density: int}>
     */
    public static function tests(): array
    {
        /** @var list<array{id: string, source: string, target: string, density: int}> $tests */
        $tests = \json_decode((string) \file_get_contents(self::DIR . '/tests.json'), true);

        return $tests;
    }

    /**
     * @return list<array{id: string, source: list<int>, target: list<int>, strings: int, hashes: array<string, string>}>
     */
    public static function recorded(): array
    {
        $data = \json_decode((string) \file_get_contents(self::DIR . '/roundtrip.json'), true);
        if (!\is_array($data) || !isset($data['tests'])) {
            throw new \RuntimeException('roundtrip.json is not valid');
        }

        /** @var list<array{id: string, source: list<int>, target: list<int>, strings: int, hashes: array<string, string>}> $tests */
        $tests = $data['tests'];

        return $tests;
    }

    /**
     * Every code point of the set, then every pair of the sample ICU's abbreviateSet() takes: of each range its first
     * density / (number of ranges) + 1 code points.
     *
     * @param list<int> $ranges start, end (exclusive), start, end, ...
     *
     * @return list<string>
     */
    public static function strings(array $ranges, int $density): array
    {
        $strings = [];
        $sample = [];
        $count = \intdiv(\count($ranges), 2);
        $perRange = $count === 0 ? 0 : \intdiv($density, $count);
        for ($i = 0; $i < \count($ranges); $i += 2) {
            for ($c = $ranges[$i]; $c < $ranges[$i + 1]; ++$c) {
                $strings[] = self::chr($c);
                if ($c <= $ranges[$i] + $perRange) {
                    $sample[] = self::chr($c);
                }
            }
        }
        foreach ($sample as $first) {
            foreach ($sample as $second) {
                $strings[] = $first . $second;
            }
        }

        return $strings;
    }

    /**
     * The four lists of results for one test: each string through $forward, that through $backward; then the target
     * strings through $backward and that through $forward.
     *
     * @param \Transliterator|\Voku\Transliterator\Transliterator $forward
     * @param \Transliterator|\Voku\Transliterator\Transliterator $backward
     * @param list<string>                                         $sourceStrings
     * @param list<string>                                         $targetStrings
     *
     * @return array<string, list<string|false>> part => results
     */
    public static function results($forward, $backward, array $sourceStrings, array $targetStrings): array
    {
        $results = [];
        foreach ([['source', $sourceStrings, $forward, $backward], ['target', $targetStrings, $backward, $forward]] as [$part, $strings, $there, $back]) {
            foreach ($strings as $string) {
                $result = $there->transliterate($string);
                $results[$part][] = $result;
                $results[$part . ' back'][] = $result === false ? false : $back->transliterate($result);
            }
        }

        return $results;
    }

    /**
     * @param list<string|false> $results
     */
    public static function hash(array $results): string
    {
        $hash = \hash_init('sha256');
        foreach ($results as $result) {
            \hash_update($hash, ($result === false ? "\x01false" : $result) . "\0");
        }

        return \hash_final($hash);
    }

    private static function chr(int $c): string
    {
        // without ext-mbstring or ext-intl as well
        if ($c < 0x80) {
            return \chr($c);
        }
        if ($c < 0x800) {
            return \chr(0xC0 | $c >> 6) . \chr(0x80 | $c & 0x3F);
        }
        if ($c < 0x10000) {
            return \chr(0xE0 | $c >> 12) . \chr(0x80 | $c >> 6 & 0x3F) . \chr(0x80 | $c & 0x3F);
        }

        return \chr(0xF0 | $c >> 18) . \chr(0x80 | $c >> 12 & 0x3F) . \chr(0x80 | $c >> 6 & 0x3F) . \chr(0x80 | $c & 0x3F);
    }
}
