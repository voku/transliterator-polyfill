<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

use voku\helper\UTF8;

/**
 * Creates transliterators from IDs and rules: ICU's Transliterator::createInstance(), createFromRules(),
 * createBasicInstance() and TransliteratorRegistry, with ICU 74's rule data from resources/translit.
 *
 * @internal
 */
final class Registry
{
    /** @var array{rules: array<string, array{0: string, 1: 'alias', 2: string}|array{0: string, 1: 'file'|'internal', 2: string, 3: int}>, any: array<string, array{0: string, 1: string, 2: string}>, available: list<string>}|null */
    private static $data;

    /**
     * Entries found or built at run time, by lower-case ID: ICU caches these in its registry, too.
     *
     * @var array<string, array<string, mixed>>
     */
    private static $entries = [];

    /** Locale bundles of ICU's translit data that hold rules (only "el" in ICU 74). */
    private const LOCALE_RULES = ['el' => ['LATIN' => '::Greek-Latin/UNGEGN;']];

    /**
     * Transliterator::createInstance(): an ID like "[:Greek:] NFD; Greek-Latin; (Lower)".
     */
    public static function createInstance(string $id, int $dir): ?BaseTransliterator
    {
        $canonId = '';
        $list = null;
        $globalFilter = null;
        if (!IdParser::parseCompoundId($id, $dir, $canonId, $list, $globalFilter)) {
            return null;
        }

        $trans = [];
        foreach ($list as $single) {
            if ($single->basicId === '') {
                continue;
            }
            $t = self::createSingle($single);
            if ($t === null) {
                return null;
            }
            $trans[] = $t;
        }
        if ($trans === []) {
            $t = self::createBasicInstance('Any-Null', null);
            \assert($t !== null);
            $trans[] = $t;
        }

        if (\count($list) > 1 || \strpos($canonId, ';') !== false) {
            $t = new CompoundTransliterator($canonId, $trans);
        } else {
            $t = $trans[0];
            $t->id = $canonId;
        }
        if ($globalFilter !== null) {
            $t->filter = $globalFilter;
        }

        return $t;
    }

    /**
     * TransliteratorIDParser::SingleID::createInstance().
     */
    public static function createSingle(SingleId $single): ?BaseTransliterator
    {
        $t = self::createBasicInstance($single->basicId === '' ? 'Any-Null' : $single->basicId, $single->canonId);
        if ($t !== null && $single->filter !== '') {
            try {
                $t->filter = UnicodeSet::fromPattern($single->filter);
            } catch (\InvalidArgumentException $e) {
                // ICU ignores a filter it cannot parse here
            }
        }

        return $t;
    }

    /**
     * Transliterator::createFromRules().
     *
     * @throws RuleSyntaxException
     */
    public static function createFromRules(string $id, string $rules, int $dir): ?BaseTransliterator
    {
        $parser = self::parse($rules, $dir, true);

        $ids = $parser->idBlocks;
        $sets = $parser->ruleSets;
        if ($ids === [] && $sets === []) {
            return new NullTransliterator($id);
        }
        if ($ids === [] && \count($sets) === 1) {
            return new RuleBasedTransliterator($id, $sets[0]);
        }
        if (\count($ids) === 1 && $sets === []) {
            $t = $parser->compoundFilter !== null
                ? self::createInstance(self::setPattern($parser->compoundFilter) . ';' . $ids[0], IdParser::FORWARD)
                : self::createInstance($ids[0], IdParser::FORWARD);
            if ($t !== null) {
                $t->id = $id;
            }

            return $t;
        }

        $trans = [];
        $pass = 1;
        $limit = \max(\count($ids), \count($sets));
        for ($i = 0; $i < $limit; ++$i) {
            if (isset($ids[$i]) && $ids[$i] !== '') {
                $t = self::createInstance($ids[$i], IdParser::FORWARD);
                if ($t === null) {
                    return null;
                }
                if (!$t instanceof NullTransliterator) {
                    $trans[] = $t;
                }
            }
            if ($sets !== []) {
                $trans[] = new RuleBasedTransliterator('%Pass' . $pass++, \array_shift($sets));
            }
        }

        return new CompoundTransliterator($id, $trans, $parser->compoundFilter);
    }

