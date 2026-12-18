# Changelog

## Unreleased

- UTF-8 to and from code points now comes from [`voku/portable-utf8`](https://github.com/voku/portable-utf8)
  (`UTF8::codepoints()`, `chr()`, `ord()`, `str_split()`, `strlen()`), which the package now requires; its own
  helper `Icu\Utf8` is gone. The output does not change.
- tests: the environment contract checks `extension_loaded('mbstring')`, because `voku/portable-utf8` brings
  `symfony/polyfill-mbstring`; `Any-Upper` does not need mbstring (`ä` gives `Ä` without it too)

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
