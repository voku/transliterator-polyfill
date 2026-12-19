<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

use Voku\Transliterator\Transliterator;
use Voku\Transliterator\TransliteratorPolyfill;

/**
 * What ext-intl (PHP 8.3, ICU 74) returns, recorded in tests/fixtures/ext-intl/*.json by
 * tests/tools/generate-ext-intl-fixtures.php; ExtIntlFixturesTest checks the polyfill against it, with or without
 * ext-intl.
 *
 * Each fixture is built twice from the same cases: once with \Transliterator (record()) and once with the polyfill
 * (replay()), so the two can be compared entry by entry.
 *
 * @internal
 */
final class ExtIntlFixtures
{
    public const DIR = __DIR__ . '/fixtures/ext-intl';

    public const NAMES = ['ids', 'rules', 'locales', 'names', 'normalization', 'case'];

    /** Text in many scripts, for every ID */
    private const SAMPLES = [
        'Hello World',
        'Ελληνικά ΘΑΛΑΣΣΑ',
        'Привет, мир! Щука',
        '日本語のテキスト ひらがな カタカナ',
        '한국어 텍스트',
        '中文 漢字',
        'العربية',
        'עברית',
        'हिन्दी',
        'ภาษาไทย',
        'Ærøskøbing Größe',
        "<>=←→ \u{1F600} ½ ﬁ",
        'abc\u0041&#x42;U+0043',
    ];

    /**
     * For the case fixture: Greek capital and small sigma, cased letters, case-ignorable ones (apostrophe, full
     * stop, middle dot, combining marks, modifier letter apostrophe, ZWJ, Greek ypogegrammeni), uncased ones, and
     * full or titlecase mappings (ǅ, ß, İ, ŉ, ﬀ, ᾳ)
     */
    private const CASE_POOL = [0x3A3, 0x3C3, 0x3C2, 0x41, 0x61, 0x391, 0x3B1, 0x3AC, 0x27, 0x2E, 0xB7, 0x301, 0x345,
        0x2BC, 0x200D, 0x20, 0x2D, 0x31, 0x1C5, 0x1C4, 0xDF, 0x130, 0x149, 0xFB00, 0x1FB3, 0x2160, 0x24D0, 0x10570];

    /**
     * Case pairs that Unicode 16 added: old letters with a new partner (ɤ U+0264 / U+A7CB, ƛ U+019B / U+A7DC) and new
     * ones (Cyrillic Tje, Latin S with diagonal stroke, Garay)
     */
    private const NEWER_CASE_PAIRS = [0x264, 0xA7CB, 0x19B, 0xA7DC, 0x1C89, 0x1C8A, 0xA7CC, 0xA7CD, 0xA7DA, 0xA7DB,
        0x10D50, 0x10D70, 0x10D65, 0x10D85];

    /** The Thai sample: ICU breaks its words with a dictionary, which needs ext-intl */
    private const THAI_SAMPLE = 9;

    /** IDs listIDs() does not list: filters, compounds, aliases, locales, IDs ICU does not know */
    private const EXTRA_IDS = [
        '[abc] Lower', '[abc]Lower', '[:L:]  Lower ;Upper', '\p{L} Lower', '[abc] ; Lower', ' ( [abc] ) ; Lower ;',
        'Lower; ([abc]  )', '[a-z ] Lower', 'Lower ( Upper ) ', 'ru-Latin', 'ru_RU-Latin', 'Russian-Latin', 'el-Latin',
        'Latin-el', 'el_GR-Latin', 'ja-Latin', 'de-ASCII', 'Latin-ru', 'Cyrl-Latn', 'Latin-Cyrl', 'sr-Latin',
        'Any-Latin; Latin-ASCII; Lower', 'NFD; [:Nonspacing Mark:] Remove; NFC', 'Latin; Title', 'Title', 'Hex',
        'zh-Latin', 'Hani-Latn', 'Han-Latin/Names', 'Katakana-Hiragana', 'bogus', '', ';;', 'Null', '(Lower)',
        'Upper(Lower)', 'Any-Latin/BGN', 'Russian-Latin/BGN', 'Greek-Latin/UNGEGN', '[[:Latin:]-[a]] Upper', 'es-FONIPA',
        'Latin-Greek/UNGEGN', 'Arabic-Latin/BGN', 'ko-Latin', 'Hangul-Latin', 'Any-Hex/XML; Hex-Any/XML', 'Any-Accents',
        'Accents-Any', 'Any-Publishing', 'Publishing-Any', 'Any-ru', 'Any-el', 'x-Latin', 'Latn-Grek', 'Latin-Grek',
        'Deva-Latn', 'InterIndic-Latin', 'Any-Name', 'Name-Any', 'Any-FCD', 'Any-FCC', 'Any-BreakInternal',
    ];

