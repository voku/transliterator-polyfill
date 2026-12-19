<?php

declare(strict_types=1);

/*
 * Records tests/fixtures/icu-properties/properties.json from ext-intl (ICU 74): every property and value ICU has
 * as a UnicodeSet pattern ([:name=value:]), plus the forms ICU reads specially (Age, Numeric_Value, Name, \N{...},
 * combining classes by number, whitespace, empty values) and ones it rejects; for each the number of code points
 * and a hash of the set as ICU resolves it, or null when ICU rejects it (see tests/IcuProperties.php).
 *
 *   php -d memory_limit=1G tests/tools/generate-icu-property-fixtures.php
 */

require __DIR__ . '/../../vendor/autoload.php';

use Voku\Transliterator\Tests\IcuProperties;

if (!\class_exists(\Transliterator::class) || (int) \INTL_ICU_VERSION !== 74) {
    \fwrite(\STDERR, "needs ext-intl with ICU 74\n");
    exit(1);
}

// a set as ICU resolves it: a filter that removes everything else, applied to every code point but the surrogates
$all = '';
for ($c = 0; $c <= 0x10FFFF; ++$c) {
    if ($c < 0xD800 || $c > 0xDFFF) {
        $all .= \IntlChar::chr($c);
    }
}

$patterns = [];
for ($p = \IntlChar::PROPERTY_BINARY_START; $p < \IntlChar::PROPERTY_BINARY_LIMIT; ++$p) {
    $name = \IntlChar::getPropertyName($p, \IntlChar::SHORT_PROPERTY_NAME) ?: \IntlChar::getPropertyName($p, \IntlChar::LONG_PROPERTY_NAME);
    if ($name !== false) {
        \array_push($patterns, "[:$name:]", "[:^$name:]", "[:$name=No:]", '\\p{' . $name . '}', '\\P{' . $name . '=f}');
    }
}
for ($p = \IntlChar::PROPERTY_INT_START; $p < 0x1100; ++$p) {
    $name = \IntlChar::getPropertyName($p, \IntlChar::SHORT_PROPERTY_NAME);
    if ($name === false) {
        continue;
    }
    for ($value = \IntlChar::getIntPropertyMinValue($p); $value <= \IntlChar::getIntPropertyMaxValue($p); ++$value) {
        $valueName = $p === \IntlChar::PROPERTY_GENERAL_CATEGORY
            ? \IntlChar::getPropertyValueName(\IntlChar::PROPERTY_GENERAL_CATEGORY_MASK, 1 << $value, \IntlChar::SHORT_PROPERTY_NAME)
            : (\IntlChar::getPropertyValueName($p, $value, \IntlChar::SHORT_PROPERTY_NAME) ?: \IntlChar::getPropertyValueName($p, $value, \IntlChar::LONG_PROPERTY_NAME));
        if ($valueName !== false) {
            $patterns[] = "[:$name=$valueName:]";
        }
    }
    \array_push($patterns, "[:$name:]", "[:$name=:]", "[:$name=bogus:]");
}
foreach (['L', 'LC', 'M', 'N', 'P', 'S', 'Z', 'C', 'Letter', 'Greek', 'Latn', 'Any', 'ASCII', 'Assigned', 'bogus'] as $value) {
    \array_push($patterns, "[:$value:]", '\\p{' . $value . '}');
}
foreach (['0', '230', '230.0', '2.3e2', '0xE6', ' 230', '230 ', '256', '-1', '1.5', '255', 'nan', 'Above', 'above', 'ATAR'] as $value) {
    \array_push($patterns, "[:ccc=$value:]", "[:lccc=$value:]", "[:tccc=$value:]");
}
$versions = ['1.1', '2.0', '2.1', '3.0', '3.1', '3.2', '4.0', '4.1', '5.0', '5.1', '5.2', '6.0', '6.1', '6.2', '6.3', '7.0', '8.0', '9.0', '10.0', '11.0', '12.0', '12.1', '13.0', '14.0', '15.0', '15.1', '16.0'];
foreach (\array_merge($versions, ['3', '2.1.9', ' 3.2', '3.2 ', '3 .2', '3. 2', '3.2a', 'V3_2', 'x', 'unassigned', '1.1.0.0.0', '300', '-1', '99999999999999999999999', '3.2.0.0', '0.0', '0.1', '']) as $value) {
    $patterns[] = "[:Age=$value:]";
}
foreach (['0', '1', '5', '10', '1/2', '0.5', ' 0.5', '0.5 ', '.5', '5e-1', '0x1p-1', '0x.8', '0x', '0x8p-4', 'nan', 'inf', '-inf', '-123456789', '1e9', '1E12', '+0.5', '-0.5', '-1', '0.3333333333333333', '0.333', '1e', 'e1', '.', 'abc', '10000', '1000000000000', '0.25', '40', '90', '-0', '00.5', '0x0', ''] as $value) {
    $patterns[] = "[:nv=$value:]";
}
for ($value = 0; $value <= \IntlChar::getIntPropertyMaxValue(\IntlChar::PROPERTY_SCRIPT); ++$value) {
    $valueName = \IntlChar::getPropertyValueName(\IntlChar::PROPERTY_SCRIPT, $value, \IntlChar::SHORT_PROPERTY_NAME);
    if ($valueName !== false) {
        $patterns[] = "[:scx=$valueName:]";
    }
}
\array_push($patterns, '[:Script_Extensions=Latin:]', '[:scx=bogus:]');
foreach (['LATIN SMALL LETTER A', 'latin small letter a', '  latin  small letter a  ', "latin\tsmall letter a", '<control-0007>', '<control-0041>', 'CJK UNIFIED IDEOGRAPH-4E00', 'hangul syllable gag', 'BOGUS', 'SPACE', 'NULL', 'LINE FEED', ''] as $value) {
    \array_push($patterns, "[:na=$value:]", "[:Name=$value:]", '\\N{' . $value . '}');
}
\array_push(
    $patterns,
    '[: ^Latn:]', '\\p {Latn}', '\\p{^Latn}', '[:sc≠Latn:]', '[:Latn=:]', '[: Latn :]', '[:sc= Latn:]', '[:sc=Latn :]',
    '[:gc= :]', '[:ahex= t :]', '[:Name_Alias=x:]', '[:na1=x:]', '[:bmg=x:]', '[:cf=x:]', '[:InCB=Linker:]'
);

