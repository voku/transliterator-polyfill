<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

use voku\helper\UTF8;

/**
 * Parses transliterator IDs like "[:Latin:] NFD; Lower; (Upper)" (ICU's TransliteratorIDParser).
 *
 * @internal
 */
final class IdParser
{
    public const FORWARD = 0;

    public const REVERSE = 1;

    /**
     * Inverse targets for Any-X transliterators, keyed by lowercase target (ICU's SPECIAL_INVERSES).
     *
     * @var array<string, string>
     */
    private static $specialInverses = [
        'null' => 'Null',
        'upper' => 'Lower',
        'lower' => 'Upper',
        'title' => 'Lower',
        'nfc' => 'NFD',
        'nfd' => 'NFC',
        'nfkc' => 'NFKD',
        'nfkd' => 'NFKC',
        'fcc' => 'NFD',
        'fcd' => 'FCD',
        'remove' => 'Null',
    ];

    public static function registerSpecialInverse(string $target, string $inverse): void
    {
        self::$specialInverses[\strtolower($target)] = $inverse;
    }

    /**
     * @param list<string> $chars
     */
    public static function skipWhitespace(array $chars, int &$pos): void
    {
        while (isset($chars[$pos]) && Pattern::isWhitespace($chars[$pos])) {
            ++$pos;
        }
    }

    /**
     * Skips whitespace, then consumes $c if it comes next (ICU_Utility::parseChar).
     *
     * @param list<string> $chars
     */
    public static function parseChar(array $chars, int &$pos, string $c): bool
    {
        self::skipWhitespace($chars, $pos);
        if (($chars[$pos] ?? '') === $c) {
            ++$pos;

            return true;
        }

        return false;
    }

    /**
     * @param list<string> $chars
     */
    private static function parseUnicodeIdentifier(array $chars, int &$pos): string
    {
        $start = $pos;
        $out = '';
        while (isset($chars[$pos])) {
            $c = $chars[$pos];
            if ($pos === $start ? !Pattern::isIdentifierStart($c) : !Pattern::isIdentifierPart($c)) {
                break;
            }
            $out .= $c;
            ++$pos;
        }

        return $out;
    }

    /**
     * Parses a compound ID.
     *
     * @param list<SingleId>|null $list         the elements, in the order they run
     * @param UnicodeSet|null     $globalFilter
     * @param-out list<SingleId>  $list
     */
    public static function parseCompoundId(string $id, int $dir, string &$canonId, ?array &$list, ?UnicodeSet &$globalFilter): bool
    {
        $chars = UTF8::str_split($id);
        $pos = 0;
        $list = [];
        $globalFilter = null;
        $canonId = '';

        $withParens = 0;
        $filter = self::parseGlobalFilter($chars, $pos, $dir, $withParens, $canonId);
        if ($filter !== null) {
            if (!self::parseChar($chars, $pos, ';')) {
                $canonId = '';
                $pos = 0;
            }
            if ($dir === self::FORWARD) {
                $globalFilter = $filter;
            }
        }

        $sawDelimiter = true;
        while (true) {
            $single = self::parseSingleId($chars, $pos, $dir);
            if ($single === null) {
                break;
            }
            if ($dir === self::FORWARD) {
                $list[] = $single;
            } else {
                \array_unshift($list, $single);
            }
            if (!self::parseChar($chars, $pos, ';')) {
                $sawDelimiter = false;
                break;
            }
        }
        if ($list === []) {
            $globalFilter = null;

            return false;
        }

        $parts = [];
        foreach ($list as $single) {
            $parts[] = $single->canonId;
        }
        $canonId .= \implode(';', $parts);

        if ($sawDelimiter) {
            $withParens = 1;
            $filter = self::parseGlobalFilter($chars, $pos, $dir, $withParens, $canonId);
            if ($filter !== null) {
                self::parseChar($chars, $pos, ';');
                if ($dir === self::REVERSE) {
                    $globalFilter = $filter;
                }
            }
        }

        self::skipWhitespace($chars, $pos);
        if ($pos !== \count($chars)) {
            $list = [];
            $globalFilter = null;

            return false;
        }

        return true;
    }

