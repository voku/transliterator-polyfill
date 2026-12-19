<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

use voku\helper\UTF8;

/**
 * Parses transliteration rules into ID blocks and rule sets (ICU's TransliteratorParser).
 *
 * The result mirrors ICU: $idBlocks[i] runs before $ruleSets[i]; a forward parse keeps the source order, a reverse parse
 * reverses it and swaps the sides of every rule.
 *
 * @internal
 */
final class RuleParser
{
    public const HALF_ENDERS = "=><\u{2190}\u{2192}\u{2194};";

    private const OPERATORS = "=><\u{2190}\u{2192}\u{2194}";

    /** @var RuleData */
    public $data;

    /** @var list<string> */
    public $idBlocks = [];

    /** @var list<RuleSet> */
    public $ruleSets = [];

    /** @var UnicodeSet|null */
    public $compoundFilter;

    /** @var int */
    private $direction;

    /** @var callable(SingleId): ?BaseTransliterator */
    private $functionFactory;

    /** @var RuleSet|null */
    private $curData;

    /** @var array<string, list<int>> */
    private $variableNames = [];

    /** @var int */
    private $variableNext = 0xF000;

    /** @var int */
    private $variableLimit = 0xF900;

    /** @var int|null */
    private $dotStandIn;

    /** @var array<int, int> per rule: segment number - 1 => stand-in */
    private $segmentStandins = [];

    /** @var array<int, StringMatcher> per rule: segment number - 1 => matcher */
    private $segmentObjects = [];

    /** @var string */
    private $undefinedVariableName = '';

    /**
     * ICU's UErrorCode while a rule is parsed: null for U_ZERO_ERROR, else the error name. ICU goes on parsing after
     * many errors, and a later error replaces an earlier one.
     *
     * @var string|null
     */
    private $statusCode;

    /** @var string */
    private $statusMessage = '';

    /**
     * The offset of the last syntaxError() (ICU's UParseError), NO_POSITION if there was none.
     *
     * @var int
     */
    private $errorOffset = RuleSyntaxException::NO_POSITION;

    /**
     * @param callable(SingleId): ?BaseTransliterator $functionFactory creates the transliterator of "&ID( )"
     */
    public function __construct(callable $functionFactory)
    {
        $this->functionFactory = $functionFactory;
        $this->data = new RuleData();
    }

    /**
     * @throws RuleSyntaxException
     */
    /**
     * Whether a rule that masks a later one is an error (ICU checks this; its own rule files pass).
     *
     * @var bool
     */
    public $checkMasking = false;

