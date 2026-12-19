# ICU Unicode property fixtures

`IcuPropertiesTest` checks that the polyfill's UnicodeSet gives every Unicode property set the code points ICU 74
gives it.

`properties.json` maps each pattern to the number of code points and a SHA-256 hash of the set as ICU resolves it,
or to `null` when ICU rejects the pattern. The patterns are:

- every binary property (`[:Alpha:]`, `[:^Alpha:]`, `[:Alpha=No:]`, `\p{Alpha}`, `\P{Alpha=f}`);
- every value of every enumerated property (`[:bc=AL:]` ... `[:vo=Tr:]`), each property without and with an empty
  or unknown value;
- General_Category groups, scripts and `Any` / `ASCII` / `Assigned` on their own;
- combining classes by number (`[:ccc=230:]`, `[:ccc=2.3e2:]`, `[:ccc=256:]`, ...);
- `[:Age=V:]` for every Unicode version and the forms ICU's `u_versionFromString()` reads (`3`, `3.2a`, `V3_2`, ...);
- `[:nv=V:]` with the forms C's `strtod()` reads (`0.5`, `.5`, `5e-1`, `0x1p-1`, `inf`, `-123456789`, ...);
- `[:scx=X:]` for every script;
- `[:na=...:]`, `[:Name=...:]` and `\N{...}` with character names, also in lower case, with extra spaces and
  invalid;
- forms ICU rejects or reads specially (`\p{^Latn}`, `[:sc≠Latn:]`, `[: ^Latn:]`, `\p {Latn}`, `[:Latn=:]`,
  string properties).

The sets are read through a transliterator filter (`[^pattern] Any-Remove`) over every code point, so they leave out
the surrogates.

## Regenerating the fixtures

Needs ext-intl with ICU 74:

```bash
php -d memory_limit=1G tests/tools/generate-icu-property-fixtures.php
```
