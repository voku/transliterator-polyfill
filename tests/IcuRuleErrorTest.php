<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

use Voku\Transliterator\Transliterator;
use Voku\Transliterator\TransliteratorPolyfill;

/**
 * Malformed rules: for each rule text of tests/fixtures/icu-rule-errors/rule-errors.json, createFromRules() gives
 * what ext-intl (ICU 74.2) gave, the same error message (error code, parse error offset and context) or a
 * transliterator. ICU goes on parsing after some errors and reports the last one, so this checks how the parser
 * goes on as well.
 *
 * @internal
 */
final class IcuRuleErrorTest extends \PHPUnit\Framework\TestCase
{
    /** The rule texts in the fixture; ext-intl rejects REJECTED of them. */
    public const CASES = 3000;

    public const REJECTED = 2846;

    private const FIXTURE = __DIR__ . '/fixtures/icu-rule-errors/rule-errors.json';

    private const PREFIX = 'transliterator_create_from_rules: unable to create ICU transliterator from rules ';

    /**
     * @return list<array{0: string, 1: string|null}> the rules and ext-intl's error message, null for none
     */
    public static function cases(): array
    {
        $cases = [];
        foreach (\json_decode((string) \file_get_contents(self::FIXTURE), true)['cases'] as $case) {
            $message = $case[1];
            if ($message !== null && \strpos($message, '…') === 0) {
                $message = self::PREFIX . \substr($message, \strlen('…'));
            }
            $cases[] = [$case[0], $message];
        }

        return $cases;
    }

    public function testRuleErrorsAreIcus(): void
    {
        $cases = self::cases();
        static::assertCount(self::CASES, $cases);
        $rejected = 0;
        foreach ($cases as $case) {
            $rejected += $case[1] === null ? 0 : 1;
        }
        static::assertSame(self::REJECTED, $rejected);

        $wrong = [];
        foreach ($cases as [$rules, $expected]) {
            $t = Transliterator::createFromRules($rules);
            $actual = $t === null ? TransliteratorPolyfill::getErrorMessage() : null;
            if ($actual !== $expected) {
                $wrong[] = \json_encode($rules, \JSON_UNESCAPED_UNICODE) . "\n  ext-intl: " . \var_export($expected, true)
                    . "\n  polyfill: " . \var_export($actual, true);
            }
        }

        static::assertSame([], $wrong);
    }
}
