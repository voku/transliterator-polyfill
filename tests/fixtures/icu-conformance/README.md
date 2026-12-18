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
| `am-Latn-t-am-m0-bgn` | `Amharic-Latin/BGN` | 0.7 % | 592 |
| `am-Latn-t-am-m0-bgn` | `Amharic-Latin/BGN; Latin-ASCII` | 0.7 % | 592 |
| `am-Latn-t-am-m0-bgn` | `Any-Latin; Latin-ASCII` | 4.9 % | 592 |
| `az-t-az-cyrl-m0-bgn` | `Azerbaijani-Latin/BGN` | 12.9 % | 676 |
| `az-t-az-cyrl-m0-bgn` | `Azerbaijani-Latin/BGN; Latin-ASCII` | 20.3 % | 676 |
| `az-t-az-cyrl-m0-bgn` | `Any-Latin; Latin-ASCII` | 35.8 % | 676 |
| `be-Latn-t-be-m0-bgn` | `Belarusian-Latin/BGN` | 15.7 % | 756 |
| `be-Latn-t-be-m0-bgn` | `Belarusian-Latin/BGN; Latin-ASCII` | 15.9 % | 756 |
| `be-Latn-t-be-m0-bgn` | `Any-Latin; Latin-ASCII` | 35.2 % | 756 |
| `bg-Latn-t-bg-m0-bgn` | `Bulgarian-Latin/BGN` | 74.3 % | 638 |
| `bg-Latn-t-bg-m0-bgn` | `Bulgarian-Latin/BGN; Latin-ASCII` | 74.5 % | 638 |
| `bg-Latn-t-bg-m0-bgn` | `Any-Latin; Latin-ASCII` | 44.8 % | 638 |
| `de-t-de-d0-ascii` | `de-ASCII` | 89.5 % | 19 |
| `de-t-de-d0-ascii` | `Any-Latin; Latin-ASCII` | 89.5 % | 19 |
| `dv-Latn-t-dv-m0-bgn` | `Any-Latin; Latin-ASCII` | 6.5 % | 1028 |
| `el-Latn-t-el-m0-bgn` | `Greek-Latin/BGN` | 6.7 % | 700 |
| `el-Latn-t-el-m0-bgn` | `Greek-Latin/BGN; Latin-ASCII` | 50.0 % | 700 |
| `el-Latn-t-el-m0-bgn` | `Any-Latin; Latin-ASCII` | 81.3 % | 700 |
| `fa-Latn-t-fa-m0-bgn` | `Persian-Latin/BGN` | 2.4 % | 2509 |
| `fa-Latn-t-fa-m0-bgn` | `Persian-Latin/BGN; Latin-ASCII` | 2.7 % | 2509 |
| `fa-Latn-t-fa-m0-bgn` | `Any-Latin; Latin-ASCII` | 8.0 % | 2509 |
| `he-Latn-t-he-m0-bgn` | `Any-Latin; Latin-ASCII` | 1.1 % | 93 |
| `hy-Latn-t-hy-m0-bgn` | `Armenian-Latin/BGN` | 45.4 % | 754 |
| `hy-Latn-t-hy-m0-bgn` | `Armenian-Latin/BGN; Latin-ASCII` | 45.5 % | 754 |
| `hy-Latn-t-hy-m0-bgn` | `Any-Latin; Latin-ASCII` | 24.5 % | 754 |
| `ja-Latn-t-ja-hrkt-m0-bgn` | `Any-Latin; Latin-ASCII` | 26.5 % | 185 |
| `ka-Latn-t-ka-m0-bgn-2009` | `Georgian-Latin/BGN` | 58.4 % | 682 |
| `ka-Latn-t-ka-m0-bgn-2009` | `Georgian-Latin/BGN; Latin-ASCII` | 58.4 % | 682 |
| `ka-Latn-t-ka-m0-bgn-2009` | `Any-Latin; Latin-ASCII` | 23.9 % | 682 |
| `kk-Latn-t-kk-m0-bgn` | `Kazakh-Latin/BGN` | 40.5 % | 739 |
| `kk-Latn-t-kk-m0-bgn` | `Kazakh-Latin/BGN; Latin-ASCII` | 66.0 % | 739 |
| `kk-Latn-t-kk-m0-bgn` | `Any-Latin; Latin-ASCII` | 33.6 % | 739 |
| `ky-Latn-t-ky-m0-bgn` | `Kirghiz-Latin/BGN` | 46.0 % | 711 |
| `ky-Latn-t-ky-m0-bgn` | `Kirghiz-Latin/BGN; Latin-ASCII` | 64.8 % | 711 |
| `ky-Latn-t-ky-m0-bgn` | `Any-Latin; Latin-ASCII` | 59.2 % | 711 |
| `mk-Latn-t-mk-m0-bgn` | `Macedonian-Latin/BGN` | 80.2 % | 647 |
| `mk-Latn-t-mk-m0-bgn` | `Macedonian-Latin/BGN; Latin-ASCII` | 80.4 % | 647 |
| `mk-Latn-t-mk-m0-bgn` | `Any-Latin; Latin-ASCII` | 70.0 % | 647 |
| `mn-Latn-t-mn-m0-bgn` | `Mongolian-Latin/BGN` | 13.5 % | 37 |
| `mn-Latn-t-mn-m0-bgn` | `Mongolian-Latin/BGN; Latin-ASCII` | 24.3 % | 37 |
| `mn-Latn-t-mn-m0-bgn` | `Any-Latin; Latin-ASCII` | 27.0 % | 37 |
| `my-Latn-t-my` | `Any-Latin; Latin-ASCII` | 2.8 % | 634 |
| `ru-Latn-t-ru-m0-bgn` | `Russian-Latin/BGN` | 50.6 % | 81 |
| `ru-Latn-t-ru-m0-bgn` | `Russian-Latin/BGN; Latin-ASCII` | 50.6 % | 81 |
| `ru-Latn-t-ru-m0-bgn` | `Any-Latin; Latin-ASCII` | 37.0 % | 81 |
| `si-Latn-t-si` | `Any-Latin; Latin-ASCII` | 0.0 % | 766 |
| `sr-Latn-t-sr-m0-bgn` | `Serbian-Latin/BGN` | 73.7 % | 704 |
| `sr-Latn-t-sr-m0-bgn` | `Serbian-Latin/BGN; Latin-ASCII` | 96.7 % | 704 |
| `sr-Latn-t-sr-m0-bgn` | `Any-Latin; Latin-ASCII` | 54.3 % | 704 |
| `uk-Latn-t-uk-m0-bgn` | `Ukrainian-Latin/BGN` | 53.3 % | 703 |
| `uk-Latn-t-uk-m0-bgn` | `Ukrainian-Latin/BGN; Latin-ASCII` | 53.3 % | 703 |
| `uk-Latn-t-uk-m0-bgn` | `Any-Latin; Latin-ASCII` | 38.5 % | 703 |
| `und-Latn-t-und-beng` | `Bengali-Latin` | 0.4 % | 1367 |
| `und-Latn-t-und-beng` | `Bengali-Latin; Latin-ASCII` | 4.5 % | 1367 |
| `und-Latn-t-und-beng` | `Any-Latin; Latin-ASCII` | 0.7 % | 1367 |
| `und-Latn-t-und-deva` | `Any-Latin; Latin-ASCII` | 0.2 % | 980 |
| `und-Latn-t-und-ethi` | `Any-Latin; Latin-ASCII` | 6.2 % | 612 |
| `und-Latn-t-und-gujr` | `Any-Latin; Latin-ASCII` | 0.9 % | 1728 |
| `und-Latn-t-und-guru` | `Any-Latin; Latin-ASCII` | 0.0 % | 1715 |
| `und-Latn-t-und-hans` | `Han-Latin` | 0.0 % | 33 |
| `und-Latn-t-und-hans` | `Han-Latin; Latin-ASCII` | 0.0 % | 33 |
| `und-Latn-t-und-hans` | `Any-Latin; Latin-ASCII` | 6.1 % | 33 |
| `und-Latn-t-und-hant` | `Han-Latin` | 0.0 % | 33 |
| `und-Latn-t-und-hant` | `Han-Latin; Latin-ASCII` | 0.0 % | 33 |
| `und-Latn-t-und-hant` | `Any-Latin; Latin-ASCII` | 6.1 % | 33 |
| `und-Latn-t-und-knda` | `Any-Latin; Latin-ASCII` | 0.7 % | 1703 |
| `und-Latn-t-und-mlym` | `Any-Latin; Latin-ASCII` | 0.4 % | 1694 |
| `und-Latn-t-und-orya` | `Oriya-Latin` | 1.9 % | 1288 |
| `und-Latn-t-und-orya` | `Oriya-Latin; Latin-ASCII` | 3.7 % | 1288 |
| `und-Latn-t-und-orya` | `Any-Latin; Latin-ASCII` | 1.1 % | 1288 |
| `und-Latn-t-und-taml` | `Any-Latin; Latin-ASCII` | 0.3 % | 1692 |
| `und-Latn-t-und-telu` | `Any-Latin; Latin-ASCII` | 0.3 % | 1669 |
| `und-t-und-latn-d0-ascii` | `Latin-ASCII` | 33.3 % | 3 |
| `und-t-und-latn-d0-ascii` | `Any-Latin; Latin-ASCII` | 33.3 % | 3 |

Total:

| ID | Matches ICU | Words |
| --- | ---: | ---: |
| `<id>` | 26.8 % | 13672 |
| `<id>; Latin-ASCII` | 33.5 % | 13650 |
| `Any-Latin; Latin-ASCII` | 14.3 % | 28171 |
<!-- conformance-table:end -->
