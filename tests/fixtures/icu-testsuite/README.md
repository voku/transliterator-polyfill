# ICU4C test vectors

`vectors.json` holds the test vectors of ICU4C's own transliterator tests (`icu4c/source/test/intltest/`:
`transtst.cpp`, `transapi.cpp`, `cpdtrtst.cpp`, `jamotest.cpp`): 915 cases of a transliterator ID or rule text
(`createFromRules()`), a direction, an input and the output the ICU test expects. Every vector gives exactly that
output with ext-intl and ICU 74.2; `IcuTestSuiteTest` checks this again when ICU 74 is installed.

`skipped.json` lists the ICU test cases that cannot be expressed with PHP's API (custom C++ transliterators,
registered IDs, `adoptFilter()`, incremental transliteration, `toRules()` checks).

`baseline.json` lists the vectors the polyfill does not pass yet; it only ever shrinks, as in
[../icu-conformance](../icu-conformance/README.md): run `php tests/tools/update-conformance-baseline.php` when
`IcuTestSuiteTest` reports newly passing vectors. The script refuses to add a vector that did not fail before. Only
for a new or replaced `vectors.json` (or regenerated CLDR word lists) run it with `--accept-new-failures`, then review
the diffs of both baselines: the flag applies to both, and a baseline entry is a vector's index in `vectors.json`.

`tests/tools/extract-icu-testsuite.py` is the extraction script (written per ICU test); its output was checked against
ext-intl before it became `vectors.json`. The ICU test sources are under the Unicode License v3, see
[../icu-conformance/LICENSE-CLDR](../icu-conformance/LICENSE-CLDR).