    /**
     * The filter as a pattern ICU can read back; only used for a filtered alias in rules.
     */
    private static function setPattern(UnicodeSet $set): string
    {
        $out = '[';
        $ranges = $set->ranges();
        for ($i = 0, $n = \count($ranges); $i < $n; $i += 2) {
            $out .= \sprintf('\\U%08X', $ranges[$i]);
            if ($ranges[$i + 1] !== $ranges[$i]) {
                $out .= \sprintf('-\\U%08X', $ranges[$i + 1]);
            }
        }
        foreach ($set->strings() as $string) {
            $out .= '{';
            foreach (UTF8::codepoints($string) as $cp) {
                $out .= \sprintf('\\U%08X', $cp);
            }
            $out .= '}';
        }

        return $out . ']';
    }

    /**
     * @throws RuleSyntaxException
     */
    private static function parse(string $rules, int $dir, bool $checkMasking = false): RuleParser
    {
        $parser = new RuleParser(static function (SingleId $id): ?BaseTransliterator {
            return self::createSingle($id);
        });
        $parser->checkMasking = $checkMasking;
        $parser->parse($rules, $dir);

        return $parser;
    }

    /**
     * Transliterator::createBasicInstance(): one registered ID ("Greek-Latin/UNGEGN"), following aliases.
     */
    public static function createBasicInstance(string $id, ?string $canonId): ?BaseTransliterator
    {
        $entry = self::find($id);
        if ($entry === null) {
            return null;
        }
        $key = self::$lastKey;
        try {
            $t = self::instantiate($id, $entry, $key);
        } catch (RuleSyntaxException $e) {
            return null;
        }
        if ($t !== null && $canonId !== null) {
            $t->id = $canonId;
        }

        return $t;
    }

    /**
     * @param array<string, mixed> $entry
     *
     * @throws RuleSyntaxException
     */
    private static function instantiate(string $id, array $entry, string $key): ?BaseTransliterator
    {
        switch ($entry['type']) {
            case 'rules':
                // parse once, then remember what the rules turned out to be (ICU's reget())
                $parser = self::parse($entry['rules'], $entry['dir']);
                $ids = $parser->idBlocks;
                $sets = $parser->ruleSets;
                if ($ids === [] && $sets === []) {
                    $entry = ['type' => 'alias', 'id' => 'Any-Null', 'filter' => null];
                } elseif ($ids === [] && \count($sets) === 1) {
                    $entry = ['type' => 'ruleset', 'set' => $sets[0]];
                } elseif (\count($ids) === 1 && $sets === []) {
                    $entry = ['type' => 'alias', 'id' => $ids[0], 'filter' => $parser->compoundFilter];
                } else {
                    $blocks = [];
                    $limit = \max(\count($ids), \count($sets));
                    for ($i = 0; $i < $limit; ++$i) {
                        if (isset($ids[$i]) && $ids[$i] !== '') {
                            $blocks[] = $ids[$i];
                        }
                        if ($sets !== []) {
                            $blocks[] = \array_shift($sets);
                        }
                    }
                    $entry = ['type' => 'compound', 'blocks' => $blocks, 'filter' => $parser->compoundFilter];
                }
                self::$entries[$key] = $entry;

                return self::instantiate($id, $entry, $key);

            case 'ruleset':
                return new RuleBasedTransliterator($id, $entry['set']);

            case 'alias':
                $t = self::createInstance($entry['id'], IdParser::FORWARD);
                if ($t !== null && $entry['filter'] !== null) {
                    $t->filter = $entry['filter'];
                }

                return $t;

            case 'compound':
                $trans = [];
                $pass = 1;
                foreach ($entry['blocks'] as $block) {
                    if ($block instanceof RuleSet) {
                        $trans[] = new RuleBasedTransliterator('%Pass' . $pass++, $block);
                        continue;
                    }
                    $t = self::createInstance($block, IdParser::FORWARD);
                    if ($t === null) {
                        return null;
                    }
                    $trans[] = $t;
                }

                return new CompoundTransliterator($id, $trans, $entry['filter']);

            case 'builtin':
                return ($entry['make'])($id);
        }

        return null;
    }

