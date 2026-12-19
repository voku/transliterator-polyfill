[![CI](https://github.com/voku/transliterator-polyfill/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/voku/transliterator-polyfill/actions/workflows/ci.yml)
[![Latest Stable Version](https://poser.pugx.org/voku/transliterator-polyfill/v/stable)](https://packagist.org/packages/voku/transliterator-polyfill)
[![License](https://poser.pugx.org/voku/transliterator-polyfill/license)](https://packagist.org/packages/voku/transliterator-polyfill)

# Transliterator polyfill

> [!WARNING]
> **Experimental.** This package is an experiment. Its API and its output can still change between `0.x` releases;
> pin an exact version if you try it.

A polyfill for PHP's `transliterator_transliterate()` and `Transliterator` (ext-intl) for PHP >= 7.1: ICU's
transliteration engine ported to plain PHP, with the transliterator rules of ICU 74.2 and Unicode 15.1 data.

- every ID `Transliterator::listIDs()` lists in ext-intl (ICU 74), their inverses (`createInverse()`,
  `Transliterator::REVERSE`) and compound IDs with filters, like `[:Greek:] Greek-Latin/UNGEGN; Lower` or
  `NFD; [:Nonspacing Mark:] Remove; NFC`
- `Any-Latin` and the other `Any-<script>` IDs, which pick a transliterator per script run, and IDs with a locale,
  like `ru-Latin` or `Grek-sr_Latn/BGN`, found through ICU's locale fallback
- `Transliterator::createFromRules()` with ICU's rule syntax: variables, sets, contexts, segments, quantifiers,
  cursor placement, `&Function()` calls, `::ID` blocks and both directions
- ext-intl's error behaviour: `null` / `false` with ICU's error code and message (including parse errors with
  offset and context), and the same warnings, `ValueError`s and `TypeError`s

The classes live in the `Voku\Transliterator` namespace. Composer does **not** load a global
`transliterator_transliterate()` function or `\Transliterator` class, so the package never changes what code that
relies on ext-intl gets; a project that wants them includes `bootstrap-global.php` (see
[Global functions](#global-functions-without-ext-intl)).

## Installation

```bash
composer require voku/transliterator-polyfill
```

## Usage

```php
use Voku\Transliterator\Transliterator;
use Voku\Transliterator\TransliteratorPolyfill;

TransliteratorPolyfill::transliterate('Any-Latin; Latin-ASCII', 'Ελληνικά, Привет, Ærøskøbing');
// 'Ellenika, Privet, AEroskobing'

TransliteratorPolyfill::transliterate('Any-Latin', '日本語 한국어 Ελληνικά');
// 'rì běn yǔ hangug-eo Ellēniká'

TransliteratorPolyfill::transliterate('de-ASCII', 'Größe Ärger');
// 'Groesse Aerger'

$transliterator = Transliterator::create('Katakana-Latin');
$transliterator->transliterate('オーシャンビュー');                  // 'ōshanbyū'
$transliterator->createInverse()->transliterate('ōshanbyū');    // 'オーシャンビュー'

Transliterator::createFromRules('::Lower; ([aeiou]) > &Any-Upper($1);')->transliterate('Hello World');
// 'hEllO wOrld'
```

`TransliteratorPolyfill::transliterate()` is `transliterator_transliterate()`; `TransliteratorPolyfill::getErrorCode()`
and `getErrorMessage()` are `intl_get_error_code()` and `intl_get_error_message()`. `Transliterator` has the methods
and the `$id` property of `\Transliterator`. Every result above is what ext-intl returns.

### Global functions without ext-intl

`bootstrap-global.php` defines ext-intl's global API with the polyfill when ext-intl is missing: the class
`\Transliterator` (an alias of `Voku\Transliterator\Transliterator`), `transliterator_create()`,
`transliterator_create_from_rules()`, `transliterator_create_inverse()`, `transliterator_list_ids()`,
`transliterator_transliterate()`, `transliterator_get_error_code()`, `transliterator_get_error_message()`,
`intl_get_error_code()` and `intl_get_error_message()`. Code written for ext-intl then runs unchanged:

```php
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/vendor/voku/transliterator-polyfill/bootstrap-global.php';

transliterator_transliterate('Any-Latin; Latin-ASCII', 'Ελληνικά'); // 'Ellenika', with or without ext-intl
```

The file is opt-in, so that only a project that asks for it gives `function_exists('transliterator_transliterate')`
to its libraries. With ext-intl loaded it does nothing, and it never replaces a function or class that exists
(`symfony/polyfill-intl-icu` also defines `intl_get_error_code()` and `intl_get_error_message()`; whichever is loaded
first is used, and `TransliteratorPolyfill::getErrorCode()` always has the polyfill's errors). `\Transliterator` is
`final` here, unlike ext-intl's.

To use ext-intl where it is installed and the polyfill only where it is not:

```php
$result = \function_exists('transliterator_transliterate')
    ? \transliterator_transliterate($id, $string)
    : TransliteratorPolyfill::transliterate($id, $string);
```

### Errors

As in ext-intl (PHP 8.3):

- `Transliterator::create()`, `createFromRules()` and `createInverse()` return `null` without a warning;
  `TransliteratorPolyfill::getErrorMessage()` says why, e.g.
  `transliterator_create: unable to open ICU transliterator with id "Latin-Klingon": U_INVALID_ID` or
  `transliterator_create_from_rules: unable to create ICU transliterator from rules (parse error at offset 0, before or at "ffff"): U_MISSING_OPERATOR`
- `TransliteratorPolyfill::transliterate()` with an ID that cannot be created triggers a warning
  (`Could not create transliterator with ID "…" (…)`) and returns `false`
- invalid UTF-8 and a `$start` / `$end` past the end of the string return `false` with an error message, without a
  warning; a negative `$start`, an `$end` below `-1` or a `$start` after `$end` throw `\ValueError` on PHP 8 (on
  PHP 7 they return `false` with `U_ILLEGAL_ARGUMENT_ERROR`, as ext-intl did)
- `$start` and `$end` count UTF-16 code units, as in ext-intl
- a scalar or an object with `__toString()` as the transliterator is cast to an ID; anything else is a `\TypeError`

## Requirements

- PHP >= 7.1 and, installed with the package:
  - `symfony/polyfill-intl-normalizer`, for `NFC`, `NFD`, `NFKC`, `NFKD`
  - [`voku/portable-utf8`](https://github.com/voku/portable-utf8), for UTF-8 to and from code points and the lower-
    and uppercase mappings of `Any-Lower`, `Any-Upper` and `Any-Title` (Unicode 15.1 with or without ext-mbstring)
- optional: **ext-intl**, for the word breaks ICU inserts in Thai, Lao, Khmer and Burmese text (`Thai-Latin`,
  `Any-Latin`, `Any-BreakInternal`), which come from ICU's dictionaries; without ext-intl those words are not
  broken. ext-intl's `Normalizer` is also faster.
- optional: **ext-mbstring**, which makes converting the text to and from code points, and the case mappings, faster

## Differences from ext-intl

- Warnings are `E_USER_WARNING`, not `E_WARNING`.
- Error messages follow PHP 8.3; newer PHP versions prefix them with the method (`Transliterator::create(): …`), and
  PHP 8.6+ can throw `IntlException`, which the polyfill does not. The `ValueError` messages number the arguments
  as PHP 8.4+ does (PHP 8.3 says `Argument #2 ($string)` where it means `$start`).
- No `Transliterator::toRules()` (a PHP 8.7 API); `Transliterator` is `final`.
- `listIDs()` gives the same IDs as ICU 74, in another order (ICU's comes from a hash table).
- A `$start` or `$end` inside a surrogate pair: ICU reads the whole code point at either half in most
  transliterators, the polyfill splits the pair, so the result can differ.
- ICU 74 crashes on rules like `x > &Any-Upper($1);` (a segment reference in a function call without a segment);
  the polyfill returns `null` with `U_UNDEFINED_SEGMENT_REFERENCE`, the error ICU sets before it crashes.

## Performance

The polyfill caches transliterators by ID; `transliterator_transliterate()` with an ID string does not, so there
the polyfill is faster than ext-intl (about 230 µs per call there for `Any-Latin; Latin-ASCII`). With a
`Transliterator` object ext-intl is about 2 to 4 times faster. Per call on PHP 8.3, with ext-intl and ext-mbstring
installed:

| ID | text | µs |
| --- | --- | ---: |
| `Any-Latin; Latin-ASCII` | `Hello World` | 8 |
| `Any-Latin; Latin-ASCII` | `Un été brûlant sur la côte, Größe Ärger` | 42 |
| `Any-Latin; Latin-ASCII` | `Привет, как дела? Москва` | 50 |
| `Any-Latin; Latin-ASCII` | `Ελληνικά Αθήνα` | 52 |
| `NFD; [:Nonspacing Mark:] Remove; NFC` | `Crème brûlée à la française` | 17 |
| `Latin-ASCII` | `déjà vu résumé naïve` | 26 |

The time grows linearly with the length of the text: a text of 93,600 characters (Greek, Cyrillic, Han, Latin
with accents) takes about 95 ms with `Latin-ASCII` (ext-intl: 66 ms) and 250 ms with `Any-Latin; Latin-ASCII`
(ext-intl: 490 ms).

If ASCII is all you need, [voku/portable-ascii](https://github.com/voku/portable-ascii)'s tables are 3 to 25 times
faster, with output that is not always ICU's.

## Tests

```bash
composer install
vendor/bin/phpunit                                     # PHPUnit 10 / 11
vendor/bin/phpunit --configuration phpunit-legacy.xml  # PHPUnit 7.5 - 9
```

- `TransliteratorPolyfillUpstreamCompatibilityTest`: PHP's own `ext/intl` transliterator tests (PHPT), ported
- `ExtIntlFixturesTest`: ext-intl's recorded output ([tests/fixtures/ext-intl](tests/fixtures/ext-intl)) for every
  listed ID and its inverse on 13 sample texts in many scripts, 71 rule texts with their parse errors, 1,000 IDs
  with a locale, character names and FCD / FCC; `tests/tools/generate-ext-intl-fixtures.php` records them again
- `IcuTestSuiteTest`: the 915 test vectors of ICU4C's own transliterator tests
  ([tests/fixtures/icu-testsuite](tests/fixtures/icu-testsuite/README.md))
- `IcuConformanceTest`: about 280,000 words, all of Unicode CLDR's transform test data
  ([tests/fixtures/icu-conformance](tests/fixtures/icu-conformance/README.md))

### What the tests check

The counts below come from the fixtures and baselines; `TestReportTest` fails when they change and this table does
not (`php tests/tools/update-test-report.php` rewrites it).

<!-- test-report:start -->
| Test suite | Cases | The polyfill passes |
| --- | ---: | ---: |
| ICU4C transliterator tests: `transtst.cpp`, `cpdtrtst.cpp`, `transapi.cpp`, `jamotest.cpp` ([vectors](tests/fixtures/icu-testsuite/README.md)) | 915 | 915 (100 %) |
| ICU4C round trips: `transrt.cpp`, 92 IDs, each character of their source and target sets and pairs of a sample through the ID and its inverse ([sets and hashes](tests/fixtures/icu-roundtrip/README.md)) | 434,876 | 434,876 (100 %) |
| ICU4C error tests: `trnserr.cpp`, the cases PHP's API can express (offsets out of bounds, a bogus ID, malformed rules and sets, the inverse of unregistered rules) with ext-intl's errors (`IcuErrorTest`) | 7 | 7 (100 %) |
| ICU 74.2 rule errors: 3,000 random rule texts from pieces of rule syntax, 2,846 of them malformed, with the error ext-intl reports, its offset and context ([rules](tests/fixtures/icu-rule-errors/README.md)) | 3,000 | 3,000 (100 %) |
| ICU 74 Unicode property sets: every property and value as `[:name=value:]` (Age, Numeric_Value, Script_Extensions and `\N{name}` included) and forms ICU rejects ([sets](tests/fixtures/icu-properties/README.md)) | 1,934 | 1,934 (100 %) |
| Unicode CLDR transform test words: all 290 word lists, 296,276 words, each through the ID it was written for and, for IDs that write Latin, as ASCII ([word lists](tests/fixtures/icu-conformance/README.md)) | 392,630 | 392,630 (100 %) |
| ext-intl (ICU 74.2), recorded output: every ID ICU lists, its inverse and invalid IDs: create(), createInverse() and 3,185 transliterated sample texts ([fixtures](tests/fixtures/ext-intl)) | 1,636 | 1,636 (100 %) |
| ext-intl (ICU 74.2), recorded output: createFromRules() with rule texts and their parse errors ([fixtures](tests/fixtures/ext-intl)) | 82 | 82 (100 %) |
| ext-intl (ICU 74.2), recorded output: IDs with a locale as source or target ([fixtures](tests/fixtures/ext-intl)) | 1,000 | 1,000 (100 %) |
| ext-intl (ICU 74.2), recorded output: `Any-Name` / `Name-Any` of every 499th code point and the ranges with computed names ([fixtures](tests/fixtures/ext-intl)) | 164 | 164 (100 %) |
| ext-intl (ICU 74.2), recorded output: `Any-FCD` / `Any-FCC` of generated text ([fixtures](tests/fixtures/ext-intl)) | 1,500 | 1,500 (100 %) |
| ext-intl (ICU 74.2), recorded output: `Any-Lower`, `Any-Upper`, `Any-Title` of every code point that changes, and the final sigma ([fixtures](tests/fixtures/ext-intl)) | 448 | 448 (100 %) |

PHP's own `ext/intl` transliterator tests (PHPT) are ported in `TransliteratorPolyfillUpstreamCompatibilityTest`, apart from those that extend `Transliterator` or call `toRules()`.

Not checked:

- 38 ICU4C test cases that PHP's API cannot express (custom C++ filters and transliterators, incremental transliteration, `toRules()`), see [skipped.json](tests/fixtures/icu-testsuite/skipped.json)
- ICU4C `reptest.cpp`: a custom C++ `Replaceable`, which PHP's API has no counterpart for
- 6 of the 290 CLDR word lists through the ID they were written for, which ICU 74 does not have (only through `Any-Latin; Latin-ASCII`)
<!-- test-report:end -->

The fixtures were checked with ext-intl and ICU 74.2; where ICU 74 is installed the tests check them against it
again. The polyfill passes all of them, with and without ext-intl (without it, apart from the dictionary word
breaks). The CI runs the tests on PHP 7.2 - 8.5, with and without ext-intl and ext-mbstring, checks the PHP 7.1
floor and runs PHPStan (level 8).

## How it works

`src/Icu` ports ICU4C's transliteration code: the ID parser and registry (`transreg.cpp`, `tridpars.cpp`), the
rule parser (`rbt_pars.cpp`), the rule-based transliterator (`rbt*.cpp`, `strmatch.cpp`, `quant.cpp`,
`funcrepl.cpp`), `UnicodeSet` patterns, and the compound, `Any-<script>`, case, normalization, name, escape and
break transliterators. `resources/` holds ICU 74.2's transliterator rules and the Unicode data they need,
generated by `build/generate-translit-data.php` and `build/generate-unicode-data.php` from ICU's sources.

## History

The package started in [voku/portable-ascii](https://github.com/voku/portable-ascii) as a request for a
`transliterator_transliterate()` polyfill ([#32](https://github.com/voku/portable-ascii/issues/32)) and was
extracted in [#132](https://github.com/voku/portable-ascii/pull/132),
[#158](https://github.com/voku/portable-ascii/issues/158), [#162](https://github.com/voku/portable-ascii/issues/162)
and [#167](https://github.com/voku/portable-ascii/pull/167); the
[extraction contract](docs/history/extraction-contract.md) and the
[experiment report](docs/history/extraction-experiment.md) are kept in `docs/history/`. Version 0.1.0 was a limited
polyfill on portable-ascii's tables; the ICU engine replaced it.

## License

MIT, see [LICENSE](LICENSE). `src/Icu` is a port of ICU4C and `resources/` holds data from ICU 74.2; both are
under the Unicode License v3, see [LICENSE-ICU](LICENSE-ICU).
