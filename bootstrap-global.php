<?php

/*
 * Opt-in: defines ext-intl's global transliterator API with this polyfill when ext-intl is missing.
 *
 *     require __DIR__ . '/vendor/autoload.php';
 *     require __DIR__ . '/vendor/voku/transliterator-polyfill/bootstrap-global.php';
 *
 * Composer does not load this file on its own: code that calls function_exists('transliterator_transliterate')
 * or class_exists('Transliterator') to find out whether ICU is there gets the polyfill only in projects that ask
 * for it. With ext-intl loaded the file does nothing, and it never replaces a function or class that exists.
 */

use Voku\Transliterator\Transliterator;
use Voku\Transliterator\TransliteratorPolyfill;

if (\extension_loaded('intl')) {
    return;
}

if (!\class_exists('Transliterator', false)) {
    \class_alias(Transliterator::class, 'Transliterator');
}

if (!\function_exists('transliterator_create')) {
    /**
     * @return Transliterator|null
     */
    function transliterator_create(string $id, int $direction = Transliterator::FORWARD)
    {
        return Transliterator::create($id, $direction);
    }
}

if (!\function_exists('transliterator_create_from_rules')) {
    /**
     * @return Transliterator|null
     */
    function transliterator_create_from_rules(string $rules, int $direction = Transliterator::FORWARD)
    {
        return Transliterator::createFromRules($rules, $direction);
    }
}

if (!\function_exists('transliterator_create_inverse')) {
    /**
     * @return Transliterator|null
     */
    function transliterator_create_inverse(Transliterator $transliterator)
    {
        return $transliterator->createInverse();
    }
}

if (!\function_exists('transliterator_list_ids')) {
    /**
     * @return list<string>
     */
    function transliterator_list_ids(): array
    {
        return Transliterator::listIDs();
    }
}

if (!\function_exists('transliterator_transliterate')) {
    /**
     * @param Transliterator|string $transliterator
     *
     * @return string|false
     */
    function transliterator_transliterate($transliterator, string $string, int $start = 0, int $end = -1)
    {
        return TransliteratorPolyfill::transliterate($transliterator, $string, $start, $end);
    }
}

if (!\function_exists('transliterator_get_error_code')) {
    /**
     * @return int
     */
    function transliterator_get_error_code(Transliterator $transliterator)
    {
        return $transliterator->getErrorCode();
    }
}

if (!\function_exists('transliterator_get_error_message')) {
    /**
     * @return string
     */
    function transliterator_get_error_message(Transliterator $transliterator)
    {
        return $transliterator->getErrorMessage();
    }
}

// symfony/polyfill-intl-icu defines these as well; whichever is loaded first wins
if (!\function_exists('intl_get_error_code')) {
    function intl_get_error_code(): int
    {
        return TransliteratorPolyfill::getErrorCode();
    }
}

if (!\function_exists('intl_get_error_message')) {
    function intl_get_error_message(): string
    {
        return TransliteratorPolyfill::getErrorMessage();
    }
}
