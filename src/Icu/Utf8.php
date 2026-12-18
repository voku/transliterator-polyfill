<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * UTF-8 helpers that work without ext-mbstring.
 *
 * @internal
 */
final class Utf8
{
    /**
     * @return list<string> one UTF-8 character per entry
     */
    public static function chars(string $string): array
    {
        if ($string === '') {
            return [];
        }

        $chars = \preg_split('//u', $string, -1, \PREG_SPLIT_NO_EMPTY);
        if ($chars === false) {
            throw new \InvalidArgumentException('invalid UTF-8');
        }

        return $chars;
    }

    /**
     * @return list<int>
     */
    public static function codePoints(string $string): array
    {
        if ($string === '') {
            return [];
        }
        if (\preg_match('/[\x80-\xFF]/', $string) === 0) {
            return \array_values((array) \unpack('C*', $string));
        }
        if (\function_exists('mb_convert_encoding')) {
            if (\preg_match('//u', $string) !== 1) {
                throw new \InvalidArgumentException('invalid UTF-8');
            }
            /** @var list<int> $codePoints */
            $codePoints = \array_values((array) \unpack('N*', (string) \mb_convert_encoding($string, 'UTF-32BE', 'UTF-8')));

            return $codePoints;
        }
        $codePoints = [];
        foreach (self::chars($string) as $char) {
            $codePoints[] = self::ord($char);
        }

        return $codePoints;
    }

    public static function ord(string $char): int
    {
        $byte = \ord($char[0]);
        if ($byte < 0x80) {
            return $byte;
        }
        if ($byte < 0xE0) {
            return (($byte & 0x1F) << 6) | (\ord($char[1]) & 0x3F);
        }
        if ($byte < 0xF0) {
            return (($byte & 0x0F) << 12) | ((\ord($char[1]) & 0x3F) << 6) | (\ord($char[2]) & 0x3F);
        }

        return (($byte & 0x07) << 18) | ((\ord($char[1]) & 0x3F) << 12) | ((\ord($char[2]) & 0x3F) << 6) | (\ord($char[3]) & 0x3F);
    }

    public static function chr(int $cp): string
    {
        if ($cp < 0x80) {
            return \chr($cp);
        }
        if ($cp < 0x800) {
            return \chr(0xC0 | ($cp >> 6)) . \chr(0x80 | ($cp & 0x3F));
        }
        if ($cp < 0x10000) {
            return \chr(0xE0 | ($cp >> 12)) . \chr(0x80 | (($cp >> 6) & 0x3F)) . \chr(0x80 | ($cp & 0x3F));
        }

        return \chr(0xF0 | ($cp >> 18)) . \chr(0x80 | (($cp >> 12) & 0x3F)) . \chr(0x80 | (($cp >> 6) & 0x3F)) . \chr(0x80 | ($cp & 0x3F));
    }

    public static function length(string $string): int
    {
        return (int) \preg_match_all('/./us', $string);
    }
}
