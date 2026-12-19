<?php

declare(strict_types=1);

/*
 * Checks bootstrap-global.php in a process of its own (it defines global names): without ext-intl it has to give
 * ext-intl's global transliterator API, with ext-intl it has to leave ext-intl's in place.
 *
 * Exit code 0 and one line "OK: ..." on success, 1 and the failed checks on stderr otherwise.
 */

require __DIR__ . '/../../vendor/autoload.php';

$intl = \extension_loaded('intl');

require __DIR__ . '/../../bootstrap-global.php';
// a second include must not fail
require __DIR__ . '/../../bootstrap-global.php';

$failures = [];
$check = static function (string $name, bool $ok) use (&$failures): void {
    if (!$ok) {
        $failures[] = $name;
    }
};

$functions = [
    'transliterator_create',
    'transliterator_create_from_rules',
    'transliterator_create_inverse',
    'transliterator_list_ids',
    'transliterator_transliterate',
    'transliterator_get_error_code',
    'transliterator_get_error_message',
    'intl_get_error_code',
    'intl_get_error_message',
];

if ($intl) {
    $check('\Transliterator is ext-intl\'s', (new \ReflectionClass('Transliterator'))->isInternal());
    foreach ($functions as $function) {
        $check($function . '() is ext-intl\'s', (new \ReflectionFunction($function))->isInternal());
    }
} else {
    $check('\Transliterator is the polyfill', \class_exists('Transliterator', false)
        && (new \ReflectionClass('Transliterator'))->getName() === \Voku\Transliterator\Transliterator::class);
    foreach ($functions as $function) {
        $check($function . '() exists', \function_exists($function));
    }

    $check('transliterator_transliterate() with an ID',
        transliterator_transliterate('Any-Latin; Latin-ASCII', 'Ελληνικά, Привет') === 'Ellenika, Privet');
    $check('transliterator_transliterate() with offsets',
        transliterator_transliterate('Any-Upper', 'abcd', 1, 3) === 'aBCd');

    $t = transliterator_create('Latin-ASCII');
    $check('transliterator_create()', $t instanceof \Transliterator && $t->transliterate('café') === 'cafe');
    $check('transliterator_transliterate() with a \Transliterator',
        $t !== null && transliterator_transliterate($t, 'Ærøskøbing') === 'AEroskobing');
    $check('transliterator_get_error_code() after success', $t !== null && transliterator_get_error_code($t) === 0);
    $check('transliterator_get_error_message() after success',
        $t !== null && transliterator_get_error_message($t) === 'U_ZERO_ERROR');

    $upper = \Transliterator::create('Any-Upper');
    $check('\Transliterator::create()', $upper !== null && $upper->transliterate('straße') === 'STRASSE');
    $check('\Transliterator::REVERSE', \Transliterator::REVERSE === 1);

    $check('transliterator_create() with an unknown ID', transliterator_create('Foo-Bar') === null);
    $check('intl_get_error_code() after an unknown ID', intl_get_error_code() === 65569);
    $check('intl_get_error_message() after an unknown ID',
        \strpos(intl_get_error_message(), 'U_INVALID_ID') !== false);

    $rules = transliterator_create_from_rules('a > b; b > c;');
    $check('transliterator_create_from_rules()', $rules !== null && $rules->transliterate('ab') === 'bc');
    $check('transliterator_create_from_rules() with bad rules',
        transliterator_create_from_rules('a > b > c;') === null && intl_get_error_code() !== 0);

    $latinCyrillic = transliterator_create('Latin-Cyrillic');
    $inverse = $latinCyrillic !== null ? transliterator_create_inverse($latinCyrillic) : null;
    $check('transliterator_create_inverse()', $inverse !== null && $inverse->id === 'Cyrillic-Latin');

    $check('transliterator_list_ids()', \in_array('Latin-ASCII', transliterator_list_ids(), true));
}

if ($failures !== []) {
    \fwrite(\STDERR, 'Failed: ' . \implode('; ', $failures) . "\n");
    exit(1);
}

echo $intl ? "OK: ext-intl's API is unchanged\n" : "OK: the global API is the polyfill's\n";
