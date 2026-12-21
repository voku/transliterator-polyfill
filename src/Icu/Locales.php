<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * Port of the part of ICU's resource bundle loading (uresbund.cpp) that
 * decides whether a transliterator spec opens a locale bundle of ICU's
 * transliterator data (which holds only root, el and en).
 *
 * A spec that opens one is a locale for the registry lookup ("sr_Latn"
 * reaches root through CLDR's parent locales, "en_US" reaches en); a spec
 * that only reaches root by giving up ("ru_Latn", "de") is not.
 *
 * @internal
 */
final class Locales
{
    private const BUNDLES = ['root' => true, 'el' => true, 'en' => true];

    /** @var array{defaultScript: array<string, string>, parent: array<string, string>, language3: array<string, string>}|null */
    private static $data;

    /** @var array<string, string|false> at most 1,000 specs: also those of invalid IDs */
    private static $cache = [];

    /**
     * The canonical locale name of $spec if it opens a bundle, else null.
     */
    public static function bundleLocale(string $spec): ?string
    {
        if (!isset(self::$cache[$spec])) {
            $name = self::canonicalName($spec);
            if (\count(self::$cache) >= 1000) {
                self::$cache = [];
            }
            self::$cache[$spec] = $name !== null && self::opensBundle($name) ? $name : false;
        }

        return self::$cache[$spec] === false ? null : self::$cache[$spec];
    }

    /**
     * uloc_getName() for the IDs a transliterator spec can hold.
     */
    public static function canonicalName(string $spec): ?string
    {
        $at = \strpos($spec, '@');
        if ($at !== false) {
            $spec = \substr($spec, 0, $at);
        }
        if ($spec === '' || \preg_match('/^[A-Za-z0-9_\-]+$/', $spec) !== 1) {
            return null;
        }
        $parts = \preg_split('/[_\-]/', $spec) ?: [];
        $language = self::language((string) \array_shift($parts));
        $script = '';
        $region = '';
        if ($parts !== [] && \preg_match('/^[A-Za-z]{4}$/', $parts[0]) === 1) {
            $script = \ucfirst(\strtolower((string) \array_shift($parts)));
        }
        if ($parts !== [] && \preg_match('/^(?:[A-Za-z]{2}|[0-9]{3})$/', $parts[0]) === 1) {
            $region = \strtoupper((string) \array_shift($parts));
        }
        $name = $language;
        if ($script !== '') {
            $name .= '_' . $script;
        }
        if ($region !== '') {
            $name .= '_' . $region;
        }
        if ($parts !== []) {
            $variants = \strtoupper(\implode('_', $parts));
            $name .= ($region === '' ? '__' : '_') . $variants;
        }

        return $name;
    }

    /**
     * ulocimp_getLanguage(): lowercase, "root" is empty, ISO 639-2 codes become 2-letter codes.
     */
    public static function language(string $language): string
    {
        $language = \strtolower($language);
        if ($language === 'root') {
            return '';
        }

        return self::data()['language3'][$language] ?? $language;
    }

    /**
     * findFirstExisting(): walk the parent chain until a bundle with real data is found.
     */
    private static function opensBundle(string $name): bool
    {
        $original = $name;
        for ($guard = 0; $guard < 16; ++$guard) {
            if (isset(self::BUNDLES[$name])) {
                return true;
            }
            $name = self::parent($name, $original);
            if ($name === null) {
                return false;
            }
            if ($name === '') {
                $name = 'und';
            }
        }

        return false;
    }

    /**
     * getParentLocaleID() for URES_OPEN_LOCALE_DEFAULT_ROOT; null when the chain ends.
     */
    private static function parent(string $name, string $original): ?string
    {
        [$language, $script, $region, $hasVariant] = self::split($name);
        if ($name === '' || \substr($name, -1) === '_' || $hasVariant) {
            $i = \strrpos($name, '_');

            return $i === false ? null : \substr($name, 0, $i);
        }
        $data = self::data();
        if (isset($data['parent'][$name])) {
            return $data['parent'][$name];
        }
        if ($script !== '' && $region !== '') {
            return $language . '_' . (self::defaultScript($language, $region) === $script ? $region : $script);
        }
        if ($region !== '') {
            $originalScript = self::split($original)[1];

            return $language . '_' . ($originalScript !== '' ? $originalScript : self::defaultScript($language, $region));
        }
        if ($script !== '') {
            return self::defaultScript($language, '') === $script ? $language : null;
        }

        return null;
    }

    /**
     * @return array{string, string, string, bool}
     */
    private static function split(string $name): array
    {
        $parts = \explode('_', $name);
        $language = (string) \array_shift($parts);
        $script = '';
        $region = '';
        if ($parts !== [] && \strlen($parts[0]) === 4) {
            $script = (string) \array_shift($parts);
        }
        if ($parts !== [] && $parts[0] !== '' && \strlen($parts[0]) <= 3) {
            $region = (string) \array_shift($parts);
        } elseif ($parts !== [] && $parts[0] === '') {
            \array_shift($parts);
        }

        return [$language, $script, $region, \implode('', $parts) !== ''];
    }

    private static function defaultScript(string $language, string $region): string
    {
        $table = self::data()['defaultScript'];
        if ($region !== '' && isset($table[$language . '_' . $region])) {
            return $table[$language . '_' . $region];
        }

        return $table[$language] ?? 'Latn';
    }

    /**
     * @return array{defaultScript: array<string, string>, parent: array<string, string>, language3: array<string, string>}
     */
    private static function data(): array
    {
        if (self::$data === null) {
            self::$data = require __DIR__ . '/../../resources/translit/locales.php';
        }

        return self::$data;
    }
}
