<?php

declare(strict_types=1);

namespace Voku\Transliterator;

use Voku\Transliterator\Icu\IntlError;
use Voku\Transliterator\Icu\Text;
use voku\helper\UTF8;

/**
 * Polyfill of ext-intl's transliterator_transliterate(): ICU's transliteration engine and ICU 74's rules, in plain
 * PHP.
 *
 * As in ext-intl, errors return false and are reported through getErrorCode() / getErrorMessage() (for
 * intl_get_error_code() / intl_get_error_message()); only an ID that cannot be created triggers a warning
 * (E_USER_WARNING here, E_WARNING in ext-intl).
 */
final class TransliteratorPolyfill
{
    /**
     * Transliterators created from IDs, by ID; the error code and message of an ID that failed.
     *
     * @var array<string, Transliterator|array{0: int, 1: string}>
     */
    private static $cache = [];

    /**
     * @var IntlError|null
     */
    private static $lastError;

    /**
     * transliterator_transliterate(): returns false on failure; an ID that cannot be created triggers a warning.
     *
     * @param Transliterator|string|mixed $transliterator a Transliterator or an ID like "Any-Latin; Latin-ASCII"
     * @param int                         $start          UTF-16 code unit offset where transliteration starts
     * @param int                         $end            UTF-16 code unit offset where it ends, -1 for the end
     *
     * @return string|false
     */
    public static function transliterate($transliterator, string $string, int $start = 0, int $end = -1)
    {
        self::lastError()->reset();
        if (!$transliterator instanceof Transliterator) {
            if (\is_scalar($transliterator) || $transliterator === null
                || (\is_object($transliterator) && \method_exists($transliterator, '__toString'))) {
                // ext-intl takes Transliterator|string, so PHP casts scalars and Stringable objects
                $transliterator = (string) $transliterator;
            } else {
                $message = 'transliterator_transliterate(): Argument #1 ($transliterator) must be of type Transliterator|string, '
                    . \gettype($transliterator) . ' given';
                if (\PHP_VERSION_ID >= 80000) {
                    throw new \TypeError($message);
                }
                \trigger_error($message, \E_USER_WARNING);

                return false;
            }
            $transliterator = self::fromId($transliterator);
            if ($transliterator === null) {
                return false;
            }
        }

        return self::run($transliterator, $string, $start, $end, false);
    }

    /**
     * The body of transliterator_transliterate() and \Transliterator::transliterate().
     *
     * @internal
     *
     * @return string|false
     */
    public static function run(Transliterator $transliterator, string $string, int $start, int $end, bool $isMethod)
    {
        $error = self::lastError();
        $error->reset();
        if (!self::validateOffsets($start, $end, $isMethod)) {
            return false;
        }
        $own = $transliterator->error();
        $own->reset();
        if (!TransliteratorId::isValidUtf8($string)) {
            $error->set('U_INVALID_CHAR_FOUND', 'String conversion of string to UTF-16 failed');
            $own->set('U_INVALID_CHAR_FOUND', 'String conversion of string to UTF-16 failed');

            return false;
        }

        $text = Text::fromString($string);
        $length = $text->length();
        if ($start === 0 && $end === -1) {
            $transliterator->transliterateText($text, 0, $length);
        } else {
            // offsets count UTF-16 code units, as in ext-intl
            $utf16Length = $length;
            foreach ($text->codePoints() as $c) {
                if ($c > 0xFFFF) {
                    ++$utf16Length;
                }
            }
            if ($start > $utf16Length || $end > $utf16Length) {
                $message = 'transliterator_transliterate: Neither "start" nor the "end" arguments can exceed the number of UTF-16 code units (in this case, '
                    . $utf16Length . ')';
                $error->set('U_ILLEGAL_ARGUMENT_ERROR', $message);
                $own->set('U_ILLEGAL_ARGUMENT_ERROR', $message);

                return false;
            }
            $startIndex = self::splitAt($text, $start);
            $limit = $end === -1 ? $text->length() : self::splitAt($text, $end);
            $transliterator->transliterateText($text, $startIndex, $limit);
        }

        $result = self::toUtf8($text->codePoints());
        if ($result === null) {
            $error->set('U_INVALID_CHAR_FOUND', 'Error converting value to UTF-8');
            $own->set('U_INVALID_CHAR_FOUND', 'Error converting value to UTF-8');

            return false;
        }

        return $result;
    }

    /**
     * Like intl_get_error_code(): the ICU error code of the last call to this polyfill (0: none).
     */
    public static function getErrorCode(): int
    {
        return self::lastError()->code;
    }

