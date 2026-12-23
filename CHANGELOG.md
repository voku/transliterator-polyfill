# Changelog

## 0.4.3 (2026-12-23)

- Requires voku/portable-utf8 7.1.7, whose `strtolower()` and `strtoupper()` have a fast path for ASCII: our own in
  `Any-Lower`, `Any-Upper` and `Any-Title` is gone. Every result is the same. In CPU instructions (PHP 8.3), `Any-Lower`
  and `Any-Upper` take 0.2 to 0.3 % less, and `Any-Title` takes 0.7 to 1.3 % more.

## 0.4.2 (2026-12-22)

- Requires voku/portable-utf8 7.1.5 and leaves more to it ([#32](https://github.com/voku/transliterator-polyfill/issues/32));
  every result is the same:
  - `Any-Title` takes its mappings from `UTF8::titlecase()`; our own table (`resources/unicode/title.php`) is gone.
  - Code points become UTF-8 with `UTF8::string()`, in one place instead of three; only the check for lone
    surrogates, which `UTF8::string()` leaves out, is ours.
  - The cache of characters is gone. It held up to 65,536 characters for the life of the process: about 2 MB after a
    text with all characters of the first Chinese block, up to 4 MB with other scripts.
  - What it costs: most calls take 2 to 12 % more CPU instructions, a few are faster (`Any-Upper` on 4,000 Russian
    characters: 4 % fewer). The worst case is `NFC` of a short Japanese text (43 % more), which goes down to 8 % with the
    faster `UTF8::string()` after portable-utf8 7.1.5; `NFC` and `NFKC` of long texts are faster than before then.
    `NFC` of a short text with emoji takes 24 % more, and still 17 % with the faster method.

## 0.4.1 (2026-12-21)

- Less memory in long-running processes ([#33](https://github.com/voku/transliterator-polyfill/issues/33)); every
  result is the same:
  - The sets in rules keep "in the set or not" for blocks of 256 code points, one byte each, instead of one array entry
    for each character. `Any-Latin` with all 20,902 characters of the first Chinese block keeps 34 MB instead of 197 MB,
    and the first pass takes 1.8 instead of 4.9 seconds. Other scripts and repeated texts are as fast as before.
  - Three caches that grew with the input have a limit now: pairs of characters for `Any-FCC` (10,000), properties as
    spelled in a pattern (500) and locales in IDs, also in invalid ones (1,000).
  - The internal class `TransliteratorId` is gone; its check for valid UTF-8 is `UTF8::is_utf8()` of portable-utf8.
- A cursor inside a rule's output with a segment copy (`$1`) or a function call goes where ICU puts it: ICU records it
  before it writes the literal text since the last copy, so in `(a) > xc | $1;` the cursor goes before `xc`. Endless
  rules like this one now stop where ICU stops (`"a"` gives `xc` 6 times + `a`, before 17 times)
  ([#29](https://github.com/voku/transliterator-polyfill/issues/29)). A random-rule fuzz against ext-intl (6 seeds,
  about 41,000 texts) shows no difference now.

## 0.4.0 (2026-12-19)

- `bootstrap-global.php` (opt-in, not loaded by Composer): without ext-intl it defines the global `\Transliterator`
  class (an alias of `Voku\Transliterator\Transliterator`), the `transliterator_*()` functions and
  `intl_get_error_code()` / `intl_get_error_message()` with the polyfill, so code written for ext-intl runs unchanged
  ([#3](https://github.com/voku/transliterator-polyfill/issues/3)). With ext-intl it does nothing; it never replaces
  a function or class that exists. `tests/tools/check-global-bootstrap.php` checks it in a process of its own, in CI
  also without ext-intl and without mbstring.
- Rule errors are ICU's: `createFromRules()` reports the error ICU reports, with its offset and context, also for
  rule texts with several errors. Like ICU, the parser goes on after some errors and reports the last one it meets
  (`(+a) > b;` is `U_ILLEGAL_CHARACTER` now, not `U_MISPLACED_QUANTIFIER`); `&` in a set only after a set and `^`
  only right after `[` (else `U_MALFORMED_SET`), `\c` at the end of the rules is `c`.
  `tests/tools/generate-icu-rule-error-fixtures.php` records 3,000 random rule texts with ext-intl's errors
  (`IcuRuleErrorTest`, 2,846 of them malformed).
- Performance: a rule that needs a code point the text never held, and that no rule inserts, is not tried
  (`Greek-Latin`'s rules for the rough breathing and the iota subscript on monotonic Greek, for example): the text
  keeps the set of code points it held once a rule set asks for it. `Greek-Latin` takes about 40 % fewer instructions
  on monotonic Greek, `Any-Latin; Latin-ASCII` 30 % fewer on `Ελληνικά Αθήνα`; the matchers read their cached
  elements and set lookups inline (about 9 % fewer instructions in rule-based transliterators).

## 0.3.0 (2026-12-19)

- tests: ICU4C's error tests (`trnserr.cpp`): the 7 cases PHP's API can express give ext-intl's errors
  (`IcuErrorTest`).
- Performance: long texts take linear time instead of quadratic. The text is a gap buffer now, so a change in
  length costs only the change and not a copy of the whole text: `Latin-ASCII` on 93,600 characters takes 95 ms
  instead of 14.6 s, on 11,700 characters 12 ms instead of 144 ms, `Greek-Latin` 20 ms instead of 149 ms. Short
  strings (below 256 code points) keep one array; they take up to 5 % more instructions per call.
- Performance: `Any-Upper`, `Any-Lower` and `Any-Title` build the UTF-8 of a run from the cached characters and
  check for the code points they map one by one inline: about 10 % fewer instructions per call.
- UnicodeSet: every Unicode property ICU 74 has in sets, with ICU's sets: all enumerated properties (Bidi_Class,
  Line_Break, East_Asian_Width, Indic_Syllabic_Category, Vertical_Orientation, ...), Age (`[:Age=3.2:]`, as
  `u_versionFromString()` reads the version), Numeric_Value (`[:nv=0.5:]`, as `strtod()` reads the number),
  Script_Extensions, Name (`[:na=...:]`) and `\N{name}`, and combining classes by number (`[:ccc=2.3e2:]`).
  `\p{^X}` and `[:X≠Y:]`, which ICU 74 rejects, are rejected now as well; `[:X=:]`, `\p {X}` and `[: ^X:]` are read
  as ICU reads them. A test compares 1,934 property sets with ICU's (`tests/fixtures/icu-properties`); before, 758 of
  them were missing or different.
- tests: ICU4C's round-trip tests (`transrt.cpp`): 92 IDs, 434,876 strings through the ID and its inverse, compared
  with ICU's results (`tests/fixtures/icu-roundtrip`).
- README: a table of the test suites the polyfill runs against (ICU4C's own tests, CLDR's test words, ext-intl's
  recorded output), how many of their cases it passes, and what is not checked yet; `TestReportTest` keeps it in step
  with the fixtures (`php tests/tools/update-test-report.php`).
- tests: all 290 of CLDR's transform word lists (296,276 words) instead of 34, each through the ID it was written
  for, which `tests/tools/import-cldr-fixtures.php` now takes from ICU's aliases; the polyfill gives ICU 74.2's
  output for every word (392,630 comparisons). Only 6 word lists have no ICU 74 ID and are checked through
  `Any-Latin; Latin-ASCII`. The PHPUnit configurations set `memory_limit` to 512M for the about 330 transliterators
  the word lists create.

- faster rule-based transliterators and normalization, with the same output (checked for every ID of `listIDs()` on
  random text, with and without ext-intl). On 1 KB of text `Any-Latin` is 3.2× faster on Russian, 2× on Greek and
  1.2× on Chinese, `Latin-ASCII` and `NFD; [:Nonspacing Mark:] Remove; NFC` on German 1.3×, short strings 1.3×:
  - a replacement of the same length writes into the text in place; `array_splice()` rebuilt the whole array for
    each one, so the time grew with the square of the text length (Russian, per character: 6 µs before and
    2.7 µs now at 1 KB; 21 µs before at 4 KB)
  - a rule's output without `$n` and `&Function()` is built once, not on every match
  - `Any-NFD`, `Any-NFC`, ... normalize the text in one `Normalizer::normalize()` call instead of one per word (the
    pieces only where `Normalizer` refuses the text, as for a lone surrogate)
  - converting code points back to UTF-8 inside the engine keeps the UTF-8 of the code points it has seen
  - still slow: a replacement that changes the length (Chinese: `Han-Spacedhan` puts a space after each ideograph,
    `Han-Latin` gives several letters for one) still moves the rest of the text, about 5 µs per character at 200
    characters, 19 µs at 1,500
- `Hex-Any` (and its variants) as in ICU 74, checked against ext-intl on 210,000 random strings of escapes:
  - after an escaped surrogate pair (`\uD83D\uDE00`), ICU steps one UTF-16 unit too far, so an escape right after it
    stays as it is (`\uD83D\uDE00\u00E9` gives `😀\u00E9`; two such pairs in a row give an error, `false`)
  - an escape above U+10FFFF (`U+110000`, also `U+D83Daa`: `aa` are hex digits) becomes nothing instead of U+FFFD,
    and the character after it is not unescaped
- in a rule's set, a variable that holds text is read as if the text stood there, as in ICU: `[$ka-$ha]` is the
  range between the two (it was `$ka` without `$ha`), so in `Latin-Devanagari`, `Latin-Tamil`, ... (18 IDs) a vowel
  after `x` is a vowel sign (`Xe` gives `क्सॆ`, it gave `क्सऎ`); found by comparing every ID with ext-intl on random
  text, 0 of 152,600 differ now, and 0 of 35,500 random Latin words for the `Latin-*` IDs (342 before)
- UTF-8 to and from code points now comes from [`voku/portable-utf8`](https://github.com/voku/portable-utf8)
  (`UTF8::codepoints()`, `chr()`, `ord()`, `str_split()`, `strlen()`), which the package now requires; its own
  helper `Icu\Utf8` is gone. The output does not change.
- `Any-Lower`, `Any-Upper` and `Any-Title` take the lower- and uppercase mappings from `UTF8::strtolower()` /
  `UTF8::strtoupper()` of `voku/portable-utf8` (now `^7.1.1`, which gives Unicode 15.1 on every PHP version, with or
  without mbstring, and the same results under any `mb_internal_encoding()`), one call per run of characters instead of one per character. Only the titlecase mappings that
  differ from the uppercase ones stay as data: `resources/unicode/title.php` (1.8 KB) replaces `case.php`
  (53.6 KB). The output does not change (checked for every code point and 440,000 random strings against ext-intl,
  with and without mbstring); on 1 KB of text `Any-Lower` is 1.5–3.2×, `Any-Upper` 2.4–18× and `Any-Title` 1.1–1.8×
  faster. Where the case mapping of PHP knows a newer Unicode version (PHP 8.4's mbstring: Unicode 16), the code
  points it maps that Unicode 15.1 does not stay unchanged, as in ICU 74 (`ɤ`, `ƛ`, Cyrillic Tje, Garay, ...): found
  once per process, about 15 ms; with Unicode 15.1 or older it costs nothing.
- tests: the ext-intl fixtures get `case`: `Any-Lower` / `Any-Upper` / `Any-Title` of every code point that changes
  when case mapped, of text around the final sigma, and of Unicode 16's case pairs
- tests: `CaseInternalEncodingTest` runs the first case transliteration of a process under `ISO-8859-1` as
  internal encoding (with `PORTABLE_UTF8__DISABLE_AUTO_ENCODING`) and checks the results and the Unicode 16 code
  points afterwards under UTF-8 (fails with `voku/portable-utf8` 7.1.0 on PHP 8.4)
- tests: the environment contract checks `extension_loaded('mbstring')`, because `voku/portable-utf8` brings
  `symfony/polyfill-mbstring`; `Any-Upper` does not need mbstring (`ä` gives `Ä` without it too)
- the generator scripts in `build/` are no longer part of the Composer package (`export-ignore`)

## 0.2.0 (2026-12-18)

- **breaking:** the polyfill is now ICU's transliteration engine in plain PHP, with ICU 74.2's rules and Unicode
  15.1 data, instead of portable-ascii's tables: its output is ICU's, and `voku/portable-ascii` is no longer a
  dependency
  - every ID ICU 74 lists, inverses (`createInverse()`, `Transliterator::REVERSE`), filters, `Any-<script>`, IDs
    with a locale, and `Transliterator::createFromRules()` with ICU's rule syntax
  - errors as in ext-intl: `create()`, `createFromRules()` and `createInverse()` return `null` without a warning,
    invalid UTF-8 and offsets past the end return `false` without a warning; `getErrorCode()` / `getErrorMessage()`
    on `Transliterator` and `TransliteratorPolyfill` (for `intl_get_error_code()` / `intl_get_error_message()`)
    give ICU's error code and message
  - `$start` and `$end` count UTF-16 code units, as in ext-intl; a scalar or a `Stringable` object is cast to an ID
  - new: `Transliterator::$id`, `listIDs()`, `getErrorCode()`, `getErrorMessage()`
  - removed: `TransliteratorPolyfill::findUnsupportedStep()` and `unsupportedStepMessage()`,
    `TransliteratorId::normalize()` and `containsUnsupportedRuleSyntax()` (`TransliteratorId` is now internal)
- `NFC`, `NFD`, `NFKC` and `NFKD` work without ext-intl: the package now requires `symfony/polyfill-intl-normalizer`
  (before, these steps did nothing without `\Normalizer`)
- tests: ICU conformance suites from Unicode CLDR's transform test words and ICU4C's transliterator tests; PHP's
  own ext/intl transliterator tests; ext-intl's recorded output for every ID, rule parse errors, locales, character
  names and FCD / FCC
- `LICENSE-ICU`: the Unicode License v3, for the ICU port in `src/Icu` and ICU's data in `resources/`

## 0.1.0 (2026-12-18)

- first, experimental release: a limited, namespaced `transliterator_transliterate()` / `Transliterator` polyfill for PHP >= 7.1
  without ext-intl, backed by `voku/portable-ascii` 3
- extracted from [voku/portable-ascii#167](https://github.com/voku/portable-ascii/pull/167)
  ([#162](https://github.com/voku/portable-ascii/issues/162), [#32](https://github.com/voku/portable-ascii/issues/32))