    /** Rules for createFromRules(): ones that work, parse errors, and rules that mask one another */
    private const RULES = [
        "α <> y;\n\\`\\` } a > “;", 'a > b; b > c;', 'a <> b;', '$v = [aeiou]; $v } x > Y;', '(a)(b) > $2$1;',
        'a > b @@ c;', '::Lower; A > z;', ':: [a-z] ; a > b;', '::Any-Hex; ::([a-z]);', 'a { b } c > X;',
        '^a > S; a $ > E;', '(ab) > &Any-Upper($1); (x)(y) > &Any-Hex($2$1);', '[:L:] { 1 > one;', 'a+ > A; b* > B;',
        'use variable range 0xE000 0xE0FF; $x = abc; $x > y;', '\u0061 > \u0062;', "'a b' > c;",
        '::Bogus;', '::Bogus; a>b;', 'a > b; &Bogus(x) > y;', '::[abc; a>b;', 'a > b; ::[a-z];',
        '$a = x; $b > y;', 'abc', 'abcdefghijklmnopqrstuvwxyz0123456789 > ;;; x', 'use variable range 0x70 0x60;',
        'a > ;;; [', 'a > b }', 'a { b { c > d;', '(a > b;', "a > 'b", 'x \\', 'a @ b > c;', 'a $ b > c;',
        '^^a > b;', '$1 > a;', '(a) > $2;', 'a | b | c > d;', '[a-z > b;', 'use foo;', 'a > b; $x = [a-z]; [$x] > y;',
        'a > b; ::Latin-ASCII; ::[:Lu:];', '𝔸𝔹 > ; 𝔸𝔹𝔸𝔹𝔸𝔹𝔸𝔹𝔸𝔹𝔸𝔹 abc', 'a > (b);', 'a > b+;', '+a > b;',
        'a > b; } c > d;', 'ffff',
        "\\`\\` } a > “;\n\\`\\` } a > b;", 'a > b; ab > c;', 'ab > c; a > b;', 'a > b; a > c;', '^a > b; a > c;',
        'a > b; ^a > c;', 'a$ > b; ^a$ > c;', '[a-z] > x; b > y;', '{a}b > x; ab > y;', 'ab > y; {a}b > x;',
        'x{a} > 1; xy{a} > 2;', "a > b; 'a' > c;", '(a) > $1; a > c;', 'a+ > x; a > y;',
        '&Any-Upper(a) > 1; b > 2; b > 3;', 'a > |@@b; a > c;', '𝔸 > b; 𝔸 > c;',
        '𝔸𝔸𝔸𝔸𝔸𝔸𝔸𝔸 > b; 𝔸𝔸𝔸𝔸𝔸𝔸𝔸𝔸 > c;', "\\' > \\'; \\' > b;", "' ' > x; ' ' > y;", '[\p{L}] > x; a > y;',
        'a <> b; a > c;', 'a > b; b < a;',
        // variable names: ID_Start/ID_Continue, read by UTF-16 code unit; "$" in sets
        "\$a\u{200D}b = a; \$a\u{200D}b > z;", "\$a\u{AD}b = a; \$a\u{AD}b > z;", "\$a\u{1}b = a; \$a\u{1}b > z;",
        "\$\u{1E4D0} = a; \$\u{1E4D0} > z;", "\$a\u{1E4D0} = a; \$a\u{1E4D0} > z;", '$ab_1 = a; $ab_1 > z;',
        '$v = [ab]; [$v$] > Z;', '[a$] > z;', '$v = a; [$_v] > z;', '::[$x-z] Any-Upper;', '::[a$] Any-Upper;',
    ];

