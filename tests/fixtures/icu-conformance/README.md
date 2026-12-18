# ICU conformance fixtures

`IcuConformanceTest` compares the polyfill with ext-intl (ICU) on the test words that
[Unicode CLDR](https://github.com/unicode-org/cldr) keeps for its transliteration rules
(`common/testData/transforms/`). ICU's transliterators are built from these CLDR rules, so the words are the
upstream test suite for the IDs this package supports.

- `suites/<name>.tsv`: one CLDR word list. The header names the CLDR file and commit and the ICU version; then one
  line per word: the word, followed by ICU's output for each ID in the `# columns:` line. Three IDs per word list:
  - `<id>`, the ID the CLDR file tests, e.g. `Greek-Latin/BGN` (only if the polyfill supports that ID);
  - `<id>; Latin-ASCII`, the same as ASCII, which is what the polyfill is built for;
  - `Any-Latin; Latin-ASCII`, the ID most code uses to get ASCII (for every word list).
- `baseline.json`: per word list and ID, the lines where the polyfill does not give ICU's output yet.
- `LICENSE-CLDR`: the CLDR words are under the Unicode License v3.

The test fails when a word that matched ICU stops matching (a regression), and when a word in the baseline starts
matching: then run `php tests/tools/update-conformance-baseline.php`, which rewrites `baseline.json` and the table
below, and commit both. So the baseline only ever shrinks.

## Working on the polyfill

1. Pick a row below, e.g. `el-Latn-t-el-m0-bgn` / `Greek-Latin/BGN; Latin-ASCII`.
2. Its lines in `baseline.json` are the words to fix; `suites/el-Latn-t-el-m0-bgn.tsv` has ICU's output for them.
3. Change the polyfill (or portable-ascii), run the tests, then `php tests/tools/update-conformance-baseline.php`.

`<id>` without `; Latin-ASCII` keeps ICU's diacritics (`Athḗna`), which the polyfill does not produce: those rows
show the distance to a full `*-Latin` implementation, not a bug.

## Regenerating the fixtures

Needs ext-intl and a CLDR checkout (only `common/testData/transforms` is used):

```bash
git clone --depth 1 --filter=blob:none --sparse https://github.com/unicode-org/cldr.git /tmp/cldr
git -C /tmp/cldr sparse-checkout set common/testData/transforms
php tests/tools/import-cldr-fixtures.php /tmp/cldr
php tests/tools/update-conformance-baseline.php --accept-new-failures
```

New word lists can move or add failing lines, so the updater needs `--accept-new-failures` here; without it, it
refuses to add a line that did not fail before. The flag applies to both baselines (this one and
[../icu-testsuite](../icu-testsuite/README.md)): review both diffs before committing them.

With ext-intl, `IcuConformanceTest` also checks the fixtures against the installed ICU when its major version is
the one the fixtures were made with.

## Progress

<!-- conformance-table:start -->
| Suite | ID | Matches ICU | Words |
| --- | --- | ---: | ---: |
| `am-Latn-t-am-m0-bgn` | `Amharic-Latin/BGN` | 100.0 % | 592 |
| `am-Latn-t-am-m0-bgn` | `Amharic-Latin/BGN; Latin-ASCII` | 100.0 % | 592 |
| `am-Latn-t-am-m0-bgn` | `Any-Latin; Latin-ASCII` | 100.0 % | 592 |
| `az-t-az-cyrl-m0-bgn` | `Azerbaijani-Latin/BGN` | 100.0 % | 676 |
| `az-t-az-cyrl-m0-bgn` | `Azerbaijani-Latin/BGN; Latin-ASCII` | 100.0 % | 676 |
| `az-t-az-cyrl-m0-bgn` | `Any-Latin; Latin-ASCII` | 100.0 % | 676 |
| `be-Latn-t-be-m0-bgn` | `Belarusian-Latin/BGN` | 100.0 % | 756 |
| `be-Latn-t-be-m0-bgn` | `Belarusian-Latin/BGN; Latin-ASCII` | 100.0 % | 756 |
| `be-Latn-t-be-m0-bgn` | `Any-Latin; Latin-ASCII` | 100.0 % | 756 |
| `bg-Latn-t-bg-m0-bgn` | `Bulgarian-Latin/BGN` | 100.0 % | 638 |
| `bg-Latn-t-bg-m0-bgn` | `Bulgarian-Latin/BGN; Latin-ASCII` | 100.0 % | 638 |
| `bg-Latn-t-bg-m0-bgn` | `Any-Latin; Latin-ASCII` | 100.0 % | 638 |
| `de-t-de-d0-ascii` | `de-ASCII` | 100.0 % | 19 |
| `de-t-de-d0-ascii` | `Any-Latin; Latin-ASCII` | 100.0 % | 19 |
| `dv-Latn-t-dv-m0-bgn` | `Any-Latin; Latin-ASCII` | 100.0 % | 1028 |
| `el-Latn-t-el-m0-bgn` | `Greek-Latin/BGN` | 100.0 % | 700 |
| `el-Latn-t-el-m0-bgn` | `Greek-Latin/BGN; Latin-ASCII` | 100.0 % | 700 |
| `el-Latn-t-el-m0-bgn` | `Any-Latin; Latin-ASCII` | 100.0 % | 700 |
| `fa-Latn-t-fa-m0-bgn` | `Persian-Latin/BGN` | 100.0 % | 2509 |
| `fa-Latn-t-fa-m0-bgn` | `Persian-Latin/BGN; Latin-ASCII` | 100.0 % | 2509 |
| `fa-Latn-t-fa-m0-bgn` | `Any-Latin; Latin-ASCII` | 100.0 % | 2509 |
| `he-Latn-t-he-m0-bgn` | `Any-Latin; Latin-ASCII` | 100.0 % | 93 |
| `hy-Latn-t-hy-m0-bgn` | `Armenian-Latin/BGN` | 100.0 % | 754 |
| `hy-Latn-t-hy-m0-bgn` | `Armenian-Latin/BGN; Latin-ASCII` | 100.0 % | 754 |
| `hy-Latn-t-hy-m0-bgn` | `Any-Latin; Latin-ASCII` | 100.0 % | 754 |
| `ja-Latn-t-ja-hrkt-m0-bgn` | `Any-Latin; Latin-ASCII` | 100.0 % | 185 |
| `ka-Latn-t-ka-m0-bgn-2009` | `Georgian-Latin/BGN` | 100.0 % | 682 |
| `ka-Latn-t-ka-m0-bgn-2009` | `Georgian-Latin/BGN; Latin-ASCII` | 100.0 % | 682 |
| `ka-Latn-t-ka-m0-bgn-2009` | `Any-Latin; Latin-ASCII` | 100.0 % | 682 |
| `kk-Latn-t-kk-m0-bgn` | `Kazakh-Latin/BGN` | 100.0 % | 739 |
| `kk-Latn-t-kk-m0-bgn` | `Kazakh-Latin/BGN; Latin-ASCII` | 100.0 % | 739 |
| `kk-Latn-t-kk-m0-bgn` | `Any-Latin; Latin-ASCII` | 100.0 % | 739 |
| `ky-Latn-t-ky-m0-bgn` | `Kirghiz-Latin/BGN` | 100.0 % | 711 |
| `ky-Latn-t-ky-m0-bgn` | `Kirghiz-Latin/BGN; Latin-ASCII` | 100.0 % | 711 |
| `ky-Latn-t-ky-m0-bgn` | `Any-Latin; Latin-ASCII` | 100.0 % | 711 |
| `mk-Latn-t-mk-m0-bgn` | `Macedonian-Latin/BGN` | 100.0 % | 647 |
| `mk-Latn-t-mk-m0-bgn` | `Macedonian-Latin/BGN; Latin-ASCII` | 100.0 % | 647 |
| `mk-Latn-t-mk-m0-bgn` | `Any-Latin; Latin-ASCII` | 100.0 % | 647 |
| `mn-Latn-t-mn-m0-bgn` | `Mongolian-Latin/BGN` | 100.0 % | 37 |
| `mn-Latn-t-mn-m0-bgn` | `Mongolian-Latin/BGN; Latin-ASCII` | 100.0 % | 37 |
| `mn-Latn-t-mn-m0-bgn` | `Any-Latin; Latin-ASCII` | 100.0 % | 37 |
| `my-Latn-t-my` | `Any-Latin; Latin-ASCII` | 100.0 % | 634 |
| `ru-Latn-t-ru-m0-bgn` | `Russian-Latin/BGN` | 100.0 % | 81 |
| `ru-Latn-t-ru-m0-bgn` | `Russian-Latin/BGN; Latin-ASCII` | 100.0 % | 81 |
| `ru-Latn-t-ru-m0-bgn` | `Any-Latin; Latin-ASCII` | 100.0 % | 81 |
| `si-Latn-t-si` | `Any-Latin; Latin-ASCII` | 100.0 % | 766 |
| `sr-Latn-t-sr-m0-bgn` | `Serbian-Latin/BGN` | 100.0 % | 704 |
| `sr-Latn-t-sr-m0-bgn` | `Serbian-Latin/BGN; Latin-ASCII` | 100.0 % | 704 |
| `sr-Latn-t-sr-m0-bgn` | `Any-Latin; Latin-ASCII` | 100.0 % | 704 |
| `uk-Latn-t-uk-m0-bgn` | `Ukrainian-Latin/BGN` | 100.0 % | 703 |
| `uk-Latn-t-uk-m0-bgn` | `Ukrainian-Latin/BGN; Latin-ASCII` | 100.0 % | 703 |
| `uk-Latn-t-uk-m0-bgn` | `Any-Latin; Latin-ASCII` | 100.0 % | 703 |
| `und-Latn-t-und-beng` | `Bengali-Latin` | 100.0 % | 1367 |
| `und-Latn-t-und-beng` | `Bengali-Latin; Latin-ASCII` | 100.0 % | 1367 |
| `und-Latn-t-und-beng` | `Any-Latin; Latin-ASCII` | 100.0 % | 1367 |
| `und-Latn-t-und-deva` | `Any-Latin; Latin-ASCII` | 100.0 % | 980 |
| `und-Latn-t-und-ethi` | `Any-Latin; Latin-ASCII` | 100.0 % | 612 |
| `und-Latn-t-und-gujr` | `Any-Latin; Latin-ASCII` | 100.0 % | 1728 |
| `und-Latn-t-und-guru` | `Any-Latin; Latin-ASCII` | 100.0 % | 1715 |
| `und-Latn-t-und-hans` | `Han-Latin` | 100.0 % | 33 |
| `und-Latn-t-und-hans` | `Han-Latin; Latin-ASCII` | 100.0 % | 33 |
| `und-Latn-t-und-hans` | `Any-Latin; Latin-ASCII` | 100.0 % | 33 |
| `und-Latn-t-und-hant` | `Han-Latin` | 100.0 % | 33 |
| `und-Latn-t-und-hant` | `Han-Latin; Latin-ASCII` | 100.0 % | 33 |
| `und-Latn-t-und-hant` | `Any-Latin; Latin-ASCII` | 100.0 % | 33 |
| `und-Latn-t-und-knda` | `Any-Latin; Latin-ASCII` | 100.0 % | 1703 |
| `und-Latn-t-und-mlym` | `Any-Latin; Latin-ASCII` | 100.0 % | 1694 |
| `und-Latn-t-und-orya` | `Oriya-Latin` | 100.0 % | 1288 |
| `und-Latn-t-und-orya` | `Oriya-Latin; Latin-ASCII` | 100.0 % | 1288 |
| `und-Latn-t-und-orya` | `Any-Latin; Latin-ASCII` | 100.0 % | 1288 |
| `und-Latn-t-und-taml` | `Any-Latin; Latin-ASCII` | 100.0 % | 1692 |
| `und-Latn-t-und-telu` | `Any-Latin; Latin-ASCII` | 100.0 % | 1669 |
| `und-t-und-latn-d0-ascii` | `Latin-ASCII` | 100.0 % | 3 |
| `und-t-und-latn-d0-ascii` | `Any-Latin; Latin-ASCII` | 100.0 % | 3 |

Total:

| ID | Matches ICU | Words |
| --- | ---: | ---: |
| `<id>` | 100.0 % | 13672 |
| `<id>; Latin-ASCII` | 100.0 % | 13650 |
| `Any-Latin; Latin-ASCII` | 100.0 % | 28171 |
<!-- conformance-table:end -->
