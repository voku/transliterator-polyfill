<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

use Voku\Transliterator\Transliterator;
use Voku\Transliterator\TransliteratorPolyfill;

/**
 * PHP's own ext/intl transliterator PHPT tests, ported to the polyfill.
 *
 * Every expectation was checked against ext-intl (PHP 8.3, ICU 74). Error messages follow PHP 8.3's format; newer
 * PHP versions prefix them with the method name ("Transliterator::create(): ..."), and PHP 8.6+ can throw
 * IntlException where 8.3 returns false.
 *
 * Ported:
 * - transliterator_create_basic.phpt, transliterator_create_error.phpt
 * - transliterator_create_from_rule_basic.phpt, transliterator_create_from_rule_error.phpt
 * - transliterator_create_inverse_basic.phpt, transliterator_property_id.phpt, transliterator_clone.phpt
 * - transliterator_get_error_message_basic.phpt, transliterator_list_ids_basic.phpt
 * - transliterator_transliterate_basic.phpt, transliterator_transliterate_error.phpt,
 *   transliterator_transliterate_variant1.phpt, transliterator_transliterate_leak.phpt (its first half)
 * - transliterator_to_rules_basic.phpt: only the transliteration, as toRules() is a PHP 8.7 API
 *
 * Not ported: transliterator_child.phpt and the second half of transliterator_transliterate_leak.phpt (the
 * polyfill's Transliterator is final), transliterator_to_rules_*.phpt (no toRules()).
 *
 * Differences from ext-intl: warnings are E_USER_WARNING instead of E_WARNING; ValueError messages for
 * transliterator_transliterate() number the arguments as PHP 8.4+ does (PHP 8.3 says "Argument #2 ($string)" where
 * it means $start).
 *
 * @internal
 */
