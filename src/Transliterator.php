<?php

declare(strict_types=1);

namespace Voku\Transliterator;

use Voku\Transliterator\Icu\BaseTransliterator;
use Voku\Transliterator\Icu\IntlError;
use Voku\Transliterator\Icu\Registry;
use Voku\Transliterator\Icu\RuleSyntaxException;
use Voku\Transliterator\Icu\Text;

/**
 * Polyfill of ext-intl's \Transliterator: ICU's transliteration engine and ICU 74's rules, in plain PHP.
 *
 * As in ext-intl, create(), createFromRules() and createInverse() return null on failure without a warning;
 * getErrorCode() / getErrorMessage() and TransliteratorPolyfill::getErrorCode() / getErrorMessage() (for
 * intl_get_error_code() / intl_get_error_message()) say why.
 */
final class Transliterator
{
    public const FORWARD = 0;
    public const REVERSE = 1;

    /**
     * The transliterator's ID, as ICU names it (like \Transliterator::$id).
     *
     * @var string
     */
    public $id;

    /**
     * @var BaseTransliterator
     */
    private $transliterator;

    /**
     * @var IntlError
     */
    private $error;

    private function __construct(BaseTransliterator $transliterator, string $id)
    {
        $this->transliterator = $transliterator;
        $this->id = $id;
        $this->error = new IntlError();
    }

    public function __clone()
    {
        $this->error = new IntlError();
    }

    /**
     * Creates a transliterator from an ID like "Any-Latin; Latin-ASCII" or "[:Greek:] Greek-Latin/UNGEGN; Lower".
     *
     * @return self|null null for an ID that ICU does not know
     */
    public static function create(string $id, int $direction = self::FORWARD)
    {
        $error = TransliteratorPolyfill::lastError();
        $error->reset();
        if (!self::checkDirection($direction, 'create', $error)) {
            return null;
        }
        if (!TransliteratorId::isValidUtf8($id)) {
            $error->set('U_INVALID_CHAR_FOUND', 'String conversion of id to UTF-16 failed');

            return null;
        }

        $t = Registry::createInstance($id, $direction);
        if ($t === null) {
            $error->set('U_INVALID_ID', 'transliterator_create: unable to open ICU transliterator with id "' . $id . '"');

            return null;
        }

        return new self($t, $t->id);
    }

    /**
     * Creates a transliterator from ICU transliteration rules, like "a > b; ::Upper;".
     *
     * @return self|null null for rules that ICU rejects
     */
    public static function createFromRules(string $rules, int $direction = self::FORWARD)
    {
        $error = TransliteratorPolyfill::lastError();
        $error->reset();
        if (!self::checkDirection($direction, 'createFromRules', $error)) {
            return null;
        }
        if (!TransliteratorId::isValidUtf8($rules)) {
            $error->set('U_INVALID_CHAR_FOUND', 'String conversion of rules to UTF-16 failed');

            return null;
        }

        $prefix = 'transliterator_create_from_rules: unable to create ICU transliterator from rules (';
        try {
            $t = Registry::createFromRules('RulesTransPHP', $rules, $direction);
        } catch (RuleSyntaxException $e) {
            $error->set($e->icuCode, $prefix . IntlError::parseError($e, $rules) . ')');

            return null;
        }
        if ($t === null) {
            // an ::ID that does not exist
            $error->set('U_INVALID_ID', $prefix . 'no parse error)');

            return null;
        }

        return new self($t, 'RulesTransPHP');
    }

    /**
     * The inverse transliterator, as ICU creates it from this one's ID in the reverse direction.
     *
     * @return self|null
     */
    public function createInverse()
    {
        $error = TransliteratorPolyfill::lastError();
        $error->reset();
        $this->error->reset();
        $t = Registry::createInstance($this->id, self::REVERSE);
        if ($t === null) {
            $error->set('U_INVALID_ID', 'transliterator_create_inverse: could not create inverse ICU transliterator');

            return null;
        }

        return new self($t, $t->id);
    }

    /**
     * Transliterates $string; $start and $end are UTF-16 code unit offsets, as in ext-intl ($end -1: to the end).
     *
     * @return string|false
     */
    public function transliterate(string $string, int $start = 0, int $end = -1)
    {
        return TransliteratorPolyfill::run($this, $string, $start, $end, true);
    }

    public function getId(): string
    {
        return $this->id;
    }

    /**
     * The ICU error code of the last call on this transliterator (0: none), like \Transliterator::getErrorCode().
     *
     * @return int
     */
    public function getErrorCode()
    {
        // ext-intl resets intl_get_error_code() at the start of each method
        TransliteratorPolyfill::lastError()->reset();

        return $this->error->code;
    }

    /**
     * The error message of the last call on this transliterator, like \Transliterator::getErrorMessage().
     *
     * @return string
     */
    public function getErrorMessage()
    {
        TransliteratorPolyfill::lastError()->reset();

        return $this->error->getMessage();
    }

    /**
     * The IDs ICU 74 lists as available.
     *
     * @return list<string>
     */
    public static function listIDs(): array
    {
        TransliteratorPolyfill::lastError()->reset();

        return Registry::availableIds();
    }

    /**
     * @internal
     */
    public function error(): IntlError
    {
        return $this->error;
    }

    /**
     * @internal
     */
    public function transliterateText(Text $text, int $start, int $limit): void
    {
        $this->transliterator->transliterateRange($text, $start, $limit);
    }

    /**
     * PHP 8 throws a ValueError for another direction, PHP 7 returned null with U_ILLEGAL_ARGUMENT_ERROR.
     *
     * @param string $method "create" or "createFromRules"
     */
    private static function checkDirection(int $direction, string $method, IntlError $error): bool
    {
        if ($direction === self::FORWARD || $direction === self::REVERSE) {
            return true;
        }
        if (\PHP_VERSION_ID >= 80000) {
            throw new \ValueError(
                'Transliterator::' . $method . '(): Argument #2 ($direction) must be either Transliterator::FORWARD or Transliterator::REVERSE'
            );
        }
        $error->set(
            'U_ILLEGAL_ARGUMENT_ERROR',
            ($method === 'create' ? 'transliterator_create' : 'transliterator_create_from_rules') . ': invalid direction'
        );

        return false;
    }
}
