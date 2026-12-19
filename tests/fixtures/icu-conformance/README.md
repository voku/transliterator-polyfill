# ICU conformance fixtures

`IcuConformanceTest` compares the polyfill with ext-intl (ICU) on the test words that
[Unicode CLDR](https://github.com/unicode-org/cldr) keeps for its transliteration rules
(`common/testData/transforms/`). ICU's transliterators are built from these CLDR rules, so the words are the
upstream test suite for the IDs this package supports. All of CLDR's word lists are here, one per test file.

- `suites/<name>.tsv`: one CLDR word list. The header names the CLDR file and commit and the ICU version; then one
  line per word: the word, followed by ICU's output for each ID in the `# columns:` line:
  - `<id>`, the ID the CLDR file tests, e.g. `Greek-Latin/BGN` or `es-fa`: ICU registers each CLDR transform also
    under the name of its test file (`el-Latn-t-el-m0-bgn`), `tests/tools/import-cldr-fixtures.php` takes the ID
    from that alias;
  - for an `<id>` that writes Latin, also `<id>; Latin-ASCII`, the same as ASCII, and `Any-Latin; Latin-ASCII`, the
    ID most code uses to get ASCII;
  - for the few test files ICU 74 has no ID for, only `Any-Latin; Latin-ASCII`.
- `baseline.json`: per word list and ID, the lines where the polyfill does not give ICU's output yet.
- `LICENSE-CLDR`: the CLDR words are under the Unicode License v3.

The test fails when a word that matched ICU stops matching (a regression), and when a word in the baseline starts
matching: then run `php tests/tools/update-conformance-baseline.php`, which rewrites `baseline.json` and the table
below, and commit both. So the baseline only ever shrinks.

## Working on the polyfill

1. Pick a row of the progress table below, e.g. `el-Latn-t-el-m0-bgn` / `Greek-Latin/BGN`.
2. Its lines in `baseline.json` are the words to fix; `suites/el-Latn-t-el-m0-bgn.tsv` has ICU's output for them.
3. Change the polyfill, run the tests, then `php tests/tools/update-conformance-baseline.php`.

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
Every word list gives ICU's output for every ID (290 word lists).

Total:

| ID | Word lists | Matches ICU | Words |
| --- | ---: | ---: | ---: |
| `<id>` | 284 | 100.0 % | 279613 |
| `<id>; Latin-ASCII` | 44 | 100.0 % | 48166 |
| `Any-Latin; Latin-ASCII` | 52 | 100.0 % | 64851 |
<!-- conformance-table:end -->