    private const RULES_SAMPLE = '``akk ``bkk ``aooy abc xab ABC a b';

    /** A locale or a script as the target of an ID: the transliterator found through ICU's locale fallback */
    private const LOCALE_FORMATS = ['Grek-%s/BGN', 'Grek-%s', 'Cyrl-%s/BGN', 'Latn-%s'];

    private const LOCALE_LANGUAGES = [
        'sr', 'ru', 'en', 'el', 'de', 'ky', 'zh', 'ja', 'uz', 'az', 'hi', 'iu', 'xx', 'pt', 'es', 'fr', 'ar', 'fa', 'mn',
        'be',
    ];

    private const LOCALE_SUFFIXES = [
        '', '_Latn', '_Cyrl', '_Grek', '_US', '_GR', '_150', '_Latn_US', '_Latn_RS', '_Cyrl_RS', '_POSIX', '_US_POSIX',
    ];

    private const LOCALE_EXTRA = ['Latn', 'Latin', 'Grek', 'root', 'EN_us', 'en-gb', 'ell', 'eng', 'sr_Latn_ME', 'az_Arab'];

    private const LOCALE_SAMPLE = 'Ελληνικά Русский Latin';

    /** Characters normalization handles specially: starters, precomposed letters, marks of many classes, Hangul */
    private const NORMALIZATION_POOL = [
        0x41, 0x61, 0x65, 0x6F, 0x55, 0xC5, 0xE9, 0x1E09, 0x1E69, 0x1EA0, 0x212B, 0x0300, 0x0301, 0x0302, 0x0303,
        0x0308, 0x0323, 0x0327, 0x0328, 0x031B, 0x0345, 0x05B0, 0x0591, 0x0F71, 0x0F72, 0x0F73, 0x0F75, 0x0F81, 0x1100,
        0x1161, 0x11A8, 0xAC00, 0xAC01, 0x0958, 0x093C, 0x0915, 0x3099, 0x309A, 0x304B, 0x304C, 0x1D15E, 0x1D165,
        0x1D16E, 0x0344, 0x0F77, 0x1E9B, 0x03D3, 0x03B9, 0x0313, 0x0342, 0x1FBE, 0x2126, 0x0340, 0x0341, 0x0374,
        0x0387, 0x00A8, 0x1FED, 0x0CCB, 0x0CC2, 0x0CD5, 0x0DDA, 0x0DCF, 0x0DDF, 0x0B47, 0x0B3E, 0x0B57, 0x1025, 0x102E,
        0x1B05, 0x1B35, 0x11131, 0x11127, 0x110AB, 0x110BA, 0x20,
    ];

