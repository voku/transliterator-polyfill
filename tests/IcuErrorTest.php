<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

use Voku\Transliterator\Transliterator;
use Voku\Transliterator\TransliteratorPolyfill;

/**
 * ICU4C's error tests (icu4c/source/test/intltest/trnserr.cpp, ICU 74.2), the cases PHP's API can express, with
 * the errors ext-intl reports for them (ICU 74.2). Not expressible: transliterate() with a UTransPosition and
 * insertion, registerInstance() / unregister(), UnicodeSet's own constructors and clone().
 *
 * @internal
 */
final class IcuErrorTest extends \PHPUnit\Framework\TestCase
{
    public const CASES = 7;

    /**
     * TestTransliteratorErrors: limit out of bounds, start after the limit.
     */
    public function testOffsetsOutOfBounds(): void
    {
        $t = Transliterator::create('Latin-Greek');
        static::assertNotNull($t);
        $text = 'A quick fox jumped over the lazy dog.';

        static::assertFalse($t->transliterate($text, 0, 100));
        static::assertSame(1, $t->getErrorCode());
        static::assertSame(
            'transliterator_transliterate: Neither "start" nor the "end" arguments can exceed the number of UTF-16 code units (in this case, 37): U_ILLEGAL_ARGUMENT_ERROR',
            $t->getErrorMessage()
        );

        if (\PHP_VERSION_ID >= 80000) {
            try {
                $t->transliterate($text, 100, \strlen($text) - 1);
                static::fail('start after end');
            } catch (\ValueError $e) {
                static::assertSame('Transliterator::transliterate(): Argument #2 ($start) must be less than or equal to argument #3 ($end)', $e->getMessage());
            }
        }
    }

    /**
     * TestTransliteratorErrors: a bogus ID, the inverse of rules that are not registered, malformed rules.
     */
    public function testBogusIdsAndRules(): void
    {
        static::assertNull(Transliterator::create('LATINGREEK-GREEKLATIN'));
        static::assertSame(65569, TransliteratorPolyfill::getErrorCode());
        static::assertSame('transliterator_create: unable to open ICU transliterator with id "LATINGREEK-GREEKLATIN": U_INVALID_ID', TransliteratorPolyfill::getErrorMessage());

        $rules = Transliterator::createFromRules('zzz > Z; f <> ph');
        static::assertNotNull($rules);
        static::assertNull($rules->createInverse());
        static::assertSame(65569, TransliteratorPolyfill::getErrorCode());
        static::assertSame('transliterator_create_inverse: could not create inverse ICU transliterator: U_INVALID_ID', TransliteratorPolyfill::getErrorMessage());

        static::assertNull(Transliterator::createFromRules('a } [b-g m-p '));
        static::assertSame(
            'transliterator_create_from_rules: unable to create ICU transliterator from rules (parse error at offset 0, before or at "a } [b-g m-p "): U_MALFORMED_SET',
            TransliteratorPolyfill::getErrorMessage()
        );
    }

    /**
     * TestUnicodeSetErrors: a set with an unclosed bracket.
     */
    public function testBadSet(): void
    {
        static::assertNull(Transliterator::createFromRules('[[:L:]-[0x0300-0x0400] > x;'));
        static::assertSame(
            'transliterator_create_from_rules: unable to create ICU transliterator from rules (parse error at offset 0, before or at "[[:L:]-[0x0300-"): U_MALFORMED_SET',
            TransliteratorPolyfill::getErrorMessage()
        );
    }

    /**
     * TestRBTErrors: rules in reverse, and the ID they would have is not registered.
     */
    public function testReverseRulesAndUnregisteredId(): void
    {
        $t = Transliterator::createFromRules('ab>y', Transliterator::REVERSE);
        static::assertNotNull($t);
        static::assertSame('ab y', $t->transliterate('ab y'));
        static::assertSame('RulesTransPHP', $t->id);

        static::assertNull(Transliterator::create('MyRandom-YReverse', Transliterator::REVERSE));
        static::assertSame(65569, TransliteratorPolyfill::getErrorCode());
    }
}
