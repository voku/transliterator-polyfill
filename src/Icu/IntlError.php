<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

use voku\helper\UTF8;

/**
 * ext-intl's error reporting: an ICU error code plus a message, formatted like intl_get_error_message().
 *
 * @internal
 */
final class IntlError
{
    private const PARSE_ERRORS = [
        'U_BAD_VARIABLE_DEFINITION', 'U_MALFORMED_RULE', 'U_MALFORMED_SET', 'U_MALFORMED_SYMBOL_REFERENCE',
        'U_MALFORMED_UNICODE_ESCAPE', 'U_MALFORMED_VARIABLE_DEFINITION', 'U_MALFORMED_VARIABLE_REFERENCE',
        'U_MISMATCHED_SEGMENT_DELIMITERS', 'U_MISPLACED_ANCHOR_START', 'U_MISPLACED_CURSOR_OFFSET',
        'U_MISPLACED_QUANTIFIER', 'U_MISSING_OPERATOR', 'U_MISSING_SEGMENT_CLOSE', 'U_MULTIPLE_ANTE_CONTEXTS',
        'U_MULTIPLE_CURSORS', 'U_MULTIPLE_POST_CONTEXTS', 'U_TRAILING_BACKSLASH', 'U_UNDEFINED_SEGMENT_REFERENCE',
        'U_UNDEFINED_VARIABLE', 'U_UNQUOTED_SPECIAL', 'U_UNTERMINATED_QUOTE', 'U_RULE_MASK_ERROR',
        'U_MISPLACED_COMPOUND_FILTER', 'U_MULTIPLE_COMPOUND_FILTERS', 'U_INVALID_RBT_SYNTAX',
        'U_INVALID_PROPERTY_PATTERN', 'U_MALFORMED_PRAGMA', 'U_UNCLOSED_SEGMENT', 'U_ILLEGAL_CHAR_IN_SEGMENT',
        'U_VARIABLE_RANGE_EXHAUSTED', 'U_VARIABLE_RANGE_OVERLAP', 'U_ILLEGAL_CHARACTER',
        'U_INTERNAL_TRANSLITERATOR_ERROR', 'U_INVALID_ID', 'U_INVALID_FUNCTION',
    ];

    private const CODES = [
        'U_ZERO_ERROR' => 0,
        'U_ILLEGAL_ARGUMENT_ERROR' => 1,
        'U_INVALID_CHAR_FOUND' => 10,
    ];

    /**
     * @var int
     */
    public $code = 0;

    /**
     * @var string
     */
    public $message = '';

    public function reset(): void
    {
        $this->code = 0;
        $this->message = '';
    }

    public function set(string $codeName, string $message): void
    {
        $this->code = self::code($codeName);
        $this->message = $message;
    }

    /**
     * intl_get_error_message(): "<message>: <error name>", or the error name alone.
     */
    public function getMessage(): string
    {
        $name = self::name($this->code);

        return $this->message === '' ? $name : $this->message . ': ' . $name;
    }

    public static function code(string $name): int
    {
        if (isset(self::CODES[$name])) {
            return self::CODES[$name];
        }
        $i = \array_search($name, self::PARSE_ERRORS, true);
        if ($i === false) {
            throw new \LogicException('unknown ICU error ' . $name);
        }

        return 0x10000 + $i;
    }

    public static function name(int $code): string
    {
        $name = \array_search($code, self::CODES, true);
        if ($name !== false) {
            return $name;
        }

        return self::PARSE_ERRORS[$code - 0x10000] ?? 'U_ILLEGAL_ARGUMENT_ERROR';
    }

    /**
     * ext-intl's intl_parse_error_to_string() for a rule syntax error in $rules.
     */
    public static function parseError(RuleSyntaxException $e, string $rules): string
    {
        if ($e->preContext !== null && $e->postContext !== null) {
            $pre = self::context(self::units($e->preContext), 0, 15, 'pre');
            $post = self::context(self::units($e->postContext), 0, 15, 'post');

            return 'parse error' . ($pre !== '' ? ' after "' . $pre . '"' : '')
                . ($pre !== '' && $post !== '' ? ',' : '') . ($post !== '' ? ' before or at "' . $post . '"' : '');
        }
        if ($e->offset < 0) {
            return 'no parse error';
        }
        // UParseError holds at most 15 UTF-16 code units on either side; a split surrogate pair does not convert
        $units = self::units($rules);
        $offset = 0;
        $i = 0;
        foreach ($units as $u => $unit) {
            if ($unit !== null) {
                if ($i === $e->offset) {
                    break;
                }
                ++$i;
            }
            $offset = $u + 1;
        }
        $pre = self::context($units, \max(0, $offset - 15), $offset, 'pre');
        $post = self::context($units, $offset, \min(\count($units), $offset + 15), 'post');
        $out = 'parse error at offset ' . $offset;
        if ($pre !== '') {
            $out .= ', after "' . $pre . '"';
        }
        if ($post !== '') {
            $out .= ', before or at "' . $post . '"';
        }

        return $out;
    }

    /**
     * UTF-16 code units: each character, then null for the trail surrogate of a supplementary one.
     *
     * @return list<string|null>
     */
    private static function units(string $string): array
    {
        $units = [];
        foreach (UTF8::str_split($string) as $c) {
            $units[] = $c;
            if (UTF8::ord($c) > 0xFFFF) {
                $units[] = null;
            }
        }

        return $units;
    }

    /**
     * @param list<string|null> $units
     */
    private static function context(array $units, int $from, int $to, string $which): string
    {
        $slice = \array_slice($units, $from, $to - $from);
        if ($slice === []) {
            return '';
        }
        if ($slice[0] === null || (\end($slice) !== null && \array_key_exists($to, $units) && $units[$to] === null)) {
            return '(could not convert parser error ' . $which . '-context to UTF-8)';
        }

        return \implode('', \array_filter($slice, 'is_string'));
    }
}