final class TransliteratorPolyfillUpstreamCompatibilityTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @return array{result: mixed, warning: string|null}
     */
    private static function capture(callable $callback): array
    {
        $warning = null;
        \set_error_handler(static function (int $errno, string $errstr) use (&$warning): bool {
            $warning = $errstr;

            return true;
        }, \E_USER_WARNING);

        try {
            $result = $callback();
        } finally {
            \restore_error_handler();
        }

        return ['result' => $result, 'warning' => $warning];
    }

    /**
     * @return string the ValueError's message (PHP 8), or the intl error message (PHP 7)
     */
    private static function invalidArgument(callable $callback): string
    {
        if (\PHP_VERSION_ID >= 80000) {
            try {
                $callback();
            } catch (\ValueError $e) {
                return $e->getMessage();
            }
            static::fail('Expected a ValueError');
        }
        static::assertFalse($callback());
        static::assertSame(1, TransliteratorPolyfill::getErrorCode());

        return TransliteratorPolyfill::getErrorMessage();
    }

    // transliterator_create_basic.phpt

    public function testCreateBasic(): void
    {
        $t = Transliterator::create('any-latin');

        static::assertInstanceOf(Transliterator::class, $t);
        static::assertSame('any-latin', $t->id);
        static::assertSame('any-latin', $t->getId());
    }

    // transliterator_create_error.phpt

    public function testCreateError(): void
    {
        $captured = self::capture(static function () {
            return Transliterator::create('inexistent id');
        });
        static::assertNull($captured['result']);
        static::assertNull($captured['warning']);
        static::assertSame(
            'transliterator_create: unable to open ICU transliterator with id "inexistent id": U_INVALID_ID',
            TransliteratorPolyfill::getErrorMessage()
        );
        static::assertSame(65569, TransliteratorPolyfill::getErrorCode());

        static::assertNull(Transliterator::create("bad UTF-8 \x8F"));
        static::assertSame(
            'String conversion of id to UTF-16 failed: U_INVALID_CHAR_FOUND',
            TransliteratorPolyfill::getErrorMessage()
        );
        static::assertSame(10, TransliteratorPolyfill::getErrorCode());
    }

    // transliterator_create_from_rule_basic.phpt

    public function testCreateFromRulesBasic(): void
    {
        $rules = "α <> y;\n\\`\\` } a > “;";

        $t = Transliterator::createFromRules($rules);
        static::assertInstanceOf(Transliterator::class, $t);
        static::assertSame('RulesTransPHP', $t->id);
        static::assertSame('“akk ``bkk “aooy', $t->transliterate('``akk ``bkk ``aooy'));

        $u = Transliterator::createFromRules($rules, Transliterator::REVERSE);
        static::assertInstanceOf(Transliterator::class, $u);
        static::assertSame('``akk ``bkk ``aooα', $u->transliterate('``akk ``bkk ``aooy'));
    }

    // transliterator_create_from_rule_error.phpt

    public function testCreateFromRulesError(): void
    {
        static::assertNull(Transliterator::createFromRules("\x8Fss"));
        static::assertSame(
            'String conversion of rules to UTF-16 failed: U_INVALID_CHAR_FOUND',
            TransliteratorPolyfill::getErrorMessage()
        );

        static::assertNull(Transliterator::createFromRules("\\`\\` } a > “;\n\\`\\` } a > b;"));
        static::assertSame(
            'transliterator_create_from_rules: unable to create ICU transliterator from rules '
            . '(parse error after "{\'``\'}a > “;", before or at "{\'``\'}a > b;"): U_RULE_MASK_ERROR',
            TransliteratorPolyfill::getErrorMessage()
        );

        static::assertNull(Transliterator::createFromRules('ffff'));
        static::assertSame(
            'transliterator_create_from_rules: unable to create ICU transliterator from rules '
            . '(parse error at offset 0, before or at "ffff"): U_MISSING_OPERATOR',
            TransliteratorPolyfill::getErrorMessage()
        );
    }

    // transliterator_create_inverse_basic.phpt and transliterator_property_id.phpt

    public function testCreateInverseBasic(): void
    {
        $tr = Transliterator::create('Katakana-Latin');
        static::assertInstanceOf(Transliterator::class, $tr);
        static::assertSame('Katakana-Latin', $tr->id);

        $original = 'オーシャンビュー';
        $latin = $tr->transliterate($original);
        static::assertSame('ōshanbyū', $latin);

        $inverse = $tr->createInverse();
        static::assertInstanceOf(Transliterator::class, $inverse);
        static::assertSame('Latin-Katakana', $inverse->id);
        static::assertSame($original, $inverse->transliterate($latin));
    }

    public function testCreateInverseOfACompoundId(): void
    {
        $tr = Transliterator::create('Any-Latin; Hex-Any');
        static::assertInstanceOf(Transliterator::class, $tr);

        $inverse = $tr->createInverse();
        static::assertInstanceOf(Transliterator::class, $inverse);
        static::assertSame('Any-Hex;Any-Null', $inverse->id);
        static::assertSame(0, TransliteratorPolyfill::getErrorCode());
    }

    // transliterator_clone.phpt

    public function testClone(): void
    {
        $t = Transliterator::create('hex-any');
        static::assertInstanceOf(Transliterator::class, $t);
        static::assertSame('a 万', $t->transliterate('a U+4E07'));

        $u = clone $t;
        static::assertSame('hex-any', $u->id);
        static::assertSame('a 万', $u->transliterate('a U+4E07'));
    }

    // transliterator_get_error_message_basic.phpt

    public function testGetErrorMessageBasic(): void
    {
        $t = Transliterator::create('[\p{Bidi_Mirrored}] Hex');
        static::assertInstanceOf(Transliterator::class, $t);

        static::assertFalse($t->transliterate("\x8F"));
        static::assertSame(10, $t->getErrorCode());
        static::assertSame('String conversion of string to UTF-16 failed: U_INVALID_CHAR_FOUND', $t->getErrorMessage());

        static::assertSame('', $t->transliterate(''));
        static::assertSame(0, $t->getErrorCode());
        static::assertSame('U_ZERO_ERROR', $t->getErrorMessage());
    }

    // transliterator_list_ids_basic.phpt

    public function testListIdsBasic(): void
    {
        $ids = Transliterator::listIDs();

        static::assertGreaterThan(100, \count($ids));
        static::assertContains('Latin-ASCII', $ids);
        static::assertContains('Any-Latin', $ids);
    }

    // transliterator_transliterate_basic.phpt

    public function testTransliterateBasic(): void
    {
        $t = Transliterator::create('Latin; Title');
        static::assertInstanceOf(Transliterator::class, $t);
        $s = 'Κοντογιαννάτος, Βασίλης';

        static::assertSame('Kontogiannátos, Basílēs', $t->transliterate($s));
        static::assertSame('Kontogiannátos, Basílēs', TransliteratorPolyfill::transliterate($t, $s));
        static::assertSame('ΚονTogiannátos, Basílēs', $t->transliterate($s, 3));
        static::assertSame('ΚονTογιαννάτος, Βασίλης', $t->transliterate($s, 3, 4));
    }

    // transliterator_transliterate_error.phpt

    public function testTransliterateErrorStartPastTheEnd(): void
    {
        $tr = Transliterator::create('latin');
        static::assertInstanceOf(Transliterator::class, $tr);

        $captured = self::capture(static function () use ($tr) {
            return TransliteratorPolyfill::transliterate($tr, 'str', 7);
        });
        static::assertFalse($captured['result']);
        static::assertNull($captured['warning']);
        static::assertSame(
            'transliterator_transliterate: Neither "start" nor the "end" arguments can exceed the number of UTF-16 code units (in this case, 3): U_ILLEGAL_ARGUMENT_ERROR',
            TransliteratorPolyfill::getErrorMessage()
        );
        static::assertSame(1, $tr->getErrorCode());
    }

    public function testTransliterateErrorInvalidOffsets(): void
    {
        $tr = Transliterator::create('latin');
        static::assertInstanceOf(Transliterator::class, $tr);

        if (\PHP_VERSION_ID < 80000) {
            static::assertSame(
                'transliterator_transliterate: "start" argument should be non-negative and not bigger than "end" (if defined): U_ILLEGAL_ARGUMENT_ERROR',
                self::invalidArgument(static function () use ($tr) {
                    return TransliteratorPolyfill::transliterate($tr, 'str', 7, 6);
                })
            );
            static::assertSame(
                'transliterator_transliterate: "end" argument should be either non-negative or -1: U_ILLEGAL_ARGUMENT_ERROR',
                self::invalidArgument(static function () use ($tr) {
                    return $tr->transliterate('str', -1, -2);
                })
            );

            return;
        }

        $cases = [
            'transliterator_transliterate(): Argument #3 ($start) must be less than or equal to argument #4 ($end)' => static function () use ($tr) {
                return TransliteratorPolyfill::transliterate($tr, 'str', 7, 6);
            },
            'transliterator_transliterate(): Argument #4 ($end) must be greater than or equal to -1' => static function () use ($tr) {
                return TransliteratorPolyfill::transliterate($tr, 'str', 0, -2);
            },
            'transliterator_transliterate(): Argument #3 ($start) must be greater than or equal to 0' => static function () use ($tr) {
                return TransliteratorPolyfill::transliterate($tr, 'str', -1);
            },
            'Transliterator::transliterate(): Argument #2 ($start) must be less than or equal to argument #3 ($end)' => static function () use ($tr) {
                return $tr->transliterate('str', 7, 6);
            },
            'Transliterator::transliterate(): Argument #2 ($start) must be greater than or equal to 0' => static function () use ($tr) {
                return $tr->transliterate('str', -1);
            },
            'Transliterator::transliterate(): Argument #3 ($end) must be greater than or equal to -1' => static function () use ($tr) {
                return $tr->transliterate('str', -1, -2);
            },
        ];
        foreach ($cases as $message => $callback) {
            static::assertSame($message, self::invalidArgument($callback));
        }

        // an ID is created before the offsets are checked
        static::assertSame(
            'transliterator_transliterate(): Argument #3 ($start) must be greater than or equal to 0',
            self::invalidArgument(static function () {
                return TransliteratorPolyfill::transliterate('latin', 'str', -1);
            })
        );
    }

    public function testTransliterateErrorBadUtf8(): void
    {
        $tr = Transliterator::create('latin');
        static::assertInstanceOf(Transliterator::class, $tr);

        $captured = self::capture(static function () use ($tr) {
            return TransliteratorPolyfill::transliterate($tr, "\x80\x03");
        });
        static::assertFalse($captured['result']);
        static::assertNull($captured['warning']);
        static::assertSame(10, TransliteratorPolyfill::getErrorCode());
        static::assertSame(
            'String conversion of string to UTF-16 failed: U_INVALID_CHAR_FOUND',
            TransliteratorPolyfill::getErrorMessage()
        );
    }

    // transliterator_transliterate_variant1.phpt

    public function testTransliterateVariant1RuleId(): void
    {
        static::assertSame('\u0020o', TransliteratorPolyfill::transliterate('[\p{White_Space}] hex', ' o'));
    }

    public function testTransliterateVariant1BadUtf8Id(): void
    {
        $captured = self::capture(static function () {
            return TransliteratorPolyfill::transliterate("\x8F", ' o');
        });

        static::assertFalse($captured['result']);
        static::assertSame(
            "transliterator_transliterate(): Could not create transliterator with ID \"\x8F\" (String conversion of id to UTF-16 failed: U_INVALID_CHAR_FOUND)",
            $captured['warning']
        );
        static::assertSame(10, TransliteratorPolyfill::getErrorCode());
    }

    public function testTransliterateVariant1StringableObject(): void
    {
        $id = new class() {
            public function __toString(): string
            {
                return 'inexistent id';
            }
        };

        $captured = self::capture(static function () use ($id) {
            return TransliteratorPolyfill::transliterate($id, ' o');
        });

        static::assertFalse($captured['result']);
        static::assertSame(
            'transliterator_transliterate(): Could not create transliterator with ID "inexistent id" '
            . '(transliterator_create: unable to open ICU transliterator with id "inexistent id": U_INVALID_ID)',
            $captured['warning']
        );
        static::assertSame(65569, TransliteratorPolyfill::getErrorCode());
    }

    // transliterator_transliterate_leak.phpt

    public function testTransliterateLoneSurrogateResultIsAnError(): void
    {
        static::assertFalse(TransliteratorPolyfill::transliterate('Hex-Any', '\uD800'));
        static::assertSame('Error converting value to UTF-8: U_INVALID_CHAR_FOUND', TransliteratorPolyfill::getErrorMessage());

        static::assertSame('😀x', TransliteratorPolyfill::transliterate('Hex-Any', '\uD83D\uDE00x'));
        static::assertSame(0, TransliteratorPolyfill::getErrorCode());
    }

    // transliterator_to_rules_basic.phpt

    public function testToRulesBasicTransliteration(): void
    {
        static::assertSame('ab ae', TransliteratorPolyfill::transliterate('Any-Lower; Latin-ASCII', 'ab ÄÉ'));
    }
}