    /**
     * The cases of a fixture, for record(); replay() takes them from the recorded entries. The IDs are those of
     * ext-intl's listIDs().
     *
     * @return list<array<string, mixed>>
     */
    public static function cases(string $name): array
    {
        switch ($name) {
            case 'ids':
                $cases = [];
                foreach ([\Transliterator::listIDs(), self::EXTRA_IDS] as $listed => $ids) {
                    foreach ($ids as $id) {
                        $cases[] = ['id' => $id, 'dir' => 0, 'listed' => $listed === 0];
                        $cases[] = ['id' => $id, 'dir' => 1, 'listed' => $listed === 0];
                    }
                }

                return $cases;

            case 'rules':
                $cases = [];
                foreach (self::RULES as $rules) {
                    $cases[] = ['rules' => $rules];
                }

                return $cases;

            case 'locales':
                $specs = [];
                foreach (self::LOCALE_LANGUAGES as $language) {
                    foreach (self::LOCALE_SUFFIXES as $suffix) {
                        $specs[] = $language . $suffix;
                    }
                }
                $cases = [];
                foreach (\array_merge($specs, self::LOCALE_EXTRA) as $spec) {
                    foreach (self::LOCALE_FORMATS as $format) {
                        $cases[] = ['id' => \sprintf($format, $spec)];
                    }
                }

                return $cases;

            case 'names':
                // every 499th code point, and the ranges where names are computed or special
                $codePoints = \range(0, 0x10FFFF, 499);
                foreach ([[0, 0x40], [0x7F, 0xA0], [0xAC00, 0xAC1F], [0xD7A0, 0xD7B0], [0x4DFF, 0x4E01], [0x17000, 0x17002],
                    [0x18AFF, 0x18B01], [0x1B170, 0x1B172], [0xFDCF, 0xFDF0], [0xFFFD, 0xFFFF], [0xD7FF, 0xD801],
                    [0xDBFF, 0xDC01], [0xE000, 0xE001], [0x10FFFE, 0x10FFFF], [0x1F600, 0x1F602], [0x2FA1D, 0x2FA20]] as [$a, $b]) {
                    $codePoints = \array_merge($codePoints, \range($a, $b));
                }
                $codePoints = \array_values(\array_unique($codePoints));
                \sort($codePoints);
                $cases = [];
                foreach (\array_chunk($codePoints, 16) as $chunk) {
                    $cases[] = ['codePoints' => $chunk];
                }
                foreach (['\N{latin small letter a}', '\N{ LATIN  CAPITAL LETTER A }', '\N{<control-0009>}',
                    '\N{CJK UNIFIED IDEOGRAPH-4e00}', '\N{hangul syllable gag}', '\N{TANGUT IDEOGRAPH-17000}', '\N{BOGUS}',
                    '\N{SPACE', 'x\N{GRINNING FACE}y\N{', '\N{NULL}\N{LINE FEED}', '\\N{DIGIT ONE}'] as $text) {
                    $cases[] = ['names' => $text];
                }

                return $cases;

            case 'normalization':
                $pool = [];
                foreach (self::NORMALIZATION_POOL as $c) {
                    $pool[] = self::chr($c);
                }
                // a fixed linear congruential generator: the same strings in every PHP version
                $seed = 42;
                $cases = [];
                for ($k = 0; $k < 1500; ++$k) {
                    $seed = ($seed * 1103515245 + 12345) & 0x7FFFFFFF;
                    $length = 1 + ($seed >> 8) % 7;
                    $text = '';
                    for ($j = 0; $j < $length; ++$j) {
                        $seed = ($seed * 1103515245 + 12345) & 0x7FFFFFFF;
                        $text .= $pool[($seed >> 8) % \count($pool)];
                    }
                    $cases[] = ['text' => $text];
                }

                return $cases;

            case 'case':
                // every code point that changes when case mapped, separated by spaces (so that Any-Title maps each),
                // then text around the Greek capital sigma (final sigma) with case-ignorable code points
                $codePoints = [];
                for ($c = 0; $c <= 0x10FFFF; ++$c) {
                    if (\IntlChar::hasBinaryProperty($c, \IntlChar::PROPERTY_CHANGES_WHEN_CASEMAPPED)) {
                        $codePoints[] = $c;
                    }
                }
                $cases = [];
                foreach (\array_chunk($codePoints, 64) as $chunk) {
                    $cases[] = ['codePoints' => $chunk];
                }
                // case pairs of Unicode 16, which ICU 74 (Unicode 15.1) does not map, but mbstring of PHP 8.4+ does
                $cases[] = ['codePoints' => self::NEWER_CASE_PAIRS];
                $newer = '';
                foreach (self::NEWER_CASE_PAIRS as $c) {
                    $newer .= self::chr($c);
                }
                $cases[] = ['text' => 'Ab' . $newer . 'ΣΑΣ'];
                $pool = [];
                foreach (self::CASE_POOL as $c) {
                    $pool[] = self::chr($c);
                }
                $seed = 7;
                for ($k = 0; $k < 400; ++$k) {
                    $seed = ($seed * 1103515245 + 12345) & 0x7FFFFFFF;
                    $length = 1 + ($seed >> 8) % 8;
                    $text = '';
                    for ($j = 0; $j < $length; ++$j) {
                        $seed = ($seed * 1103515245 + 12345) & 0x7FFFFFFF;
                        $text .= $pool[($seed >> 8) % \count($pool)];
                    }
                    $cases[] = ['text' => $text];
                }

                return $cases;
        }

        throw new \InvalidArgumentException('no fixture ' . $name);
    }

