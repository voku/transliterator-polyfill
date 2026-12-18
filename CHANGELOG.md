# Changelog

## Unreleased

- `NFC`, `NFD`, `NFKC` and `NFKD` work without ext-intl: the package now requires `symfony/polyfill-intl-normalizer`
  (before, these steps did nothing without `\Normalizer`)
- tests: ICU conformance suites from Unicode CLDR's transform test words and ICU4C's transliterator tests

## 0.1.0 (2026-12-18)

- first, experimental release: a limited, namespaced `transliterator_transliterate()` / `Transliterator` polyfill for PHP >= 7.1
  without ext-intl, backed by `voku/portable-ascii` 3
- extracted from [voku/portable-ascii#167](https://github.com/voku/portable-ascii/pull/167)
  ([#162](https://github.com/voku/portable-ascii/issues/162), [#32](https://github.com/voku/portable-ascii/issues/32))
