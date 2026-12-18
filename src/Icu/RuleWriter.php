<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

use voku\helper\UTF8;

/**
 * Port of ICU_Utility::appendToRule(): writes rule text, quoting special characters.
 *
 * @internal
 */
final class RuleWriter
{
    /**
     * @var string
     */
    public $rule = '';

    /**
     * @var bool
     */
    private $escapeUnprintable;

    /**
     * @var list<int>
     */
    private $quoteBuf = [];

    public function __construct(bool $escapeUnprintable = false)
    {
        $this->escapeUnprintable = $escapeUnprintable;
    }

    /**
     * Appends one code point; -1 only flushes the quoted text.
     */
    public function append(int $c, bool $isLiteral): void
    {
        if ($isLiteral || ($this->escapeUnprintable && self::isUnprintable($c))) {
            if ($this->quoteBuf !== []) {
                // a doubled apostrophe at either end goes outside the quote as \'
                while (\count($this->quoteBuf) >= 2 && $this->quoteBuf[0] === 0x27 && $this->quoteBuf[1] === 0x27) {
                    $this->rule .= "\\'";
                    \array_splice($this->quoteBuf, 0, 2);
                }
                $trailing = 0;
                while (\count($this->quoteBuf) >= 2 && \end($this->quoteBuf) === 0x27
                    && $this->quoteBuf[\count($this->quoteBuf) - 2] === 0x27) {
                    \array_splice($this->quoteBuf, -2);
                    ++$trailing;
                }
                if ($this->quoteBuf !== []) {
                    $this->rule .= "'" . self::string($this->quoteBuf) . "'";
                    $this->quoteBuf = [];
                }
                $this->rule .= \str_repeat("\\'", $trailing);
            }
            if ($c !== -1) {
                if ($c === 0x20) {
                    // spaces are only for readability: never two in a row
                    if ($this->rule !== '' && \substr($this->rule, -1) !== ' ') {
                        $this->rule .= ' ';
                    }
                } elseif ($this->escapeUnprintable && self::isUnprintable($c)) {
                    $this->rule .= self::escape($c);
                } else {
                    $this->rule .= UTF8::chr($c);
                }
            }
        } elseif ($this->quoteBuf === [] && ($c === 0x27 || $c === 0x5C)) {
            $this->rule .= '\\' . UTF8::chr($c);
        } elseif ($this->quoteBuf !== []
            || ($c >= 0x21 && $c <= 0x7E && !(($c >= 0x30 && $c <= 0x39) || ($c >= 0x41 && $c <= 0x5A) || ($c >= 0x61 && $c <= 0x7A)))
            || Pattern::isWhitespace(Text::char($c))) {
            $this->quoteBuf[] = $c;
            if ($c === 0x27) {
                $this->quoteBuf[] = $c;
            }
        } else {
            $this->rule .= UTF8::chr($c);
        }
    }

    public function appendText(string $text, bool $isLiteral): void
    {
        foreach (UTF8::codepoints($text) as $c) {
            $this->append($c, $isLiteral);
        }
    }

    /**
     * Appends a matcher's pattern as a literal.
     */
    public function appendMatcher(?Matcher $matcher): void
    {
        if ($matcher !== null) {
            $this->appendText($matcher->toPattern($this->escapeUnprintable), true);
        }
    }

    public function flush(): string
    {
        $this->append(-1, true);

        return $this->rule;
    }

    public static function isUnprintable(int $c): bool
    {
        return $c < 0x20 || $c > 0x7E;
    }

    /**
     * ICU_Utility::escapeUnprintable(): \uXXXX or \UXXXXXXXX.
     */
    public static function escape(int $c): string
    {
        return $c > 0xFFFF ? \sprintf('\\U%08X', $c) : \sprintf('\\u%04X', $c);
    }

    /**
     * @param list<int> $cps
     */
    private static function string(array $cps): string
    {
        $out = '';
        foreach ($cps as $c) {
            $out .= UTF8::chr($c);
        }

        return $out;
    }
}