    /**
     * The fixture's entries from ext-intl, as they are stored.
     *
     * @return list<array<string, mixed>>
     */
    public static function record(string $name): array
    {
        return self::build($name, self::cases($name), true);
    }

    /**
     * The polyfill's entries for the cases of recorded entries.
     *
     * @param list<array<string, mixed>> $recorded
     *
     * @return list<array<string, mixed>>
     */
    public static function replay(string $name, array $recorded): array
    {
        $cases = [];
        foreach ($recorded as $entry) {
            $cases[] = \array_intersect_key($entry, \array_flip(['id', 'dir', 'listed', 'rules', 'codePoints', 'names', 'text']));
        }

        return self::build($name, $cases, false);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function load(string $name): array
    {
        $data = \json_decode((string) \file_get_contents(self::DIR . '/' . $name . '.json'), true);
        if (!\is_array($data) || !isset($data['entries'])) {
            throw new \RuntimeException($name . '.json is not valid');
        }

        return $data['entries'];
    }

    /**
     * Whether an entry cannot match without ext-intl: ICU breaks Thai, Lao, Khmer, Burmese, Chinese and Japanese
     * words with dictionaries, which the polyfill takes from ext-intl's BreakIterator.
     *
     * @param array<string, mixed> $entry
     */
    public static function needsIntl(array $entry): bool
    {
        if (\class_exists(\IntlBreakIterator::class) || !\is_array($entry['out'] ?? null)) {
            return false;
        }

        return isset($entry['out'][self::THAI_SAMPLE]) || \stripos((string) ($entry['id'] ?? ''), 'BreakInternal') !== false;
    }

    /**
     * @param array<string, mixed> $entry
     *
     * @return array<string, mixed> the entry without what needs ext-intl
     */
    public static function withoutIntl(array $entry): array
    {
        if (self::needsIntl($entry)) {
            if (\stripos((string) ($entry['id'] ?? ''), 'BreakInternal') !== false) {
                unset($entry['out']);
            } else {
                unset($entry['out'][self::THAI_SAMPLE]);
            }
        }

        return $entry;
    }

    /**
     * @return list<string>
     */
    public static function samples(): array
    {
        return self::SAMPLES;
    }

    /**
     * @return list<array<string, mixed>>
     */
    /**
     * @param list<array<string, mixed>> $cases
     *
     * @return list<array<string, mixed>> the entries as they read back from JSON
     */
    private static function build(string $name, array $cases, bool $native): array
    {
        $entries = [];
        \set_error_handler(static function (): bool {
            return true;
        });

        try {
            foreach ($cases as $case) {
                $entries[] = $case + self::entry($name, $case, $native);
            }
        } finally {
            \restore_error_handler();
        }

        return \json_decode((string) \json_encode($entries, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES), true);
    }

    /**
     * @param array<string, mixed> $case
     *
     * @return array<string, mixed>
     */
    private static function entry(string $name, array $case, bool $native): array
    {
        switch ($name) {
            case 'ids':
                $t = self::create($native, $case['id'], $case['dir']);
                if ($t === null) {
                    return ['created' => null, 'error' => self::error($native)];
                }
                $out = [];
                foreach (self::SAMPLES as $i => $sample) {
                    $result = $t->transliterate($sample);
                    if ($result !== $sample) {
                        $out[$i] = $result;
                    }
                }
                $inverse = $t->createInverse();

                return ['created' => $t->id, 'inverse' => $inverse === null ? null : $inverse->id, 'out' => (object) $out];

            case 'rules':
                $forward = self::createFromRules($native, $case['rules'], Transliterator::FORWARD);
                if ($forward === null) {
                    return ['error' => self::error($native)];
                }
                $reverse = self::createFromRules($native, $case['rules'], Transliterator::REVERSE);

                return [
                    'forward' => $forward->transliterate(self::RULES_SAMPLE),
                    'reverse' => $reverse === null ? null : $reverse->transliterate(self::RULES_SAMPLE),
                ];

            case 'locales':
                $t = self::create($native, $case['id'], Transliterator::FORWARD);

                return ['out' => $t === null ? null : $t->transliterate(self::LOCALE_SAMPLE)];

            case 'names':
                if (isset($case['names'])) {
                    $t = self::create($native, 'Name-Any', Transliterator::FORWARD);

                    return ['out' => $t === null ? null : $t->transliterate($case['names'])];
                }
                $t = self::create($native, 'Any-Name', Transliterator::FORWARD);
                $back = self::create($native, 'Name-Any', Transliterator::FORWARD);
                $text = '';
                foreach ($case['codePoints'] as $c) {
                    // a surrogate code point is not valid UTF-8
                    $text .= $c >= 0xD800 && $c <= 0xDFFF ? '' : self::chr($c);
                }
                if ($t === null || $back === null) {
                    return ['out' => null];
                }
                $out = $t->transliterate($text);

                return ['out' => $out, 'back' => $out === false ? false : $back->transliterate($out) === $text];

            case 'normalization':
                $out = [];
                foreach (['Any-FCD', 'Any-FCC'] as $id) {
                    $t = self::create($native, $id, Transliterator::FORWARD);
                    $out[$id] = $t === null ? null : $t->transliterate($case['text']);
                }

                return $out;

            case 'case':
                $text = $case['text'] ?? '';
                foreach ($case['codePoints'] ?? [] as $i => $c) {
                    $text .= ($i > 0 ? ' ' : '') . self::chr($c);
                }
                $out = [];
                foreach (['Any-Lower', 'Any-Upper', 'Any-Title'] as $id) {
                    $t = self::create($native, $id, Transliterator::FORWARD);
                    $out[$id] = $t === null ? null : $t->transliterate($text);
                }

                return $out;
        }

        throw new \InvalidArgumentException('no fixture ' . $name);
    }

    /**
     * @return \Transliterator|Transliterator|null
     */
    private static function create(bool $native, string $id, int $direction)
    {
        return $native ? \Transliterator::create($id, $direction) : Transliterator::create($id, $direction);
    }

    /**
     * @return \Transliterator|Transliterator|null
     */
    private static function createFromRules(bool $native, string $rules, int $direction)
    {
        return $native ? \Transliterator::createFromRules($rules, $direction) : Transliterator::createFromRules($rules, $direction);
    }

    /**
     * @return array{0: int, 1: string}
     */
    private static function error(bool $native): array
    {
        return $native
            ? [\intl_get_error_code(), \intl_get_error_message()]
            : [TransliteratorPolyfill::getErrorCode(), TransliteratorPolyfill::getErrorMessage()];
    }

    private static function chr(int $c): string
    {
        if ($c < 0x80) {
            return \chr($c);
        }
        if ($c < 0x800) {
            return \chr(0xC0 | ($c >> 6)) . \chr(0x80 | ($c & 0x3F));
        }
        if ($c < 0x10000) {
            return \chr(0xE0 | ($c >> 12)) . \chr(0x80 | (($c >> 6) & 0x3F)) . \chr(0x80 | ($c & 0x3F));
        }

        return \chr(0xF0 | ($c >> 18)) . \chr(0x80 | (($c >> 12) & 0x3F)) . \chr(0x80 | (($c >> 6) & 0x3F)) . \chr(0x80 | ($c & 0x3F));
    }
}