    /**
     * Parses "[filter]" or "([filter])" at $pos; $withParens: -1 either, 0 none, 1 required (and reports which).
     *
     * @param list<string> $chars
     * @param-out ($canonId is null ? null : string) $canonId
     */
    public static function parseGlobalFilter(array $chars, int &$pos, int $dir, int &$withParens, ?string &$canonId): ?UnicodeSet
    {
        $start = $pos;
        if ($withParens === -1) {
            $withParens = self::parseChar($chars, $pos, '(') ? 1 : 0;
        } elseif ($withParens === 1 && !self::parseChar($chars, $pos, '(')) {
            $pos = $start;

            return null;
        }

        self::skipWhitespace($chars, $pos);
        if (!UnicodeSet::startsAt($chars, $pos)) {
            return null;
        }
        $setStart = $pos;
        try {
            $filter = UnicodeSet::parse($chars, $pos);
        } catch (\InvalidArgumentException $e) {
            $pos = $start;

            return null;
        }
        // ICU's set parser (ignoring white space) also consumes the white space after the set
        self::skipWhitespace($chars, $pos);
        $pattern = \implode('', \array_slice($chars, $setStart, $pos - $setStart));
        if ($withParens === 1 && !self::parseChar($chars, $pos, ')')) {
            $pos = $start;

            return null;
        }

        if ($canonId !== null) {
            if ($dir === self::FORWARD) {
                if ($withParens === 1) {
                    $pattern = '(' . $pattern . ')';
                }
                $canonId .= $pattern . ';';
            } else {
                if ($withParens === 0) {
                    $pattern = '(' . $pattern . ')';
                }
                $canonId = $pattern . ';' . $canonId;
            }
        }

        return $filter;
    }

    /**
     * Parses one ID with optional filter and "(inverse)" at $pos.
     *
     * @param list<string> $chars
     */
    public static function parseSingleId(array $chars, int &$pos, int $dir): ?SingleId
    {
        $start = $pos;
        $specsA = null;
        $specsB = null;
        $sawParen = false;

        for ($pass = 1; $pass <= 2; ++$pass) {
            if ($pass === 2) {
                $specsA = self::parseSpecs($chars, $pos, true);
                if ($specsA === null) {
                    $pos = $start;

                    return null;
                }
            }
            if (self::parseChar($chars, $pos, '(')) {
                $sawParen = true;
                if (!self::parseChar($chars, $pos, ')')) {
                    $specsB = self::parseSpecs($chars, $pos, true);
                    if ($specsB === null || !self::parseChar($chars, $pos, ')')) {
                        $pos = $start;

                        return null;
                    }
                }
                break;
            }
        }

        if ($sawParen) {
            if ($dir === self::FORWARD) {
                $b = self::specsToId($specsB, self::FORWARD);
                $single = self::specsToId($specsA, self::FORWARD);
                $single->canonId .= '(' . $b->canonId . ')';
                if ($specsA !== null) {
                    $single->filter = $specsA['filter'];
                }
            } else {
                $a = self::specsToId($specsA, self::FORWARD);
                $single = self::specsToId($specsB, self::FORWARD);
                $single->canonId .= '(' . $a->canonId . ')';
                if ($specsB !== null) {
                    $single->filter = $specsB['filter'];
                }
            }
        } else {
            \assert($specsA !== null);
            if ($dir === self::FORWARD) {
                $single = self::specsToId($specsA, self::FORWARD);
            } else {
                $single = self::specsToSpecialInverse($specsA) ?? self::specsToId($specsA, self::REVERSE);
            }
            $single->filter = $specsA['filter'];
        }

        return $single;
    }

    /**
     * Parses "[filter] source-target/variant" (each part optional) at $pos (ICU's parseFilterID).
     *
     * @param list<string> $chars
     */
    public static function parseFilterId(array $chars, int &$pos): ?SingleId
    {
        $start = $pos;
        $specs = self::parseSpecs($chars, $pos, true);
        if ($specs === null) {
            $pos = $start;

            return null;
        }
        $single = self::specsToId($specs, self::FORWARD);
        $single->filter = $specs['filter'];

        return $single;
    }