    /**
     * @throws RuleSyntaxException
     */
    public function parse(string $rules, int $direction): void
    {
        $this->direction = $direction;
        $rule = UTF8::str_split($rules);
        $limit = \count($rule);
        $pos = 0;
        $parsingIds = true;
        $ruleCount = 0;
        $compoundFilterOffset = -1;
        $idBlockResult = '';

        while ($pos < $limit) {
            $c = $rule[$pos++];
            if (Pattern::isWhitespace($c)) {
                continue;
            }
            if ($c === '#') {
                while ($pos < $limit && $rule[$pos] !== "\n") {
                    ++$pos;
                }
                ++$pos;
                continue;
            }
            if ($c === ';') {
                continue;
            }

            ++$ruleCount;
            --$pos;
            if ($pos + 3 <= $limit && $rule[$pos] === ':' && $rule[$pos + 1] === ':') {
                $pos += 2;
                while ($pos < $limit && Pattern::isWhitespace($rule[$pos])) {
                    ++$pos;
                }
                $p = $pos;
                if (!$parsingIds) {
                    if ($this->curData !== null) {
                        $this->addRuleSet($this->curData);
                        $this->curData = null;
                    }
                    $parsingIds = true;
                }

                $id = IdParser::parseSingleId($rule, $p, $direction === IdParser::FORWARD ? IdParser::FORWARD : IdParser::REVERSE);
                if ($id !== null && $p !== $pos && IdParser::parseChar($rule, $p, ';')) {
                    if ($direction === IdParser::FORWARD) {
                        $idBlockResult .= $id->canonId . ';';
                    } else {
                        $idBlockResult = $id->canonId . ';' . $idBlockResult;
                    }
                } else {
                    $withParens = -1;
                    $canon = null;
                    $f = IdParser::parseGlobalFilter($rule, $p, $direction, $withParens, $canon);
                    if ($f === null) {
                        throw new RuleSyntaxException('U_INVALID_ID', 'invalid ID', $pos);
                    }
                    if (IdParser::parseChar($rule, $p, ';') && (($direction === IdParser::FORWARD) === ($withParens === 0))) {
                        if ($this->compoundFilter !== null) {
                            throw new RuleSyntaxException('U_MULTIPLE_COMPOUND_FILTERS', 'more than one compound filter', $pos);
                        }
                        $this->compoundFilter = $f;
                        $compoundFilterOffset = $ruleCount;
                    }
                }
                $pos = $p;
            } else {
                if ($parsingIds) {
                    if ($direction === IdParser::FORWARD) {
                        $this->idBlocks[] = $idBlockResult;
                    } else {
                        \array_unshift($this->idBlocks, $idBlockResult);
                    }
                    $idBlockResult = '';
                    $parsingIds = false;
                    $this->curData = new RuleSet();
                }
                if ($this->resemblesPragma($rule, $pos, $limit)) {
                    try {
                        $pos = $this->parsePragma($rule, $pos, $limit);
                    } catch (RuleSyntaxException $e) {
                        throw $e->at($pos);
                    }
                } else {
                    $pos = $this->parseRule($rule, $pos, $limit);
                }
            }
        }

        if ($parsingIds && $idBlockResult !== '') {
            if ($direction === IdParser::FORWARD) {
                $this->idBlocks[] = $idBlockResult;
            } else {
                \array_unshift($this->idBlocks, $idBlockResult);
            }
        } elseif (!$parsingIds && $this->curData !== null) {
            $this->addRuleSet($this->curData);
        }

        if ($this->compoundFilter !== null) {
            if (($direction === IdParser::FORWARD && $compoundFilterOffset !== 1)
                || ($direction === IdParser::REVERSE && $compoundFilterOffset !== $ruleCount)) {
                throw new RuleSyntaxException('U_MISPLACED_COMPOUND_FILTER', 'misplaced compound filter', RuleSyntaxException::NO_POSITION);
            }
        }
        foreach ($this->ruleSets as $ruleSet) {
            $ruleSet->freeze($this->checkMasking);
        }
        if (\count($this->idBlocks) === 1 && $this->idBlocks[0] === '') {
            $this->idBlocks = [];
        }
    }

    private function addRuleSet(RuleSet $ruleSet): void
    {
        if ($this->direction === IdParser::FORWARD) {
            $this->ruleSets[] = $ruleSet;
        } else {
            \array_unshift($this->ruleSets, $ruleSet);
        }
    }

    /**
     * @param list<string> $rule
     */
    private function resemblesPragma(array $rule, int $pos, int $limit): bool
    {
        return $pos + 4 <= $limit && $rule[$pos] === 'u' && $rule[$pos + 1] === 's' && $rule[$pos + 2] === 'e'
            && Pattern::isWhitespace($rule[$pos + 3]);
    }

    /**
     * "use variable range 0xE000 0xEFFF;", "use maximum backup 1;", "use nfd rules;", "use nfc rules;" (the last
     * three are accepted and ignored, as by ICU).
     *
     * @param list<string> $rule
     */
    private function parsePragma(array $rule, int $pos, int $limit): int
    {
        $end = $pos;
        while ($end < $limit && $rule[$end] !== ';') {
            ++$end;
        }
        if ($end === $limit) {
            throw new RuleSyntaxException('U_MALFORMED_PRAGMA', 'malformed pragma');
        }
        $text = \preg_replace('/\s+/u', ' ', \trim(\implode('', \array_slice($rule, $pos + 4, $end - $pos - 4))));
        if (\preg_match('/^variable range (0x[0-9a-f]+|\d+) (0x[0-9a-f]+|\d+)$/i', (string) $text, $m) === 1) {
            $start = \intval($m[1], 0);
            $stop = \intval($m[2], 0);
            if ($start > $stop || $stop > 0xFFFF) {
                // setVariableRange() sets only the error code
                throw new RuleSyntaxException('U_MALFORMED_PRAGMA', 'malformed pragma', RuleSyntaxException::NO_POSITION);
            }
            $this->data->base = $start;
            if ($this->ruleSets === [] && $this->data->variables === []) {
                $this->variableNext = $start;
                $this->variableLimit = $stop + 1;
            }
        } elseif (\preg_match('/^(maximum backup (0x[0-9a-f]+|\d+)|nfd rules|nfc rules)$/i', (string) $text) !== 1) {
            throw new RuleSyntaxException('U_MALFORMED_PRAGMA', 'malformed pragma');
        }

        return $end + 1;
    }

