<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

use voku\helper\UTF8;

/**
 * Any-Hex and its variants: replaces each code point by an escape like \u0041 or &#x41; (ICU's EscapeTransliterator).
 *
 * @internal
 */
final class EscapeTransliterator extends BaseTransliterator
{
    /** @var string */
    private $prefix;

    /** @var string */
    private $suffix;

    /** @var int */
    private $radix;

    /** @var int */
    private $minDigits;

    /** @var bool whether a supplementary code point is one escape (else two, for its UTF-16 surrogates) */
    private $grokSupplementals;

    /** @var EscapeTransliterator|null */
    private $supplementalHandler;

    public function __construct(string $id, string $prefix, string $suffix, int $radix, int $minDigits, bool $grokSupplementals, ?self $supplementalHandler = null)
    {
        parent::__construct($id);
        $this->prefix = $prefix;
        $this->suffix = $suffix;
        $this->radix = $radix;
        $this->minDigits = $minDigits;
        $this->grokSupplementals = $grokSupplementals;
        $this->supplementalHandler = $supplementalHandler;
    }

    public static function create(string $id, string $variant): ?self
    {
        switch (\strtolower($variant)) {
            case 'unicode':
                return new self($id, 'U+', '', 16, 4, true);
            case '':
            case 'java':
                return new self($id, '\\u', '', 16, 4, false);
            case 'c':
                return new self($id, '\\u', '', 16, 4, true, new self('', '\\U', '', 16, 8, true));
            case 'xml':
                return new self($id, '&#x', ';', 16, 1, true);
            case 'xml10':
                return new self($id, '&#', ';', 10, 1, true);
            case 'perl':
                return new self($id, '\\x{', '}', 16, 1, true);
        }

        return null;
    }

    private function escape(int $c): string
    {
        $digits = \strtoupper(\base_convert((string) $c, 10, $this->radix));

        return $this->prefix . \str_pad($digits, $this->minDigits, '0', \STR_PAD_LEFT) . $this->suffix;
    }

    public function handleTransliterate(Text $text, Position $pos): void
    {
        $start = $pos->start;
        $limit = $pos->limit;
        while ($start < $limit) {
            $c = $text->at($start);
            if ($c > 0xFFFF && $this->supplementalHandler !== null) {
                $escaped = $this->supplementalHandler->escape($c);
            } elseif ($c > 0xFFFF && !$this->grokSupplementals) {
                $c -= 0x10000;
                $escaped = $this->escape(0xD800 | ($c >> 10)) . $this->escape(0xDC00 | ($c & 0x3FF));
            } else {
                $escaped = $this->escape($c);
            }
            $cps = UTF8::codepoints($escaped);
            $text->replace($start, $start + 1, $cps);
            $start += \count($cps);
            $limit += \count($cps) - 1;
        }
        $pos->contextLimit += $limit - $pos->limit;
        $pos->limit = $limit;
        $pos->start = $start;
    }
}
