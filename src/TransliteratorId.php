<?php

declare(strict_types=1);

namespace Voku\Transliterator;

/**
 * @internal
 */
final class TransliteratorId
{
    public static function isValidUtf8(string $string): bool
    {
        return \preg_match('//u', $string) === 1;
    }
}