    /**
     * @param list<string> $rule
     */
    private function parseRule(array $rule, int $pos, int $limit): int
    {
        try {
            return $this->doParseRule($rule, $pos, $limit);
        } catch (RuleSyntaxException $e) {
            throw $e->at($pos);
        }
    }

    /**
     * Clears what RuleHalf::parse() records about a rule through this parser.
     */
    private function beginRule(): void
    {
        $this->statusCode = null;
        $this->statusMessage = '';
        $this->errorOffset = RuleSyntaxException::NO_POSITION;
        $this->segmentStandins = [];
        $this->segmentObjects = [];
        $this->undefinedVariableName = '';
    }

    /**
     * @return array{0: string, 1: array<int, int>, 2: array<int, StringMatcher>} the undefined variable name, the
     *                                                                           segment stand-ins and the segments
     */
    private function ruleState(): array
    {
        return [$this->undefinedVariableName, $this->segmentStandins, $this->segmentObjects];
    }

    /**
     * @param list<string> $rule
     */
    private function doParseRule(array $rule, int $pos, int $limit): int
    {
        $this->beginRule();
        $left = new RuleHalf($this);
        $right = new RuleHalf($this);

        $pos = $left->parse($rule, $pos, $limit);
        $this->throwStatus();
        if ($pos === $limit) {
            throw new RuleSyntaxException('U_MISSING_OPERATOR', 'missing operator');
        }
        $op = $rule[--$pos];
        if (\strpos(self::OPERATORS, $op) === false) {
            throw new RuleSyntaxException('U_MISSING_OPERATOR', 'missing operator');
        }
        ++$pos;
        if ($op === '<' && $pos < $limit && $rule[$pos] === '>') {
            ++$pos;
            $op = '~';
        }
        if ($op === "\u{2192}") {
            $op = '>';
        } elseif ($op === "\u{2190}") {
            $op = '<';
        } elseif ($op === "\u{2194}") {
            $op = '~';
        }

        $pos = $right->parse($rule, $pos, $limit);
        $this->throwStatus();
        if ($pos < $limit) {
            if ($rule[--$pos] === ';') {
                ++$pos;
            } else {
                throw new RuleSyntaxException('U_UNQUOTED_SPECIAL', 'unquoted special character "' . $rule[$pos] . '"');
            }
        }
        // what the two halves recorded through this parser
        [$undefinedVariableName, $segmentStandins, $segmentObjects] = $this->ruleState();

        if ($op === '=') {
            if ($undefinedVariableName === '') {
                throw new RuleSyntaxException('U_BAD_VARIABLE_DEFINITION', 'bad variable definition');
            }
            if (\count($left->text) !== 1 || $left->text[0] !== $this->variableLimit) {
                throw new RuleSyntaxException('U_MALFORMED_VARIABLE_DEFINITION', 'malformed variable definition');
            }
            if ($left->anchorStart || $left->anchorEnd || $right->anchorStart || $right->anchorEnd) {
                throw new RuleSyntaxException('U_MALFORMED_VARIABLE_DEFINITION', 'malformed variable definition');
            }
            $this->variableNames[$undefinedVariableName] = $right->text;
            ++$this->variableLimit;

            return $pos;
        }

        if ($undefinedVariableName !== '') {
            throw new RuleSyntaxException('U_UNDEFINED_VARIABLE', 'undefined variable $' . $undefinedVariableName);
        }
        // ICU goes on after these errors, so a later one in this rule is the one it reports
        $pending = null;
        // ICU's segmentObjects vector grows to the highest segment defined, with null for a gap
        $segmentCount = $segmentObjects === [] ? 0 : \max(\array_keys($segmentObjects)) + 1;
        if (\count($segmentStandins) > $segmentCount) {
            $pending = new RuleSyntaxException('U_UNDEFINED_SEGMENT_REFERENCE', 'undefined segment reference');
        }
        for ($i = 0; $i < $segmentCount; ++$i) {
            if (!isset($segmentObjects[$i])) {
                $pending = new RuleSyntaxException('U_INTERNAL_TRANSLITERATOR_ERROR', 'undefined segment reference');
            }
        }

        if ($op !== '~' && (($this->direction === IdParser::FORWARD) !== ($op === '>'))) {
            if ($pending !== null) {
                throw $pending;
            }

            return $pos;
        }
        if ($this->direction === IdParser::REVERSE) {
            [$left, $right] = [$right, $left];
        }
        if ($op === '~') {
            $right->removeContext();
            $left->cursor = -1;
            $left->cursorOffset = 0;
        }
        if ($left->ante < 0) {
            $left->ante = 0;
        }
        if ($left->post < 0) {
            $left->post = \count($left->text);
        }
        if ($right->ante >= 0 || $right->post >= 0 || $left->cursor >= 0
            || ($right->cursorOffset !== 0 && $right->cursor < 0)
            || $right->anchorStart || $right->anchorEnd
            || !$left->isValidInput() || !$right->isValidOutput()
            || $left->ante > $left->post) {
            throw new RuleSyntaxException('U_MALFORMED_RULE', 'malformed rule');
        }
        if ($pending !== null) {
            throw $pending;
        }

        $segments = [];
        $count = $segmentObjects === [] ? 0 : \max(\array_keys($segmentObjects)) + 1;
        for ($i = 0; $i < $count; ++$i) {
            $segments[] = $segmentObjects[$i];
        }

        \assert($this->curData !== null);
        $this->curData->addRule(new Rule(
            $left->text,
            $left->ante,
            $left->post,
            $right->text,
            $right->cursor,
            $right->cursorOffset,
            $segments,
            $left->anchorStart,
            $left->anchorEnd,
            $this->data
        ));

        return $pos;
    }

