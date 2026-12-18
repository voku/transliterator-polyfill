<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * A source or target of an ID with its fallbacks: locale "el_GR" -> "el" -> script "Greek" (ICU's TransliteratorSpec).
 *
 * @internal
 */
final class Spec
{
    /** @var string */
    private $top;

    /** @var string */
    private $spec = '';

    /** @var string */
    private $nextSpec = '';

    /** @var string */
    private $scriptName = '';

    /** @var bool */
    private $isSpecLocale = false;

    /** @var bool */
    private $isNextLocale = false;

    /** @var bool */
    private $hasBundle;

    public function __construct(string $spec)
    {
        $this->top = $spec;
        $locale = Locales::bundleLocale($spec);
        $this->hasBundle = $locale !== null;
        $code = Scripts::getCode($spec);
        if ($code !== null) {
            $this->scriptName = Scripts::getName($code);
        }
        if ($this->hasBundle) {
            $this->top = (string) $locale;
        } elseif ($this->scriptName !== '') {
            $this->top = $this->scriptName;
        }
        $this->reset();
    }

    /**
     * "EL-gr" -> "el_GR", as ICU's Locale names it.
     */

    public function reset(): void
    {
        if ($this->spec !== $this->top) {
            $this->spec = $this->top;
            $this->isSpecLocale = $this->hasBundle;
            $this->setupNext();
        }
    }

    private function setupNext(): void
    {
        $this->isNextLocale = false;
        if ($this->isSpecLocale) {
            $i = \strrpos($this->spec, '_');
            if ($i !== false && $i > 0) {
                $this->nextSpec = \substr($this->spec, 0, $i);
                $this->isNextLocale = true;
            } else {
                $this->nextSpec = $this->scriptName;
            }
        } else {
            $this->nextSpec = '';
        }
    }

    public function hasFallback(): bool
    {
        return $this->nextSpec !== '';
    }

    public function next(): string
    {
        $this->spec = $this->nextSpec;
        $this->isSpecLocale = $this->isNextLocale;
        $this->setupNext();

        return $this->spec;
    }

    public function get(): string
    {
        return $this->spec;
    }

    public function getTop(): string
    {
        return $this->top;
    }

    public function isLocale(): bool
    {
        return $this->isSpecLocale;
    }
}