    /**
     * Like intl_get_error_message(): the error message of the last call to this polyfill ("U_ZERO_ERROR": none).
     */
    public static function getErrorMessage(): string
    {
        return self::lastError()->getMessage();
    }

    /**
     * @internal
     */
    public static function lastError(): IntlError
    {
        if (self::$lastError === null) {
            self::$lastError = new IntlError();
        }

        return self::$lastError;
    }

    /**
     * @return Transliterator|null
     */
    private static function fromId(string $id)
    {
        $error = self::lastError();
        if (!\array_key_exists($id, self::$cache)) {
            if (\count(self::$cache) >= 100) {
                self::$cache = [];
            }
            self::$cache[$id] = Transliterator::create($id) ?? [$error->code, $error->message];
        }
        $cached = self::$cache[$id];
        if ($cached instanceof Transliterator) {
            return $cached;
        }
        $error->code = $cached[0];
        $error->message = $cached[1];
        \trigger_error(
            'transliterator_transliterate(): Could not create transliterator with ID "' . $id . '" (' . $error->getMessage() . ')',
            \E_USER_WARNING
        );

        return null;
    }

    /**
     * The code point index of a UTF-16 offset. ICU works on UTF-16, so an offset inside a surrogate pair splits
     * the pair into its two surrogates, which the transliterators then see as two code points.
     */
    private static function splitAt(Text $text, int $utf16Offset): int
    {
        $units = 0;
        foreach ($text->codePoints() as $i => $c) {
            if ($units === $utf16Offset) {
                return $i;
            }
            if ($c > 0xFFFF && $units + 1 === $utf16Offset) {
                $c -= 0x10000;
                $text->replace($i, $i + 1, [0xD800 | ($c >> 10), 0xDC00 | ($c & 0x3FF)]);

                return $i + 1;
            }
            $units += $c > 0xFFFF ? 2 : 1;
        }

        return $text->length();
    }

    /**
     * UTF-8 of the transliterated code points: surrogate pairs join again, a lone surrogate does not convert.
     *
     * @param array<int, int> $codePoints
     */
    private static function toUtf8(array $codePoints): ?string
    {
        if ($codePoints === []) {
            return '';
        }
        if (\max($codePoints) < 0x80) {
            return \pack('C*', ...$codePoints);
        }
        if (\function_exists('mb_convert_encoding')) {
            $utf32 = \pack('N*', ...$codePoints);
            // false for a surrogate: a pair has to be joined below, a lone one is an error
            if (\mb_check_encoding($utf32, 'UTF-32BE')) {
                return (string) \mb_convert_encoding($utf32, 'UTF-8', 'UTF-32BE');
            }
        }
        $out = '';
        $count = \count($codePoints);
        for ($i = 0; $i < $count; ++$i) {
            $c = $codePoints[$i];
            if ($c < 0x80) {
                $out .= \chr($c);

                continue;
            }
            if ($c >= 0xD800 && $c <= 0xDFFF) {
                $next = $codePoints[$i + 1] ?? 0;
                if ($c > 0xDBFF || $next < 0xDC00 || $next > 0xDFFF) {
                    return null;
                }
                $c = 0x10000 + (($c - 0xD800) << 10) + ($next - 0xDC00);
                ++$i;
            }
            $out .= UTF8::chr($c);
        }

        return $out;
    }

    /**
     * ext-intl's checks, in its order: PHP 8 throws a ValueError; PHP 7 returned false with U_ILLEGAL_ARGUMENT_ERROR.
     */
    private static function validateOffsets(int $start, int $end, bool $isMethod): bool
    {
        $function = $isMethod ? 'Transliterator::transliterate()' : 'transliterator_transliterate()';
        $startArg = $isMethod ? 2 : 3;
        if ($end < -1) {
            return self::failForInvalidOffsets(
                $function . ': Argument #' . ($startArg + 1) . ' ($end) must be greater than or equal to -1',
                'transliterator_transliterate: "end" argument should be either non-negative or -1'
            );
        }
        if ($start < 0 || ($end !== -1 && $start > $end)) {
            return self::failForInvalidOffsets(
                $function . ': Argument #' . $startArg . ' ($start) must be '
                . ($start < 0 ? 'greater than or equal to 0' : 'less than or equal to argument #' . ($startArg + 1) . ' ($end)'),
                'transliterator_transliterate: "start" argument should be non-negative and not bigger than "end" (if defined)'
            );
        }

        return true;
    }

    private static function failForInvalidOffsets(string $valueError, string $php7Message): bool
    {
        if (\PHP_VERSION_ID >= 80000) {
            throw new \ValueError($valueError);
        }
        self::lastError()->set('U_ILLEGAL_ARGUMENT_ERROR', $php7Message);

        return false;
    }
}
