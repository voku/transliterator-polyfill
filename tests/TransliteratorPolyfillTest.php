<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

use Voku\Transliterator\Transliterator;
use Voku\Transliterator\TransliteratorPolyfill;

/**
 * Tests for the transliterator_transliterate() polyfill; every expected value is ext-intl's (PHP 8.3, ICU 74).
 *
 * php-src's own PHPT tests are ported in TransliteratorPolyfillUpstreamCompatibilityTest; ICU's own test vectors
 * and CLDR's test data run in IcuTestSuiteTest and IcuConformanceTest.
 *
 * @internal
 */
final class TransliteratorPolyfillTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @param mixed $transliterator
     *
     * Call TransliteratorPolyfill::transliterate() and capture any E_USER_WARNING.
     *
     * @return array{result: string|false, warning: string|null}
     */
    private static function transliterateCapturingWarning($transliterator, string $string, int $start = 0, int $end = -1): array
    {
        $warning = null;
        \set_error_handler(static function (int $errno, string $errstr) use (&$warning): bool {
            if ($errno !== \E_USER_WARNING) {
                return false;
            }

            $warning = $errstr;

            return true;
        }, \E_USER_WARNING);

        try {
            $result = TransliteratorPolyfill::transliterate($transliterator, $string, $start, $end);
        } finally {
            \restore_error_handler();
        }

        return ['result' => $result, 'warning' => $warning];
    }

    private static function assertInvalidOffsets(int $start, int $end): void
    {
        if (\PHP_VERSION_ID >= 80000) {
            try {
                TransliteratorPolyfill::transliterate('Latin-ASCII', 'café', $start, $end);
                static::fail('Expected ValueError for invalid start/end offsets.');
            } catch (\ValueError $exception) {
                static::assertStringContainsString('transliterator_transliterate()', $exception->getMessage());
            }

            return;
        }

        // PHP 7: false and U_ILLEGAL_ARGUMENT_ERROR, without a warning
        $captured = self::transliterateCapturingWarning('Latin-ASCII', 'café', $start, $end);

        static::assertFalse($captured['result']);
        static::assertNull($captured['warning']);
        static::assertSame(1, TransliteratorPolyfill::getErrorCode());
    }

    // ─── Happy-path transliteration tests ───────────────────────────────

    public function testLatinAsciiBasic(): void
    {
        $result = TransliteratorPolyfill::transliterate('Latin-ASCII', 'déjà vu');
        static::assertSame('deja vu', $result);
    }

    public function testLatinAsciiCafe(): void
    {
        $result = TransliteratorPolyfill::transliterate('Latin-ASCII', 'café');
        static::assertSame('cafe', $result);
    }

    public function testLatinAsciiNaive(): void
    {
        $result = TransliteratorPolyfill::transliterate('Latin-ASCII', 'naïve');
        static::assertSame('naive', $result);
    }

    public function testLatinAsciiResume(): void
    {
        $result = TransliteratorPolyfill::transliterate('Latin-ASCII', 'résumé');
        static::assertSame('resume', $result);
    }

    public function testAnyLatinLatinAsciiPipeline(): void
    {
        $result = TransliteratorPolyfill::transliterate('Any-Latin; Latin-ASCII', 'déjà vu');
        static::assertSame('deja vu', $result);
    }

    public function testAnyAsciiDirect(): void
    {
        $result = TransliteratorPolyfill::transliterate('Any-ASCII', 'déjà vu');
        static::assertSame('deja vu', $result);
    }

    public function testFullPipeline(): void
    {
        $result = TransliteratorPolyfill::transliterate(
            'NFKC; [:Nonspacing Mark:] Remove; NFKC; Any-Latin; Latin-ASCII',
            'déjà vu'
        );
        static::assertSame('deja vu', $result);
    }

    public function testTrailingSemicolonInId(): void
    {
        // Trailing semicolons should be handled gracefully (empty steps filtered out)
        $result = TransliteratorPolyfill::transliterate('Latin-ASCII;', 'café');
        static::assertSame('cafe', $result);
    }

    public function testCanonicalizesCompactNonspacingMarkSyntax(): void
    {
        $result = TransliteratorPolyfill::transliterate(
            'NFKC;[:NonspacingMark:]Remove;NFKC;Any-Latin;Latin-ASCII;',
            'déjà vu'
        );
        static::assertSame('deja vu', $result);
    }

    public function testMatchesStepsCaseInsensitively(): void
    {
        $result = TransliteratorPolyfill::transliterate('latin-ascii', 'café');
        static::assertSame('cafe', $result);
    }

    public function testAnyUpperThenAsciiPipeline(): void
    {
        $result = TransliteratorPolyfill::transliterate(
            'NFKC; [:Nonspacing Mark:] Remove; NFKC; Any-Upper; Any-Latin; Latin-ASCII',
            'ŤÉŚŢ - öäü - 123 - abc - …'
        );
        static::assertSame('TEST - OAU - 123 - ABC - ...', $result);
    }

    public function testGermanAsciiRule(): void
    {
        $result = TransliteratorPolyfill::transliterate(
            'NFC; [:Nonspacing Mark:] Remove; NFC; Any-Lower; de-ascii',
            'ŤÉŚŢ - öäü - 123 - abc - …'
        );
        static::assertSame('test - oeaeue - 123 - abc - ...', $result);
    }

    public function testGermanAsciiRulePreservesUppercaseExpansions(): void
    {
        $result = TransliteratorPolyfill::transliterate('de-ASCII', 'Ä Ö Ü ä ö ü ß');
        static::assertSame('AE OE UE ae oe ue ss', $result);
    }

    public function testGermanAsciiRuleUsesTitlecaseExpansionsInsideWords(): void
    {
        $result = TransliteratorPolyfill::transliterate('de-ASCII', 'Äpfel Öl Übergröße');
        static::assertSame('Aepfel Oel Uebergroesse', $result);
    }

    public function testGermanAsciiRuleKeepsAllCapsExpansionsForUppercaseWords(): void
    {
        $result = TransliteratorPolyfill::transliterate('de-ASCII', 'ÄPFEL ÖL ÜBER');
        static::assertSame('AEPFEL OEL UEBER', $result);
    }

    public function testGermanAustrianAsciiRuleMatchesNativeAlias(): void
    {
        $result = TransliteratorPolyfill::transliterate('de_AT-ascii', 'Ä Ö Ü ä ö ü ß');
        static::assertSame('A O U a o u ss', $result);
    }

    public function testGermanSwissAsciiRuleMatchesNativeAlias(): void
    {
        $result = TransliteratorPolyfill::transliterate('de_CH-ascii', 'Ä Ö Ü ä ö ü ß');
        static::assertSame('A O U a o u ss', $result);
    }

    public function testTurkmenLatinBgnRule(): void
    {
        $result = TransliteratorPolyfill::transliterate(
            'Turkmen-Latin/BGN; Latin-ASCII',
            'ŤÉŚŢ - öäü - 123 - abc - …'
        );
        static::assertSame('TEST - oau - 123 - abc - ...', $result);
    }

    public function testRussianLatinBgnAlias(): void
    {
        $result = TransliteratorPolyfill::transliterate('Russian-Latin/BGN', 'Привет мир');
        static::assertSame('Privet mir', $result);
    }

    public function testUkrainianLatinBgnAlias(): void
    {
        $result = TransliteratorPolyfill::transliterate('Ukrainian-Latin/BGN', 'Привіт світ');
        static::assertSame('Pryvit svit', $result);
    }

    public function testArabicLatinAlias(): void
    {
        // ج is "j" (portable-ascii 2.x gave "g"); Arabic-Latin itself keeps ICU's diacritics
        static::assertSame('ạ̉bjd', TransliteratorPolyfill::transliterate('Arabic-Latin', 'أبجد'));
        static::assertSame('abjd', TransliteratorPolyfill::transliterate('Arabic-Latin; Latin-ASCII', 'أبجد'));
    }

    // ─── Mixed-language / accented character tests ──────────────────────

    public function testFrenchAccents(): void
    {
        $result = TransliteratorPolyfill::transliterate(
            'Any-Latin; Latin-ASCII',
            'Un été brûlant sur la côte'
        );
        static::assertSame('Un ete brulant sur la cote', $result);
    }

    public function testSpanishCharacters(): void
    {
        $result = TransliteratorPolyfill::transliterate('Any-Latin; Latin-ASCII', 'El niño');
        static::assertSame('El nino', $result);
    }

    public function testGreekText(): void
    {
        $result = TransliteratorPolyfill::transliterate(
            'Any-Latin; Latin-ASCII',
            'Αυτή είναι μια δοκιμή'
        );
        static::assertSame('Aute einai mia dokime', $result);
    }

    /**
     * ICU 74: Latin-InterIndic's "$consonants" is "[[$ka-$ha]...]", a range between two variables, so a vowel after
     * "x" (ka, virama, sa) is a vowel sign.
     */
    public function testLatinToIndicVowelAfterX(): void
    {
        $cases = [
            'Xe'        => 'क्सॆ',
            'xi'        => 'क्सि',
            'xo'        => 'क्सॊ',
            ' BbPjaODR' => ' ब्ब्प्जॊद्र्',
            'kKRkṭCXā'  => 'क्क्र्क्ट्च्क्सा',
            'cHXEṇseB'  => 'छ्क्सॆण्सॆब्',
        ];
        foreach ($cases as $input => $expected) {
            static::assertSame($expected, TransliteratorPolyfill::transliterate('Latin-Devanagari', $input), $input);
        }
    }

    /**
     * ICU 74: in a set, a variable that holds text is read as if the text stood there; a variable that holds a set
     * is a set.
     */
    public function testVariablesInSets(): void
    {
        $text = 'abcdefklmnopqxyz-[ ]';
        $cases = [
            "\$a=a;\$z=z;[\$a-\$z] > '_';"               => '________________-[ ]',
            "\$a=a;\$z=z;[\$a - \$z] > '_';"             => '________________-[ ]',
            "\$a=a;\$z=z;[^\$a-\$z] > '_';"              => 'abcdefklmnopqxyz____',
            "\$ab=ab;[\$ab-z] > '_';"                     => '________________-[ ]',
            "\$d='-';[a\$d z] > '_';"                     => '________________-[ ]',
            "\$e=;[a\$e b] > '_';"                        => '__cdefklmnopqxyz-[ ]',
            "\$m=m;\$n=n;\$s=[xy];[\$m-\$n\$s] > '_';"     => 'abcdefkl__opq__z-[ ]',
            "\$s=[abc];[\$s-[b]] > '_';"                  => '_b_defklmnopqxyz-[ ]',
            "\$a=a;\$z=z;\$q=[q];[[\$a-\$z]-\$q] > '_';"   => '____________q___-[ ]',
        ];
        foreach ($cases as $rules => $expected) {
            $transliterator = Transliterator::createFromRules($rules);
            static::assertNotNull($transliterator, $rules);
            static::assertSame($expected, $transliterator->transliterate($text), $rules);
        }

        // a set minus a variable that holds text, and a range from "z" to "a", are errors in ICU too
        static::assertNull(Transliterator::createFromRules("\$a=a;\$s=[c-f];[\$s-\$a] > '_';"));
        static::assertNull(Transliterator::createFromRules("\$a=a;\$z=z;[\$z-\$a] > x;"));
        static::assertNull(Transliterator::createFromRules("\$x='[';[\$x] > '_';"));
    }

    public function testCyrillicText(): void
    {
        $result = TransliteratorPolyfill::transliterate(
            'Any-Latin; Latin-ASCII',
            'биологическом'
        );
        // ICU's Cyrillic-Latin is ISO 9 (ч → č), so Latin-ASCII gives "c", not "ch"
        static::assertSame('biologiceskom', $result);
    }

    public function testArabicText(): void
    {
        $result = TransliteratorPolyfill::transliterate('Any-Latin; Latin-ASCII', 'أبز');
        static::assertSame('abz', $result);
    }

    public function testKoreanText(): void
    {
        $result = TransliteratorPolyfill::transliterate(
            'Any-Latin; Latin-ASCII',
            '정, 병호'
        );
        static::assertSame('jeong, byeongho', $result);
    }

    public function testJapaneseText(): void
    {
        $result = TransliteratorPolyfill::transliterate(
            'Any-Latin; Latin-ASCII',
            'ますだ, よしひこ'
        );
        static::assertSame('masuda, yoshihiko', $result);
    }

    public function testGreekSingleWord(): void
    {
        $result = TransliteratorPolyfill::transliterate('Any-Latin; Latin-ASCII', 'κόσμε');
        static::assertSame('kosme', $result);
    }

    // ─── Slicing behavior tests (start/end) ─────────────────────────────

    public function testStartParameterTransliteratesFromOffset(): void
    {
        // 'déjà vu résumé' codepoints: d(0) é(1) j(2) à(3) (4) v(5) u(6) (7) r(8) é(9) s(10) u(11) m(12) é(13)
        // Start at codepoint 8: transliterate 'résumé' → 'resume', keep 'déjà vu ' as-is
        $result = TransliteratorPolyfill::transliterate('Latin-ASCII', 'déjà vu résumé', 8);
        static::assertSame('déjà vu resume', $result);
    }

    public function testEndParameterTransliteratesUpToOffset(): void
    {
        // End at codepoint 4: transliterate 'déjà' → 'deja', keep ' vu résumé' as-is
        $result = TransliteratorPolyfill::transliterate('Latin-ASCII', 'déjà vu résumé', 0, 4);
        static::assertSame('deja vu résumé', $result);
    }

    public function testEndMinusOneMeansWholeString(): void
    {
        // End = -1 means "to end of string"
        $result = TransliteratorPolyfill::transliterate('Latin-ASCII', 'café', 0, -1);
        static::assertSame('cafe', $result);
    }

    public function testStartEqualsEndNoTransliteration(): void
    {
        $result = TransliteratorPolyfill::transliterate('Latin-ASCII', 'café', 2, 2);
        static::assertSame('café', $result);
    }

    public function testNegativeStartOffsetIsRejected(): void
    {
        self::assertInvalidOffsets(-1, -1);
    }

    public function testEndLessThanMinusOneIsRejected(): void
    {
        self::assertInvalidOffsets(0, -2);
    }

    // ─── IDs ICU does not know ──────────────────────────────────────────

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnknownIds(): iterable
    {
        yield 'unknown ID' => ['Latin-Klingon'];
        yield 'rules are not an ID' => ['a > b; b > c;'];
        yield 'empty ID' => [''];
        yield 'only semicolons' => [';;;'];
        yield 'one unknown step' => ['Latin-ASCII; Latin-Klingon'];
    }

    /**
     * @dataProvider provideUnknownIds
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideUnknownIds')]
    public function testUnknownIdWarnsAndReturnsFalse(string $id): void
    {
        $captured = self::transliterateCapturingWarning($id, 'test');

        $error = 'transliterator_create: unable to open ICU transliterator with id "' . $id . '": U_INVALID_ID';
        static::assertFalse($captured['result']);
        static::assertSame(
            'transliterator_transliterate(): Could not create transliterator with ID "' . $id . '" (' . $error . ')',
            $captured['warning']
        );
        static::assertSame(65569, TransliteratorPolyfill::getErrorCode());
        static::assertSame($error, TransliteratorPolyfill::getErrorMessage());

        // a failed ID is cached, and still warns
        $again = self::transliterateCapturingWarning($id, 'test');
        static::assertFalse($again['result']);
        static::assertSame($captured['warning'], $again['warning']);
    }

    public function testASuccessfulCallClearsTheLastError(): void
    {
        @TransliteratorPolyfill::transliterate('Latin-Klingon', 'test');
        static::assertSame(65569, TransliteratorPolyfill::getErrorCode());

        static::assertSame('test', TransliteratorPolyfill::transliterate('Latin-ASCII', 'test'));
        static::assertSame(0, TransliteratorPolyfill::getErrorCode());
        static::assertSame('U_ZERO_ERROR', TransliteratorPolyfill::getErrorMessage());
    }

    public function testRulesThatNeedACodePointTheTextLacks(): void
    {
        // a rule that needs a code point the text never held is left out; the word with the rough breathing (U+0314
        // after NFD) comes after words without it, so the text gains it while the rules run
        $t = Transliterator::create('Greek-Latin');
        static::assertSame('Ē pólē, ho lógos', $t->transliterate('Η πόλη, ὁ λόγος'));
        static::assertSame('kalḗ āi', $t->transliterate('καλή ᾳ'));
        static::assertSame('Ellēniká', $t->transliterate('Ελληνικά'));
        static::assertSame('Athē̂nai hē pólis', $t->transliterate('Ἀθῆναι ἡ πόλις'));

        // "b" is in no text, but a rule inserts it
        static::assertSame('bX X', Transliterator::createFromRules('ab > X; b > Y; a > b;')->transliterate('aab ab'));
        static::assertSame('Z Z', Transliterator::createFromRules('ab > X; a > Z;')->transliterate('a a'));
        static::assertSame('Z X', Transliterator::createFromRules('ab > X; a > Z;')->transliterate('a ab'));
        static::assertSame('xZ xXb', Transliterator::createFromRules('x { a } b > X; a > Z;')->transliterate('xa xab'));
    }

    public function testCursorBeforeASegmentCopyIsWhereIcuPutsIt(): void
    {
        // ICU's StringReplacer::replace() records a cursor inside an output with "$n" before it writes the literal
        // text since the last "$n": in "xc | $1" the cursor goes before "xc", so an endless rule stops after 6
        // matches (each one costs 3 of ICU's 16 steps per code point), not after 17 (#29)
        static::assertSame(\str_repeat('xc', 6) . 'a', Transliterator::createFromRules('(a) > xc | $1;')->transliterate('a'));
        static::assertSame(\str_repeat('xc', 11) . 'ab', Transliterator::createFromRules('{ (a) } b > xc | $1;')->transliterate('ab'));
        static::assertSame('axy', Transliterator::createFromRules('(a) > $1 x | y;')->transliterate('a'));
        static::assertSame('xA', Transliterator::createFromRules('(a) > x | &Any-Upper($1);')->transliterate('a'));

        // without "$n" the cursor is after the literal text: 17 matches
        static::assertSame(\str_repeat('xc', 17) . 'a', Transliterator::createFromRules('a > xc | a;')->transliterate('a'));
    }

    public function testKatakanaHiragana(): void
    {
        static::assertSame('てすと', TransliteratorPolyfill::transliterate('Katakana-Hiragana', 'テスト'));
        static::assertSame('test', TransliteratorPolyfill::transliterate('Latin-ASCII; Katakana-Hiragana', 'test'));
        static::assertSame('resume', TransliteratorPolyfill::transliterate('Latin-ASCII; Katakana-Hiragana', 'résumé'));
    }

    public function testUndefinedSegmentInAFunctionCallIsAnError(): void
    {
        // ext-intl (ICU 74) crashes on this one, so the expectation comes from rbt_pars.cpp: parseRule() sets
        // U_UNDEFINED_SEGMENT_REFERENCE ($1 without a segment) and nothing overwrites it, because the output holds
        // the function's stand-in, a valid replacer; parsing stops after this first rule. Without the function call
        // (x > $1; (ab) > $1;) the output holds the bare segment stand-in, and ext-intl reports U_MALFORMED_RULE
        static::assertNull(Transliterator::createFromRules('x > &Any-Upper($1); (ab) > &Any-Upper($1);'));
        static::assertStringEndsWith(
            '(parse error at offset 0, before or at "x > &Any-Upper("): U_UNDEFINED_SEGMENT_REFERENCE',
            TransliteratorPolyfill::getErrorMessage()
        );

        static::assertNull(Transliterator::createFromRules('x > $1; (ab) > $1;'));
        static::assertSame(
            'transliterator_create_from_rules: unable to create ICU transliterator from rules '
            . '(parse error at offset 0, before or at "x > $1; (ab) > "): U_MALFORMED_RULE',
            TransliteratorPolyfill::getErrorMessage()
        );
    }

    public function testOffsetsCountUtf16CodeUnits(): void
    {
        // as in ext-intl: U+1F600 is two UTF-16 code units
        static::assertSame('😀cafe', TransliteratorPolyfill::transliterate('Latin-ASCII', '😀café', 2));
        static::assertSame('😀\u00E9', TransliteratorPolyfill::transliterate('Any-Hex', '😀é', 2, 3));
        static::assertSame('\uD83D\uDE00é', TransliteratorPolyfill::transliterate('Any-Hex', '😀é', 0, 2));

        // an offset inside a surrogate pair splits it, and a lone surrogate does not convert back to UTF-8
        static::assertFalse(TransliteratorPolyfill::transliterate('Any-Hex', '😀é', 1, 3));
        static::assertSame('Error converting value to UTF-8: U_INVALID_CHAR_FOUND', TransliteratorPolyfill::getErrorMessage());
        static::assertSame('😀cafe', TransliteratorPolyfill::transliterate('Latin-ASCII', '😀café', 1));
    }

    // ─── Invalid-input / edge-case tests ────────────────────────────────

    public function testEmptyStringReturnsEmpty(): void
    {
        $result = TransliteratorPolyfill::transliterate('Latin-ASCII', '');
        static::assertSame('', $result);
    }

    public function testAsciiOnlyInputPassesThrough(): void
    {
        $result = TransliteratorPolyfill::transliterate('Latin-ASCII', 'Hello World 123');
        static::assertSame('Hello World 123', $result);
    }

    public function testScalarTransliteratorIsCastToAnId(): void
    {
        // transliterator_transliterate(Transliterator|string ...) casts an int to a string ID
        $captured = self::transliterateCapturingWarning(42, 'test');

        static::assertFalse($captured['result']);
        static::assertSame(
            'transliterator_transliterate(): Could not create transliterator with ID "42" '
            . '(transliterator_create: unable to open ICU transliterator with id "42": U_INVALID_ID)',
            $captured['warning']
        );
    }

    public function testArrayTransliteratorIsATypeError(): void
    {
        if (\PHP_VERSION_ID < 80000) {
            $captured = self::transliterateCapturingWarning([], 'test');
            static::assertFalse($captured['result']);
            static::assertNotNull($captured['warning']);

            return;
        }

        $this->expectException(\TypeError::class);
        $this->expectExceptionMessage(
            'transliterator_transliterate(): Argument #1 ($transliterator) must be of type Transliterator|string, array given'
        );
        TransliteratorPolyfill::transliterate([], 'test');
    }

    public function testNullBytesInString(): void
    {
        $result = TransliteratorPolyfill::transliterate('Latin-ASCII', "a\x00b\x00c");
        static::assertSame("a\x00b\x00c", $result);
    }

    public function testEmojiPreserved(): void
    {
        // Emoji can't be transliterated to ASCII; polyfill preserves them (unknown = null)
        $result = TransliteratorPolyfill::transliterate('Any-Latin; Latin-ASCII', '😀');
        static::assertSame('😀', $result);
    }

    public function testMixedTextWithEmoji(): void
    {
        $result = TransliteratorPolyfill::transliterate('Any-Latin; Latin-ASCII', 'café 😀');
        static::assertSame('cafe 😀', $result);
    }

    // ─── Deterministic output tests ─────────────────────────────────────

    public function testDeterministicOutput(): void
    {
        $input = 'Ünited Stätes café résumé';
        $id = 'Any-Latin; Latin-ASCII';

        $first = TransliteratorPolyfill::transliterate($id, $input);
        $second = TransliteratorPolyfill::transliterate($id, $input);
        $third = TransliteratorPolyfill::transliterate($id, $input);

        static::assertSame($first, $second);
        static::assertSame($second, $third);
    }

    public function testDeterministicWithFullPipeline(): void
    {
        $input = 'Αυτή είναι δοκιμή 中文 биологическом';
        $id = 'NFKC; [:Nonspacing Mark:] Remove; NFKC; Any-Latin; Latin-ASCII';

        $first = TransliteratorPolyfill::transliterate($id, $input);
        $second = TransliteratorPolyfill::transliterate($id, $input);

        static::assertSame($first, $second);
        static::assertNotFalse($first);
    }

    // ─── Normalization step tests ───────────────────────────────────────

    public function testNfkcStepAlone(): void
    {
        // NFKC normalizes compatibility characters
        // ﬁ (U+FB01, LATIN SMALL LIGATURE FI) → fi
        $result = TransliteratorPolyfill::transliterate('NFKC', "\xEF\xAC\x81"); // ﬁ
        if (\class_exists('Normalizer', false)) {
            static::assertSame('fi', $result);
        } else {
            // Without Normalizer, NFKC is a no-op, original char preserved
            static::assertSame("\xEF\xAC\x81", $result);
        }
    }

    public function testMarkRemovalStep(): void
    {
        // e + combining acute accent → e (after mark removal)
        // \xCC\x81 is U+0301 COMBINING ACUTE ACCENT
        $result = TransliteratorPolyfill::transliterate('[:Nonspacing Mark:] Remove', "e\xCC\x81");
        static::assertSame('e', $result);
    }

    public function testNfkdPlusMarkRemoval(): void
    {
        // é (precomposed) → NFD decomposes to e + combining accent → mark removal strips accent
        $result = TransliteratorPolyfill::transliterate('NFD; [:Nonspacing Mark:] Remove', 'é');
        if (\class_exists('Normalizer', false)) {
            static::assertSame('e', $result);
        } else {
            // Without Normalizer, NFD is a no-op, mark removal doesn't help with precomposed chars
            static::assertSame('é', $result);
        }
    }

    // ─── Class availability test ────────────────────────────────────────

    public function testPolyfillClassExposesTransliterateMethod(): void
    {
        static::assertTrue(\method_exists(TransliteratorPolyfill::class, 'transliterate'));
    }

    // ─── Data provider for batch transliteration checks ─────────────────

    public static function transliterationBatchCases(): array
    {
        return [
            'simple accents'  => ['Any-Latin; Latin-ASCII', 'àáâãäåèéêëìíîïòóôõöùúûüýñ', 'aaaaaaeeeeiiiiooooouuuuyn'],
            'german umlauts'  => ['Latin-ASCII', 'Ä Ö Ü ä ö ü ß', 'A O U a o u ss'],
            'polish chars'    => ['Latin-ASCII', 'ąćęłńóśźż', 'acelnoszz'],
            'czech chars'     => ['Latin-ASCII', 'čďěňřšťůž', 'cdenrstuz'],
            'romanian chars'  => ['Latin-ASCII', 'ăâîșț', 'aaist'],
            'ascii passthru'  => ['Latin-ASCII', 'Hello 123!', 'Hello 123!'],
            'empty string'    => ['Latin-ASCII', '', ''],
            'whitespace only' => ['Latin-ASCII', '   ', '   '],
        ];
    }

    public function testTransliterationBatch(): void
    {
        foreach (self::transliterationBatchCases() as $label => $case) {
            [$id, $input, $expected] = $case;

            $result = TransliteratorPolyfill::transliterate($id, $input);
            static::assertSame($expected, $result, $label);
        }
    }

    /**
     * ICU 74's results: after "\uD83D\uDE00" joins into one code point, ICU's unescaper steps one UTF-16 unit too far
     * (over a following supplementary code point and one more), so an escape right after the pair stays as it is.
     */
    public function testHexAnyAfterAJoinedSurrogatePair(): void
    {
        $cases = [
            '\uD83D\uDE00\u00E9'               => '😀\u00E9',
            '\uD83D\uDE00😀\u00E9'              => '😀😀\u00E9',
            '\uD83D\uDE00😀😀\u0041'             => '😀😀😀\u0041',
            '\uD83D\uDE00ab\u00E9'             => '😀abé',
            '\uD83D\uDE00é\u0041'              => '😀éA',
            '\uD83D\uDE00\\\\u0041'            => '😀\A',
            '\uD83D\uDE00x'                    => '😀x',
            '&#xD83D;&#xDE00;&#x41;'           => '😀&#x41;',
            '\x{D83D}\x{DE00}\x{41}'           => '😀\x{41}',
            'U+D83DU+DE00U+0041'               => '😀U+0041',
            // the skipped backslash leaves "uD83D" and a lone low surrogate
            '\uD83D\uDE00\uD83D\uDE00'         => false,
            '\uD83D\uDE00\uD83D\uDE00\u0041'   => false,
        ];
        foreach ($cases as $input => $expected) {
            static::assertSame($expected, TransliteratorPolyfill::transliterate('Hex-Any', $input), $input);
        }
    }

    /**
     * ICU 74: an escape above U+10FFFF becomes nothing (no U+FFFD), and the character after it is not unescaped.
     */
    public function testHexAnyAboveTheLastCodePoint(): void
    {
        $cases = [
            'U+110000x'              => 'x',
            '\U00110000x'            => 'x',
            '&#x110000;x'            => 'x',
            '&#1114112;x'            => 'x',
            '\x{110000}x'            => 'x',
            // "aa" are hex digits too: 0xD83DAA
            'U+D83Daa\u0041'         => '\u0041',
            'U+110000\u0041\u0041'   => '\u0041A',
            'U+10FFFFx'              => "\u{10FFFF}x",
        ];
        foreach ($cases as $input => $expected) {
            static::assertSame($expected, TransliteratorPolyfill::transliterate('Hex-Any', $input), $input);
        }
    }
}
