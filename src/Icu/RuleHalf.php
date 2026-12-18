<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

use voku\helper\UTF8;

/**
 * One side of a rule while it is parsed (ICU's RuleHalf in rbt_pars.cpp).
 *
 * @internal
 */
final class RuleHalf
{
    /** @var list<int> */
    public $text = [];

    /** @var int */
    public $cursor = -1;

    /** @var int */
    public $ante = -1;

    /** @var int */
    public $post = -1;

    /** @var int */
    public $cursorOffset = 0;

    /** @var int */
    private $cursorOffsetPos = 0;

    /** @var bool */
    public $anchorStart = false;

    /** @var bool */
    public $anchorEnd = false;

    /** @var int */
    private $nextSegmentNumber = 1;

    /** @var RuleParser */
    private $parser;

    public function __construct(RuleParser $parser)
    {
        $this->parser = $parser;
    }

    /**
     * @param list<string> $rule
     */
    public function parse(array $rule, int $pos, int $limit): int
    {
        $start = $pos;
        $this->text = [];
        $pos = $this->parseSection($rule, $pos, $limit, $this->text, ')', false);
        if ($this->cursorOffset > 0 && $this->cursor !== $this->cursorOffsetPos) {
            throw new RuleSyntaxException('U_MISPLACED_CURSOR_OFFSET', 'misplaced cursor offset', $start);
        }

        return $pos;
    }

    /**
     * Parses up to an operator, ";" or (in a segment) ")", appending code points and stand-ins to $buf.
     *
     * @param list<string> $rule
     * @param list<int>    $buf
     */
    private function parseSection(array $rule, int $pos, int $limit, array &$buf, string $illegal, bool $isSegment): int
    {
        try {
            return $this->doParseSection($rule, $pos, $limit, $buf, $illegal, $isSegment);
        } catch (RuleSyntaxException $e) {
            // ICU reports errors at the start of the innermost section
            throw $e->at($pos);
        }
    }