$sets = [];
foreach ($patterns as $pattern) {
    $filter = \Transliterator::create('[^' . $pattern . '] Any-Remove');
    if ($filter === null) {
        $sets[$pattern] = null;
        continue;
    }
    $ranges = [];
    foreach (\preg_split('//u', (string) $filter->transliterate($all), -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
        $c = (int) \IntlChar::ord($char);
        $n = \count($ranges);
        if ($n > 0 && $ranges[$n - 1] === $c - 1) {
            $ranges[$n - 1] = $c;
        } else {
            $ranges[] = $c;
            $ranges[] = $c;
        }
    }
    $sets[$pattern] = IcuProperties::describe($ranges);
}

$lines = [];
foreach ($sets as $pattern => $set) {
    $lines[] = '    ' . \json_encode((string) $pattern, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE) . ': ' . \json_encode($set, \JSON_UNESCAPED_SLASHES);
}
\file_put_contents(
    IcuProperties::DIR . '/properties.json',
    "{\n  \"_comment\": " . \json_encode('Generated by tests/tools/generate-icu-property-fixtures.php with PHP ' . \PHP_VERSION . ', ICU ' . \INTL_ICU_VERSION . ', see tests/IcuProperties.php.', \JSON_UNESCAPED_SLASHES) . ",\n  \"sets\": {\n" . \implode(",\n", $lines) . "\n  }\n}\n"
);
\printf("%d patterns, %d rejected by ICU\n", \count($sets), \count(\array_filter($sets, 'is_null')));
