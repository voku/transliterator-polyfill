[![CI](https://github.com/voku/transliterator-polyfill/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/voku/transliterator-polyfill/actions/workflows/ci.yml)
[![Latest Stable Version](https://poser.pugx.org/voku/transliterator-polyfill/v/stable)](https://packagist.org/packages/voku/transliterator-polyfill)
[![License](https://poser.pugx.org/voku/transliterator-polyfill/license)](https://packagist.org/packages/voku/transliterator-polyfill)

# Transliterator polyfill

> [!WARNING]
> **Experimental.** This package is an experiment. Its API, the transliterator IDs it accepts and its output can
> still change between `0.x` releases; pin an exact version if you try it.

A **limited** polyfill for PHP's `transliterator_transliterate()` and `Transliterator` (ext-intl) for PHP >= 7.1,
backed by [voku/portable-ascii](https://github.com/voku/portable-ascii).

It supports the transliterator IDs that are commonly used to turn text into ASCII, such as
`Any-Latin; Latin-ASCII` or `NFD; [:Nonspacing Mark:] Remove; NFC`, and nothing else. It is **not** an ICU
implementation: it does not parse ICU rules, and its output can differ from ICU's (see
[Differences from ext-intl](#differences-from-ext-intl)).

The classes live in the `Voku\Transliterator` namespace. The package does **not** define the global
`transliterator_transliterate()` function or `\Transliterator` class, so it never changes what code that relies on
ext-intl gets.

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

TransliteratorPolyfill::transliterate('NFD; [:Nonspacing Mark:] Remove; NFC', 'Crème brûlée');
// 'Creme brulee'

TransliteratorPolyfill::transliterate('de-ASCII', 'Größe Ärger');
// 'Groesse Aerger'

$transliterator = Transliterator::create('Russian-Latin/BGN; Any-Lower');
$transliterator->transliterate('Москва');
// 'moskva'
```

To use ext-intl where it is installed and the polyfill only where it is not:

```php
$ascii = \function_exists('transliterator_transliterate')
    ? \transliterator_transliterate($id, $string)
    : TransliteratorPolyfill::transliterate($id, $string);
```

## Supported transliterator IDs

An ID is a `;`-separated list of steps, applied in order. Step names are case-insensitive.

| Step | What it does |
| --- | --- |
| `Any-Latin`, `Latin-ASCII`, `Any-ASCII` | all three transliterate to ASCII with `ASCII::to_transliterate()` |
| `NFC`, `NFD`, `NFKC`, `NFKD` | Unicode normalization with `\Normalizer` (ext-intl, else `symfony/polyfill-intl-normalizer`) |
| `[:Nonspacing Mark:] Remove` | removes combining marks (`\p{Mn}`) |
| `Any-Upper`, `Any-Lower` | `mb_strtoupper()` / `mb_strtolower()`; without ext-mbstring only ASCII letters change |
| `<language>-ASCII`, `<language>-Latin`, `<language>-Latin/BGN` | the language-specific rules of `ASCII::to_ascii()` |

Languages: `Amharic`, `Arabic`, `Armenian`, `Azerbaijani`, `Belarusian`, `Bengali`, `Bulgarian`, `Georgian`,
`Greek`, `Han`, `Kazakh`, `Kirghiz`, `Korean`, `Macedonian`, `Mongolian`, `Oriya`, `Pashto`, `Persian`, `Russian`,
`Serbian`, `Thai`, `Turkmen`, `Ukrainian`, `Uzbek`, and `de`, `de_at`, `de_ch` (`de` expands `ä` to `ae`,
`de_at` / `de_ch` do not).

Any other step, for example `Latin; Title` or `Katakana-Hiragana`, is rejected.

## Differences from ext-intl

- **Output:** the transliteration comes from portable-ascii's tables, not from ICU, so some results differ, e.g.
  `Greek-Latin` gives `Athina` for `Αθήνα` where ICU gives `Athḗna`.
- **No ICU rules:** IDs with rule syntax (`<`, `>`), `Transliterator::createFromRules()`,
  `createInverse()` and `Transliterator::REVERSE` are not supported and trigger `E_USER_WARNING`:
  `TransliteratorPolyfill::transliterate()` then returns `false`, the factory methods (`create()`,
  `createFromRules()`, `createInverse()`) return `null`.
- **Errors:** an unsupported or empty ID, invalid UTF-8 or an object other than this package's `Transliterator`
  triggers `E_USER_WARNING`; `transliterate()` then returns `false` and `Transliterator::create()` returns `null`.
- **Offsets:** `$start` and `$end` count Unicode code points, not UTF-16 code units as in ICU. A negative `$start`,
  an `$end` below `-1` or a `$start` after `$end` throw `\ValueError` on PHP 8 and trigger `E_USER_WARNING` and
  return `false` on PHP 7. A `$start` past the end of the string returns the string unchanged.
- **Extensions:** `Any-Upper` / `Any-Lower` need ext-mbstring for
  non-ASCII letters (see the table above).

## Tests

```bash
composer install
vendor/bin/phpunit                                  # PHPUnit 10 / 11
vendor/bin/phpunit --configuration phpunit-legacy.xml  # PHPUnit 7.5 - 9
```

The CI runs the tests on PHP 7.2 - 8.5, with and without ext-intl and ext-mbstring, checks the PHP 7.1 floor and
runs PHPStan (level 8).

`IcuConformanceTest` compares the polyfill with ICU on about 28,000 words from Unicode CLDR's transform test data;
[tests/fixtures/icu-conformance/README.md](tests/fixtures/icu-conformance/README.md) shows how far each ID is
from ICU's output and how to work on it. `IcuTestSuiteTest` runs the 915 test vectors of ICU4C's own transliterator
tests ([tests/fixtures/icu-testsuite](tests/fixtures/icu-testsuite/README.md)), including rule-based transliterators.

## History

The package started in [voku/portable-ascii](https://github.com/voku/portable-ascii) as a request for a
`transliterator_transliterate()` polyfill ([#32](https://github.com/voku/portable-ascii/issues/32)) and was
extracted in [#132](https://github.com/voku/portable-ascii/pull/132),
[#158](https://github.com/voku/portable-ascii/issues/158), [#162](https://github.com/voku/portable-ascii/issues/162)
and [#167](https://github.com/voku/portable-ascii/pull/167); the
[extraction contract](docs/history/extraction-contract.md) and the
[experiment report](docs/history/extraction-experiment.md) are kept in `docs/history/`.

## License

MIT, see [LICENSE](LICENSE).
