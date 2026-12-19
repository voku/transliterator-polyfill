# ICU round-trip fixtures

`IcuRoundTripTest` runs ICU4C's round-trip tests
([`transrt.cpp`](https://github.com/unicode-org/icu/blob/release-74-2/icu4c/source/test/intltest/transrt.cpp),
ICU 74.2) through the polyfill and compares every result with ICU's.

- `tests.json`: the 92 tests of `transrt.cpp`: the ID, the source and target sets as written there and the density
  of the sample (`Latin-Hangul` 1, `Latin-Greek`, `Latin-Devanagari` and the Indic-Indic tests 50, the others 100).
  The Indic-Indic tests limit their sets to `[:Age=4.1:]`, as `transrt.cpp` does.
- `roundtrip.json`: for each test, the code points of the source and target sets as ICU resolves them, the number
  of strings and a SHA-256 hash of ICU's results.

For each test, every code point of the source set and every pair of a sample of it (as ICU's `abbreviateSet()`
takes it: of each range its first density / number of ranges + 1 code points) goes through the ID, and the result
through its inverse; the target set the same way through the inverse and back. `transrt.cpp` checks properties of
these results (all target characters, the round trip gives the source); ICU passes those, so a polyfill that gives
ICU's results passes them as well. The test also checks that the polyfill resolves the source and target sets to
ICU's code points.

## Regenerating the fixtures

Needs ext-intl with ICU 74:

```bash
php -d memory_limit=1G tests/tools/generate-icu-roundtrip-fixtures.php
```