    /**
     * @param list<string> $rule
     * @param list<int>    $buf
     */
    private function doParseSection(array $rule, int $pos, int $limit, array &$buf, string $illegal, bool $isSegment): int
    {
        $p = $this->parser;
        $quoteStart = -1;
        $quoteLimit = -1;
        $varStart = -1;
        $varLimit = -1;
        $bufStart = \count($buf);

        while ($pos < $limit) {
            $c = $rule[$pos++];
            if (Pattern::isWhitespace($c)) {
                continue;
            }
            if (\strpos(RuleParser::HALF_ENDERS, $c) !== false) {
                if ($isSegment) {
                    throw new RuleSyntaxException('U_UNCLOSED_SEGMENT', 'unclosed segment');
                }
                break;
            }
            if ($this->anchorEnd) {
                throw new RuleSyntaxException('U_MALFORMED_VARIABLE_REFERENCE', 'text after the end anchor "$"');
            }
            if (UnicodeSet::startsAt($rule, $pos - 1)) {
                --$pos;
                $buf[] = $p->parseSet($rule, $pos);
                continue;
            }
            if ($c === '\\') {
                if ($pos === $limit) {
                    throw new RuleSyntaxException('U_TRAILING_BACKSLASH', 'trailing backslash');
                }
                --$pos;
                try {
                    $escaped = Pattern::readEscape($rule, $pos);
                } catch (\InvalidArgumentException $e) {
                    throw new RuleSyntaxException('U_MALFORMED_UNICODE_ESCAPE', $e->getMessage());
                }
                $p->checkVariableRange($escaped);
                $buf[] = $escaped;
                continue;
            }
            if ($c === "'") {
                $iq = $this->indexOf($rule, "'", $pos, $limit);
                if ($iq === $pos) {
                    $buf[] = 0x27; // '' outside quotes is '
                    ++$pos;
                } else {
                    $quoteStart = \count($buf);
                    while (true) {
                        if ($iq < 0) {
                            throw new RuleSyntaxException('U_UNTERMINATED_QUOTE', 'unterminated quote');
                        }
                        for ($i = $pos; $i < $iq; ++$i) {
                            $buf[] = UTF8::ord($rule[$i]);
                        }
                        $pos = $iq + 1;
                        if ($pos < $limit && $rule[$pos] === "'") {
                            // '' inside quotes is '
                            $iq = $this->indexOf($rule, "'", $pos + 1, $limit);
                        } else {
                            break;
                        }
                    }
                    $quoteLimit = \count($buf);
                    for ($i = $quoteStart; $i < $quoteLimit; ++$i) {
                        $p->checkVariableRange($buf[$i]);
                    }
                }
                continue;
            }

            $cp = UTF8::ord($c);
            $p->checkVariableRange($cp);
            if (\strpos($illegal, $c) !== false) {
                throw new RuleSyntaxException('U_ILLEGAL_CHARACTER', 'illegal character "' . $c . '"');
            }

            switch ($c) {
                case '^':
                    if ($buf === [] && !$this->anchorStart) {
                        $this->anchorStart = true;
                    } else {
                        throw new RuleSyntaxException('U_MISPLACED_ANCHOR_START', 'misplaced "^"');
                    }
                    break;

                case '(':
                    $bufSegStart = \count($buf);
                    $segmentNumber = $this->nextSegmentNumber++;
                    $pos = $this->parseSection($rule, $pos, $limit, $buf, '{}|@', true);
                    $m = new StringMatcher(\array_slice($buf, $bufSegStart), $segmentNumber, $p->data);
                    $p->setSegmentObject($segmentNumber, $m);
                    \array_splice($buf, $bufSegStart);
                    $buf[] = $p->getSegmentStandin($segmentNumber);
                    break;

                case '&':
                case "\u{2206}":
                    $iref = $pos;
                    $single = IdParser::parseFilterId($rule, $iref);
                    if ($single === null || !IdParser::parseChar($rule, $iref, '(')) {
                        throw new RuleSyntaxException('U_INVALID_FUNCTION', 'invalid function');
                    }
                    $t = $p->createFunction($single);
                    if ($t === null) {
                        throw new RuleSyntaxException('U_INVALID_FUNCTION', 'invalid function "' . $single->canonId . '"');
                    }
                    $bufSegStart = \count($buf);
                    $pos = $this->parseSection($rule, $iref, $limit, $buf, '^(.*+?{}|@', true);
                    $output = \array_slice($buf, $bufSegStart);
                    $r = new FunctionReplacer($t, new StringReplacer($output, null, $p->data));
                    \array_splice($buf, $bufSegStart);
                    $buf[] = $p->generateStandInFor($r);
                    break;

                case '$':
                    if ($pos === $limit) {
                        // a "$" at the end anchors to the context limit, as in perl
                        $this->anchorEnd = true;
                        break;
                    }
                    $d = $rule[$pos];
                    if ($d >= '1' && $d <= '9') {
                        $r = 0;
                        while ($pos < $limit && $rule[$pos] >= '0' && $rule[$pos] <= '9') {
                            $r = $r * 10 + (int) $rule[$pos++];
                        }
                        $buf[] = $p->getSegmentStandin($r);
                    } else {
                        $name = '';
                        $i = $pos;
                        while ($i < $limit && ($i === $pos ? Pattern::isIdentifierStart($rule[$i], true) : Pattern::isIdentifierPart($rule[$i], true))) {
                            $name .= $rule[$i++];
                        }
                        if ($name === '') {
                            // not a name: the end anchor (an error if anything but whitespace follows)
                            $this->anchorEnd = true;
                            break;
                        }
                        $pos = $i;
                        $varStart = \count($buf);
                        $p->appendVariableDef($name, $buf);
                        $varLimit = \count($buf);
                    }
                    break;

                case '.':
                    $buf[] = $p->getDotStandIn();
                    break;

                case '*':
                case '+':
                case '?':
                    if ($isSegment && \count($buf) === $bufStart) {
                        throw new RuleSyntaxException('U_MISPLACED_QUANTIFIER', 'misplaced quantifier');
                    }
                    if (\count($buf) === $quoteLimit) {
                        $qstart = $quoteStart;
                        $qlimit = $quoteLimit;
                    } elseif (\count($buf) === $varLimit) {
                        $qstart = $varStart;
                        $qlimit = $varLimit;
                    } else {
                        $qstart = \count($buf) - 1;
                        $qlimit = $qstart + 1;
                    }
                    // a quantifier with nothing before it quantifies the empty string, as in ICU ("+a > b" is "a > b")
                    $m = new StringMatcher(\array_slice($buf, \max(0, $qstart), $qlimit - \max(0, $qstart)), 0, $p->data);
                    $min = 0;
                    $max = Quantifier::MAX;
                    if ($c === '+') {
                        $min = 1;
                    } elseif ($c === '?') {
                        $max = 1;
                    }
                    if ($qstart >= 0) {
                        \array_splice($buf, $qstart);
                    }
                    $buf[] = $p->generateStandInFor(new Quantifier($m, $min, $max));
                    break;

                case ')':
                    // end of a segment
                    return $pos;

                case '{':
                    if ($this->ante >= 0) {
                        throw new RuleSyntaxException('U_MULTIPLE_ANTE_CONTEXTS', 'more than one ante context');
                    }
                    $this->ante = \count($buf);
                    break;

                case '}':
                    if ($this->post >= 0) {
                        throw new RuleSyntaxException('U_MULTIPLE_POST_CONTEXTS', 'more than one post context');
                    }
                    $this->post = \count($buf);
                    break;

                case '|':
                    if ($this->cursor >= 0) {
                        throw new RuleSyntaxException('U_MULTIPLE_CURSORS', 'more than one cursor');
                    }
                    $this->cursor = \count($buf);
                    break;

                case '@':
                    if ($this->cursorOffset < 0) {
                        if ($buf !== []) {
                            throw new RuleSyntaxException('U_MISPLACED_CURSOR_OFFSET', 'misplaced cursor offset');
                        }
                        --$this->cursorOffset;
                    } elseif ($this->cursorOffset > 0) {
                        if (\count($buf) !== $this->cursorOffsetPos || $this->cursor >= 0) {
                            throw new RuleSyntaxException('U_MISPLACED_CURSOR_OFFSET', 'misplaced cursor offset');
                        }
                        ++$this->cursorOffset;
                    } elseif ($this->cursor === 0 && $buf === []) {
                        $this->cursorOffset = -1;
                    } elseif ($this->cursor < 0) {
                        $this->cursorOffsetPos = \count($buf);
                        $this->cursorOffset = 1;
                    } else {
                        throw new RuleSyntaxException('U_MISPLACED_CURSOR_OFFSET', 'misplaced cursor offset');
                    }
                    break;

                default:
                    // unquoted ASCII punctuation is reserved
                    if ($cp >= 0x21 && $cp <= 0x7E && !(($cp >= 0x30 && $cp <= 0x39) || ($cp >= 0x41 && $cp <= 0x5A) || ($cp >= 0x61 && $cp <= 0x7A))) {
                        throw new RuleSyntaxException('U_UNQUOTED_SPECIAL', 'unquoted special character "' . $c . '"');
                    }
                    $buf[] = $cp;
                    break;
            }
        }

        return $pos;
    }

    /**
     * @param list<string> $rule
     */
    private function indexOf(array $rule, string $c, int $from, int $limit): int
    {
        // ICU searches the whole rule string, not just up to $limit
        for ($i = $from, $n = \count($rule); $i < $n; ++$i) {
            if ($rule[$i] === $c) {
                return $i;
            }
        }

        return -1;
    }

    /**
     * Drops the context of an output side ("<>" rules use one side as the other's context).
     */
    public function removeContext(): void
    {
        if ($this->post >= 0) {
            \array_splice($this->text, $this->post);
        }
        if ($this->ante >= 0) {
            \array_splice($this->text, 0, $this->ante);
        }
        $this->ante = $this->post = -1;
        $this->anchorStart = $this->anchorEnd = false;
    }

    public function isValidOutput(): bool
    {
        foreach ($this->text as $c) {
            if (!$this->parser->isReplacer($c)) {
                return false;
            }
        }

        return true;
    }

    public function isValidInput(): bool
    {
        foreach ($this->text as $c) {
            if (!$this->parser->isMatcher($c)) {
                return false;
            }
        }

        return true;
    }
}
