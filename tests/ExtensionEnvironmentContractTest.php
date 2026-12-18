<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

use Voku\Transliterator\TransliteratorPolyfill;

/**
 * Environment-dependent behavior is an explicit contract, not ICU parity.
 *
 * The CI matrix sets the expectation variables to catch a mistakenly enabled
 * extension; in an ordinary local run the tests use the actual environment.
 *
 * @internal
 */
final class ExtensionEnvironmentContractTest extends \PHPUnit\Framework\TestCase
{
    public function testConfiguredExtensionModesAreActuallyApplied(): void
    {
        $intl = \getenv('POLYFILL_EXPECT_INTL');
        $mbstring = \getenv('POLYFILL_EXPECT_MBSTRING');
        if ($intl === false && $mbstring === false) {
            static::markTestSkipped('POLYFILL_EXPECT_INTL / POLYFILL_EXPECT_MBSTRING are only set in CI');
        }

        if ($intl !== false) {
            static::assertSame($intl === '1', \extension_loaded('intl'));
        }

        if ($mbstring !== false) {
            // not function_exists(): voku/portable-utf8 brings symfony/polyfill-mbstring
            static::assertSame($mbstring === '1', \extension_loaded('mbstring'));
        }
    }

    public function testNfcWorksWithAndWithoutIntl(): void
    {
        // without ext-intl, symfony/polyfill-intl-normalizer provides \Normalizer
        static::assertSame('é', TransliteratorPolyfill::transliterate('NFC', "e\u{0301}"));
    }

    public function testUnicodeUppercaseDoesNotNeedMbstring(): void
    {
        // the case mappings are ICU's own data (resources/unicode/case.php), not mb_strtoupper()
        static::assertSame('ÄSS', TransliteratorPolyfill::transliterate('Any-Upper', 'äß'));
    }
}
