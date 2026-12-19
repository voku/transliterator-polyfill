<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

use Voku\Transliterator\TransliteratorPolyfill;

/**
 * Any-Lower / Any-Upper / Any-Title do not depend on mb_internal_encoding(): neither the results nor the
 * one-time probe for case mappings newer than ICU 74.2 (Unicode 15.1), which is cached for the process.
 *
 * @internal
 */
final class CaseInternalEncodingTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testFirstCallUnderAnotherInternalEncoding(): void
    {
        if (!\function_exists('mb_internal_encoding') || !\extension_loaded('mbstring')) {
            static::markTestSkipped('needs ext-mbstring');
        }

        // portable-utf8 leaves the application's encoding alone
        if (!\defined('PORTABLE_UTF8__DISABLE_AUTO_ENCODING')) {
            \define('PORTABLE_UTF8__DISABLE_AUTO_ENCODING', true);
        }

        $before = \mb_internal_encoding();

        try {
            \mb_internal_encoding('ISO-8859-1');

            // the first case transliteration in this process, so the probe runs now
            static::assertSame('ÄΣΑΣ Ǆ', TransliteratorPolyfill::transliterate('Any-Upper', 'äσας ǆ'));
            static::assertSame('äσας', TransliteratorPolyfill::transliterate('Any-Lower', 'ÄΣΑΣ'));
            static::assertSame('ǅemal ǲ', TransliteratorPolyfill::transliterate('Any-Title', 'ǆEMAL ǳ'));
            static::assertSame('ISO-8859-1', \mb_internal_encoding());

            \mb_internal_encoding('UTF-8');

            // Unicode 16 added these case pairs, ICU 74.2 has none (PHP 8.4+ mbstring does)
            static::assertSame("\u{1C89}", TransliteratorPolyfill::transliterate('Any-Lower', "\u{1C89}"));
            static::assertSame("\u{0264}", TransliteratorPolyfill::transliterate('Any-Upper', "\u{0264}"));
            static::assertSame("\u{A7CB}", TransliteratorPolyfill::transliterate('Any-Lower', "\u{A7CB}"));
            static::assertSame('ÄÖÜ', TransliteratorPolyfill::transliterate('Any-Upper', 'äöü'));
        } finally {
            \mb_internal_encoding((string) $before);
        }
    }
}