    /**
     * ICU's syntaxError(): sets the status and the parse error offset; returns $pos, where the caller goes on.
     */
    public function syntaxError(string $code, string $message, int $pos): int
    {
        $this->statusCode = $code;
        $this->statusMessage = $message;
        $this->errorOffset = $pos;

        return $pos;
    }

    /**
     * Sets the status only, as ICU's helpers do; the parse error offset stays.
     */
    private function setStatus(string $code, string $message): void
    {
        $this->statusCode = $code;
        $this->statusMessage = $message;
    }

    /**
     * @throws RuleSyntaxException the error a rule half left in the status
     */
    private function throwStatus(): void
    {
        if ($this->statusCode !== null) {
            throw new RuleSyntaxException($this->statusCode, $this->statusMessage, $this->errorOffset);
        }
    }

    public function inVariableRange(int $ch): bool
    {
        return $ch >= $this->data->base && $ch < $this->variableLimit;
    }

    /**
     * The stand-in of the set at $pos, null if the set is malformed or the status is an error already (ICU's
     * UnicodeSet constructor returns at once then).
     *
     * @param list<string> $rule
     */
    public function parseSet(array $rule, int &$pos): ?int
    {
        if ($this->statusCode !== null) {
            return null;
        }
        try {
            $set = UnicodeSet::parse($rule, $pos, function (string $name) {
                return $this->variableAsSet($name);
            });
        } catch (\InvalidArgumentException $e) {
            // RuleSyntaxException included: ICU reports every malformed set as U_MALFORMED_SET
            return null;
        }
        $standIn = $this->generateStandInFor($set);

        return $this->statusCode === null ? $standIn : null;
    }

    /**
     * The value of "$name" inside a set: text of code points only, which ICU reads in the set as if it stood there
     * ("[$ka-$ha]" is a range), or else its code points and sets as one set.
     *
     * @return UnicodeSet|string|null
     */
    private function variableAsSet(string $name)
    {
        if (!isset($this->variableNames[$name])) {
            return null;
        }
        $text = '';
        foreach ($this->variableNames[$name] as $c) {
            if ($this->data->lookup($c) !== null) {
                $text = null;
                break;
            }
            $text .= Text::char($c);
        }
        if ($text !== null) {
            return $text;
        }
        $ranges = [];
        $strings = [];
        foreach ($this->variableNames[$name] as $c) {
            $m = $this->data->lookup($c);
            if ($m instanceof UnicodeSet) {
                $ranges = RangeSet::union($ranges, $m->ranges());
                $strings = \array_merge($strings, $m->strings());
            } elseif ($m === null) {
                $ranges = RangeSet::union($ranges, [$c, $c]);
            } else {
                throw new RuleSyntaxException('U_MALFORMED_SET', 'variable $' . $name . ' cannot be used in a set');
            }
        }

        return new UnicodeSet($ranges, $strings);
    }