    /**
     * @param list<string> $chars
     *
     * @return array{source: string, target: string, variant: string, sawSource: bool, filter: string}|null
     */
    private static function parseSpecs(array $chars, int &$pos, bool $allowFilter): ?array
    {
        $first = '';
        $source = '';
        $target = '';
        $variant = '';
        $filter = '';
        $delimiter = '';
        $specCount = 0;
        $start = $pos;

        while (true) {
            self::skipWhitespace($chars, $pos);
            if (!isset($chars[$pos])) {
                break;
            }
            if ($allowFilter && $filter === '' && UnicodeSet::startsAt($chars, $pos)) {
                $setStart = $pos;
                try {
                    UnicodeSet::parse($chars, $pos);
                } catch (\InvalidArgumentException $e) {
                    $pos = $start;

                    return null;
                }
                self::skipWhitespace($chars, $pos);
                $filter = \implode('', \array_slice($chars, $setStart, $pos - $setStart));
                continue;
            }
            if ($delimiter === '') {
                $c = $chars[$pos];
                if (($c === '-' && $target === '') || ($c === '/' && $variant === '')) {
                    $delimiter = $c;
                    ++$pos;
                    continue;
                }
            }
            if ($delimiter === '' && $specCount > 0) {
                break;
            }
            $spec = self::parseUnicodeIdentifier($chars, $pos);
            if ($spec === '') {
                break;
            }
            if ($delimiter === '') {
                $first = $spec;
            } elseif ($delimiter === '-') {
                $target = $spec;
            } else {
                $variant = $spec;
            }
            ++$specCount;
            $delimiter = '';
        }

        if ($first !== '') {
            if ($target === '') {
                $target = $first;
            } else {
                $source = $first;
            }
        }
        if ($source === '' && $target === '') {
            $pos = $start;

            return null;
        }
        $sawSource = true;
        if ($source === '') {
            $source = 'Any';
            $sawSource = false;
        }

        return ['source' => $source, 'target' => $target, 'variant' => $variant, 'sawSource' => $sawSource, 'filter' => $filter];
    }

    /**
     * @param array{source: string, target: string, variant: string, sawSource: bool, filter: string}|null $specs
     */
    private static function specsToId(?array $specs, int $dir): SingleId
    {
        if ($specs === null) {
            return new SingleId('', '');
        }
        $basicPrefix = '';
        if ($dir === self::FORWARD) {
            if ($specs['sawSource']) {
                $buf = $specs['source'] . '-';
            } else {
                $buf = '';
                $basicPrefix = $specs['source'] . '-';
            }
            $buf .= $specs['target'];
        } else {
            $buf = $specs['target'] . '-' . $specs['source'];
        }
        if ($specs['variant'] !== '') {
            $buf .= '/' . $specs['variant'];
        }
        $basicId = $basicPrefix . $buf;
        if ($specs['filter'] !== '') {
            $buf = $specs['filter'] . $buf;
        }

        return new SingleId($buf, $basicId);
    }

    /**
     * "Any-Upper" reversed is "Any-Lower", not "Upper-Any".
     *
     * @param array{source: string, target: string, variant: string, sawSource: bool, filter: string} $specs
     */
    private static function specsToSpecialInverse(array $specs): ?SingleId
    {
        if (\strcasecmp($specs['source'], 'Any') !== 0) {
            return null;
        }
        $inverse = self::$specialInverses[\strtolower($specs['target'])]
            ?? (Registry::isAnyTarget($specs['target']) ? 'Null' : null);
        if ($inverse === null) {
            return null;
        }
        $buf = $specs['filter'];
        if ($specs['sawSource']) {
            $buf .= 'Any-';
        }
        $buf .= $inverse;
        $basicId = 'Any-' . $inverse;
        if ($specs['variant'] !== '') {
            $buf .= '/' . $specs['variant'];
            $basicId .= '/' . $specs['variant'];
        }

        return new SingleId($buf, $basicId);
    }

    /**
     * Splits "source-target/variant" (ICU's IDtoSTV); a missing source is "Any".
     *
     * @return array{0: string, 1: string, 2: string, 3: bool} source, target, variant, sawSource
     */
    public static function idToStv(string $id): array
    {
        $source = 'Any';
        $sawSource = false;
        $sep = \strpos($id, '-');
        $var = \strpos($id, '/');
        if ($var === false) {
            $var = \strlen($id);
        }
        if ($sep === false) {
            $target = \substr($id, 0, $var);
            $variant = \substr($id, $var);
        } elseif ($sep < $var) {
            if ($sep > 0) {
                $source = \substr($id, 0, $sep);
                $sawSource = true;
            }
            $target = \substr($id, $sep + 1, $var - $sep - 1);
            $variant = \substr($id, $var);
        } else {
            if ($var > 0) {
                $source = \substr($id, 0, $var);
                $sawSource = true;
            }
            $variant = \substr($id, $var, $sep - $var);
            $target = \substr($id, $sep + 1);
        }

        return [$source, (string) $target, (string) \substr((string) $variant, 1), $sawSource];
    }

    public static function stvToId(string $source, string $target, string $variant): string
    {
        $id = ($source === '' ? 'Any' : $source) . '-' . $target;
        if ($variant !== '') {
            $id .= '/' . $variant;
        }

        return $id;
    }
}
