<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

use voku\helper\UTF8;

/**
 * Lexical helpers shared by the UnicodeSet and the rule parser; patterns are lists of UTF-8 characters.
 *
 * @internal
 */
final class Pattern
{
    /**
     * @param list<string> $chars
     */
    public static function skipWhitespace(array $chars, int &$pos): void
    {
        while (isset($chars[$pos]) && self::isWhitespace($chars[$pos])) {
            ++$pos;
        }
    }

    /**
     * Unicode Pattern_White_Space.
     */
    public static function isWhitespace(string $char): bool
    {
        return $char === ' ' || $char === "\t" || $char === "\n" || $char === "\r" || $char === "\x0B" || $char === "\x0C"
            || $char === "\u{85}" || $char === "\u{200E}" || $char === "\u{200F}" || $char === "\u{2028}" || $char === "\u{2029}";
    }

    /** @var UnicodeSet|null */
    private static $identifierStart;

    /** @var UnicodeSet|null */
    private static $identifierPart;

    /**
     * u_isIDStart(): since ICU 74 the same as the ID_Start property.
     *
     * Rule variables are read one UTF-16 code unit at a time (ParseData::parseReference() uses charAt()), so
     * a supplementary character never starts or continues one there: pass $bmpOnly for them. IDs are read by
     * code point (ICU_Utility::parseUnicodeIdentifier()).
     */
    public static function isIdentifierStart(string $char, bool $bmpOnly = false): bool
    {
        if ($char === '') {
            return false;
        }
        if (self::$identifierStart === null) {
            self::$identifierStart = UnicodeSet::fromPattern('[:ID_Start:]');
        }
        $c = UTF8::ord($char);

        return ($bmpOnly === false || $c <= 0xFFFF) && self::$identifierStart->contains($c);
    }

    /**
     * u_isIDPart(): since ICU 74 the same as the ID_Continue property, see isIdentifierStart().
     */
    public static function isIdentifierPart(string $char, bool $bmpOnly = false): bool
    {
        if ($char === '') {
            return false;
        }
        if (self::$identifierPart === null) {
            self::$identifierPart = UnicodeSet::fromPattern('[:ID_Continue:]');
        }
        $c = UTF8::ord($char);

        return ($bmpOnly === false || $c <= 0xFFFF) && self::$identifierPart->contains($c);
    }

    /**
     * Reads "$name" at $pos (pointing at "$") and returns the name (BMP only, see isIdentifierStart()).
     *
     * @param list<string> $chars
     */
    public static function readIdentifier(array $chars, int &$pos): string
    {
        ++$pos;
        $name = '';
        while (isset($chars[$pos]) && self::isIdentifierPart($chars[$pos], true)) {
            $name .= $chars[$pos++];
        }

        return $name;
    }

    /**
     * Reads a backslash escape at $pos (pointing at "\") like ICU's unescapeAt().
     *
     * @param list<string> $chars
     */
    public static function readEscape(array $chars, int &$pos): int
    {
        ++$pos;
        if (!isset($chars[$pos])) {
            throw new \InvalidArgumentException('trailing backslash');
        }
        $c = $chars[$pos++];

        switch ($c) {
            case 'u':
                if (($chars[$pos] ?? '') === '{') {
                    return self::readBracedHex($chars, $pos);
                }

                return self::readHex($chars, $pos, 4, 4);
            case 'U':
                return self::readHex($chars, $pos, 8, 8);
            case 'x':
                if (($chars[$pos] ?? '') === '{') {
                    return self::readBracedHex($chars, $pos);
                }

                return self::readHex($chars, $pos, 1, 2);
            case 'a':
                return 0x07;
            case 'b':
                return 0x08;
            case 'e':
                return 0x1B;
            case 'f':
                return 0x0C;
            case 'n':
                return 0x0A;
            case 'r':
                return 0x0D;
            case 't':
                return 0x09;
            case 'v':
                return 0x0B;
            case 'c':
                if (!isset($chars[$pos])) {
                    // u_unescapeAt(): a "\c" at the end is "c"
                    return 0x63;
                }

                return UTF8::ord($chars[$pos++]) & 0x1F;
            case 'N':
                throw new \InvalidArgumentException('\N{name} escapes are not supported');
        }

        if ($c >= '0' && $c <= '7') {
            $value = (int) $c;
            for ($i = 0; $i < 2 && isset($chars[$pos]) && $chars[$pos] >= '0' && $chars[$pos] <= '7'; ++$i) {
                $value = $value * 8 + (int) $chars[$pos++];
            }

            return $value;
        }

        return UTF8::ord($c);
    }

    /**
     * Reads quoted text at $pos (pointing at "'"): "''" is an apostrophe, "'a''b'" is "a'b".
     *
     * @param list<string> $chars
     *
     * @return list<int>
     */
    public static function readQuoted(array $chars, int &$pos): array
    {
        ++$pos;
        if (($chars[$pos] ?? '') === "'") {
            ++$pos;

            return [0x27];
        }

        $result = [];
        while (true) {
            if (!isset($chars[$pos])) {
                throw new \InvalidArgumentException('unterminated quote');
            }
            if ($chars[$pos] === "'") {
                if (($chars[$pos + 1] ?? '') === "'") {
                    $result[] = 0x27;
                    $pos += 2;
                    continue;
                }
                ++$pos;

                return $result;
            }
            $result[] = UTF8::ord($chars[$pos++]);
        }
    }

    /**
     * @param list<string> $chars
     */
    private static function readHex(array $chars, int &$pos, int $min, int $max): int
    {
        $hex = '';
        while (\strlen($hex) < $max && isset($chars[$pos]) && \preg_match('/^[0-9A-Fa-f]$/', $chars[$pos]) === 1) {
            $hex .= $chars[$pos++];
        }
        if (\strlen($hex) < $min) {
            throw new \InvalidArgumentException('invalid hex escape');
        }

        return (int) \hexdec($hex);
    }

    /**
     * @param list<string> $chars
     */
    private static function readBracedHex(array $chars, int &$pos): int
    {
        ++$pos;
        $hex = '';
        while (isset($chars[$pos]) && $chars[$pos] !== '}') {
            $hex .= $chars[$pos++];
        }
        ++$pos;
        if ($hex === '' || \preg_match('/^[0-9A-Fa-f]+$/', $hex) !== 1 || \strlen($hex) > 8) {
            throw new \InvalidArgumentException('invalid \x{...} escape');
        }

        return (int) \hexdec($hex);
    }
}
