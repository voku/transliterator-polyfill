# ICU rule error fixtures

`IcuRuleErrorTest` checks that `Transliterator::createFromRules()` rejects the rule texts ICU rejects, with ICU's
error: the same error code, parse error offset and context in the message.

`rule-errors.json` holds 3,000 rule texts, each made of 1 to 9 random pieces of rule syntax (letters, operators,
segments, quantifiers, anchors, cursors, variables and their definitions, sets, quotes, escapes, function calls,
`::` IDs, `use variable range`, characters outside the BMP), and what ext-intl (ICU 74.2) gave for it: the error
message, or `null` when ICU accepted the rules. 2,846 of them are malformed.

Several errors in one rule text check how the parser goes on: ICU keeps parsing after some errors (an illegal
character, a nested segment or function call whose error it does not look at) and reports the last error it sets,
at the start of the rule or section it was parsing.

## Regenerating the fixtures

Needs ext-intl with ICU 74:

```bash
php tests/tools/generate-icu-rule-error-fixtures.php
```

ICU 74 crashes on a few malformed rules (a segment reference in a function call without a segment, for example);
each batch of rule texts runs in a process of its own, and a rule text that crashes it is left out (none of
these 3,000).