    /**
     * A stand-in for a matcher or replacer; 0 (and nothing stored) when the status is an error, as in ICU.
     *
     * @param Matcher|Replacer $object
     */
    public function generateStandInFor($object): int
    {
        foreach ($this->data->variables as $i => $v) {
            if ($v === $object) {
                return $this->data->base + $i;
            }
        }
        if ($this->variableNext >= $this->variableLimit) {
            $this->setStatus('U_VARIABLE_RANGE_EXHAUSTED', 'variable range exhausted');

            return 0;
        }
        if ($this->statusCode !== null) {
            return 0;
        }
        $this->data->variables[] = $object;

        return $this->variableNext++;
    }

    public function getSegmentStandin(int $seg): int
    {
        $empty = $this->data->base - 1;
        while (\count($this->segmentStandins) < $seg) {
            $this->segmentStandins[] = $empty;
        }
        $c = $this->segmentStandins[$seg - 1];
        if ($c === $empty) {
            if ($this->variableNext >= $this->variableLimit) {
                $this->setStatus('U_VARIABLE_RANGE_EXHAUSTED', 'variable range exhausted');

                return 0;
            }
            $c = $this->variableNext++;
            $this->data->variables[] = null;
            $this->segmentStandins[$seg - 1] = $c;
        }

        return $c;
    }

    public function setSegmentObject(int $seg, StringMatcher $matcher): void
    {
        if ($this->statusCode !== null) {
            return;
        }
        $index = $this->getSegmentStandin($seg) - $this->data->base;
        if (isset($this->segmentObjects[$seg - 1]) || $this->data->variables[$index] !== null) {
            $this->setStatus('U_INTERNAL_TRANSLITERATOR_ERROR', 'internal error: segment defined twice');

            return;
        }
        $this->segmentObjects[$seg - 1] = $matcher;
        $this->data->variables[$index] = $matcher;
    }

    public function getDotStandIn(): int
    {
        if ($this->dotStandIn === null) {
            if ($this->statusCode !== null) {
                return 0;
            }
            $this->dotStandIn = $this->generateStandInFor(UnicodeSet::fromPattern('[^[:Zp:][:Zl:]\r\n$]'));
        }

        return $this->dotStandIn;
    }

    /**
     * Appends the value of $name; the first undefined name gets a placeholder (for "$name = ..."), another one
     * sets U_ILLEGAL_ARGUMENT_ERROR (without a parse error offset, as in ICU).
     *
     * @param list<int> $buf
     */
    public function appendVariableDef(string $name, array &$buf): void
    {
        if (isset($this->variableNames[$name])) {
            foreach ($this->variableNames[$name] as $c) {
                $buf[] = $c;
            }

            return;
        }
        if ($this->undefinedVariableName !== '') {
            $this->setStatus('U_ILLEGAL_ARGUMENT_ERROR', 'undefined variable $' . $name);

            return;
        }
        $this->undefinedVariableName = $name;
        if ($this->variableNext >= $this->variableLimit) {
            $this->setStatus('U_ILLEGAL_ARGUMENT_ERROR', 'variable range exhausted');

            return;
        }
        $buf[] = --$this->variableLimit;
    }

    public function isMatcher(int $c): bool
    {
        $i = $c - $this->data->base;
        if ($i >= 0 && $i < \count($this->data->variables)) {
            return $this->data->variables[$i] instanceof Matcher;
        }

        return true;
    }

    public function isReplacer(int $c): bool
    {
        $i = $c - $this->data->base;
        if ($i >= 0 && $i < \count($this->data->variables)) {
            return $this->data->variables[$i] instanceof Replacer;
        }

        return true;
    }

    public function createFunction(SingleId $id): ?BaseTransliterator
    {
        return ($this->functionFactory)($id);
    }
}
