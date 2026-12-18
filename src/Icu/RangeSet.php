<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * Set operations on sorted, non-overlapping code point ranges stored flat: [start, end, start, end, ...].
 *
 * @internal
 */
final class RangeSet
{
    public const MAX = 0x10FFFF;

    /**
     * @param list<int> $a
     * @param list<int> $b
     *
     * @return list<int>
     */
    public static function union(array $a, array $b): array
    {
        if ($a === []) {
            return $b;
        }
        if ($b === []) {
            return $a;
        }

        $pairs = [];
        for ($i = 0, $n = \count($a); $i < $n; $i += 2) {
            $pairs[] = [$a[$i], $a[$i + 1]];
        }
        for ($i = 0, $n = \count($b); $i < $n; $i += 2) {
            $pairs[] = [$b[$i], $b[$i + 1]];
        }
        \usort($pairs, static function (array $x, array $y): int {
            return $x[0] <=> $y[0];
        });

        return self::normalizePairs($pairs);
    }

    /**
     * @param list<int> $a
     *
     * @return list<int>
     */
    public static function complement(array $a): array
    {
        $result = [];
        $next = 0;
        for ($i = 0, $n = \count($a); $i < $n; $i += 2) {
            if ($a[$i] > $next) {
                $result[] = $next;
                $result[] = $a[$i] - 1;
            }
            $next = $a[$i + 1] + 1;
        }
        if ($next <= self::MAX) {
            $result[] = $next;
            $result[] = self::MAX;
        }

        return $result;
    }

    /**
     * @param list<int> $a
     * @param list<int> $b
     *
     * @return list<int>
     */
    public static function intersect(array $a, array $b): array
    {
        $result = [];
        $i = 0;
        $j = 0;
        $n = \count($a);
        $m = \count($b);
        while ($i < $n && $j < $m) {
            $start = \max($a[$i], $b[$j]);
            $end = \min($a[$i + 1], $b[$j + 1]);
            if ($start <= $end) {
                $result[] = $start;
                $result[] = $end;
            }
            if ($a[$i + 1] < $b[$j + 1]) {
                $i += 2;
            } else {
                $j += 2;
            }
        }

        return $result;
    }

    /**
     * @param list<int> $a
     * @param list<int> $b
     *
     * @return list<int>
     */
    public static function difference(array $a, array $b): array
    {
        return self::intersect($a, self::complement($b));
    }

    /**
     * @param list<int> $ranges
     */
    public static function contains(array $ranges, int $cp): bool
    {
        $low = 0;
        $high = (\count($ranges) >> 1) - 1;
        while ($low <= $high) {
            $mid = ($low + $high) >> 1;
            if ($cp < $ranges[$mid * 2]) {
                $high = $mid - 1;
            } elseif ($cp > $ranges[$mid * 2 + 1]) {
                $low = $mid + 1;
            } else {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array{int, int}> $pairs sorted by start
     *
     * @return list<int>
     */
    private static function normalizePairs(array $pairs): array
    {
        $result = [];
        $count = 0;
        foreach ($pairs as [$start, $end]) {
            if ($count > 0 && $start <= $result[$count - 1] + 1) {
                if ($end > $result[$count - 1]) {
                    $result[$count - 1] = $end;
                }
                continue;
            }
            $result[] = $start;
            $result[] = $end;
            $count += 2;
        }

        return $result;
    }
}