    /** @var string the registry key of the entry find() returned last */
    private static $lastKey = '';

    /**
     * @return array{rules: array<string, array{0: string, 1: 'alias', 2: string}|array{0: string, 1: 'file'|'internal', 2: string, 3: int}>, any: array<string, array{0: string, 1: string, 2: string}>, available: list<string>}
     */
    private static function data(): array
    {
        if (self::$data === null) {
            self::$data = require __DIR__ . '/../../resources/translit/registry.php';
        }

        return self::$data;
    }

    /**
     * The entry registered under exactly this ID (case-insensitive).
     *
     * @return array<string, mixed>|null
     */
    private static function get(string $id): ?array
    {
        $key = \strtolower($id);
        if (isset(self::$entries[$key])) {
            self::$lastKey = $key;

            return self::$entries[$key];
        }
        $entry = self::builtin($key);
        if ($entry === null) {
            $data = self::data();
            if (isset($data['rules'][$key])) {
                $r = $data['rules'][$key];
                if ($r[1] === 'alias') {
                    $entry = ['type' => 'alias', 'id' => $r[2], 'filter' => null];
                } else {
                    $rules = \file_get_contents(__DIR__ . '/../../resources/translit/rules/' . $r[2] . '.txt');
                    if ($rules === false) {
                        return null;
                    }
                    $entry = ['type' => 'rules', 'rules' => $rules, 'dir' => $r[3]];
                }
            } elseif (isset($data['any'][$key])) {
                [$anyId, $target, $variant] = $data['any'][$key];
                $script = Scripts::getCode($target);
                $entry = ['type' => 'builtin', 'make' => static function (string $id) use ($anyId, $target, $variant, $script): BaseTransliterator {
                    return new AnyTransliterator($anyId, $target, $variant, $script);
                }];
            }
        }
        if ($entry === null) {
            return null;
        }
        self::$entries[$key] = $entry;
        self::$lastKey = $key;

        return $entry;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function builtin(string $key): ?array
    {
        $make = null;
        [$base, $variant] = \array_pad(\explode('/', $key, 2), 2, '');
        if ($base === 'any-hex' || $base === 'hex-any') {
            if (!\in_array($variant, ['', 'unicode', 'java', 'c', 'xml', 'xml10', 'perl'], true)) {
                return null;
            }
            $make = static function (string $id) use ($base, $variant): ?BaseTransliterator {
                return $base === 'any-hex' ? EscapeTransliterator::create($id, $variant) : UnescapeTransliterator::create($id, $variant);
            };

            return ['type' => 'builtin', 'make' => $make];
        }
        switch ($key) {
            case 'any-null':
                $make = static function (string $id): BaseTransliterator {
                    return new NullTransliterator($id);
                };
                break;
            case 'any-lower':
            case 'any-upper':
            case 'any-title':
                $mode = \substr($key, 4);
                $make = static function (string $id) use ($mode): BaseTransliterator {
                    return new CaseTransliterator($id, $mode);
                };
                break;
            case 'any-fcd':
            case 'any-fcc':
                $form = $key === 'any-fcd' ? NormalizationTransliterator::FCD : NormalizationTransliterator::FCC;
                $make = static function (string $id) use ($form): BaseTransliterator {
                    return new NormalizationTransliterator($id, $form);
                };
                break;
            case 'any-nfc':
            case 'any-nfd':
            case 'any-nfkc':
            case 'any-nfkd':
                $form = ['any-nfc' => \Normalizer::FORM_C, 'any-nfd' => \Normalizer::FORM_D, 'any-nfkc' => \Normalizer::FORM_KC, 'any-nfkd' => \Normalizer::FORM_KD][$key];
                $make = static function (string $id) use ($form): BaseTransliterator {
                    return new NormalizationTransliterator($id, $form);
                };
                break;
            case 'any-breakinternal':
                $make = static function (string $id): BaseTransliterator {
                    return new BreakTransliterator($id);
                };
                break;
            case 'any-name':
            case 'name-any':
                $make = static function (string $id) use ($key): BaseTransliterator {
                    return new NameTransliterator($id, $key === 'any-name');
                };
                break;
            case 'any-remove':
                $make = static function (string $id): BaseTransliterator {
                    return new RemoveTransliterator($id);
                };
                break;
        }

        return $make === null ? null : ['type' => 'builtin', 'make' => $make];
    }

    /**
     * TransliteratorRegistry::find(): the exact ID, then with the locale and script fallbacks of source and target.
     *
     * @return array<string, mixed>|null
     */
    private static function find(string $id): ?array
    {
        [$source, $target, $variant] = IdParser::idToStv($id);
        $src = new Spec($source);
        $trg = new Spec($target);

        $entry = self::get(IdParser::stvToId($source, $target, $variant));
        if ($entry !== null) {
            return $entry;
        }
        if ($variant !== '') {
            $entry = self::get(IdParser::stvToId($src->get(), $trg->get(), $variant))
                ?? self::findInStaticStore($src, $trg, $variant);
            if ($entry !== null) {
                return $entry;
            }
        }
        while (true) {
            $src->reset();
            while (true) {
                $entry = self::get(IdParser::stvToId($src->get(), $trg->get(), ''))
                    ?? self::findInStaticStore($src, $trg, '');
                if ($entry !== null) {
                    return $entry;
                }
                if (!$src->hasFallback()) {
                    break;
                }
                $src->next();
            }
            if (!$trg->hasFallback()) {
                break;
            }
            $trg->next();
        }

        return null;
    }

    /**
     * Rules in a locale bundle ("el" holds TransliterateLATIN: Greek-Latin/UNGEGN).
     *
     * @return array<string, mixed>|null
     */
    private static function findInStaticStore(Spec $src, Spec $trg, string $variant): ?array
    {
        $entry = null;
        if ($src->isLocale()) {
            $entry = self::findInBundle($src, $trg, $variant, IdParser::FORWARD);
        } elseif ($trg->isLocale()) {
            $entry = self::findInBundle($trg, $src, $variant, IdParser::REVERSE);
        }
        if ($entry !== null) {
            $key = \strtolower(IdParser::stvToId($src->getTop(), $trg->getTop(), $variant));
            self::$entries[$key] = $entry;
            self::$lastKey = $key;
        }

        return $entry;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function findInBundle(Spec $specToOpen, Spec $specToFind, string $variant, int $direction): ?array
    {
        // ICU 74's bundles have only "Transliterate<TARGET>" arrays, which a variant cannot select
        if ($variant !== '') {
            return null;
        }
        $rules = self::LOCALE_RULES[\strtolower($specToOpen->get())][\strtoupper($specToFind->get())] ?? null;
        if ($rules === null) {
            return null;
        }

        return ['type' => 'rules', 'rules' => $rules, 'dir' => $direction];
    }

    /** @var array<string, true>|null */
    private static $anyTargets;

    /**
     * Whether Any-<target> is one of ICU's AnyTransliterators, whose inverse is Any-Null.
     */
    public static function isAnyTarget(string $target): bool
    {
        if (self::$anyTargets === null) {
            self::$anyTargets = [];
            foreach (self::data()['any'] as [, $anyTarget]) {
                self::$anyTargets[\strtolower($anyTarget)] = true;
            }
        }

        return isset(self::$anyTargets[\strtolower($target)]);
    }

    /**
     * @return list<string>
     */
    public static function availableIds(): array
    {
        return self::data()['available'];
    }

}
