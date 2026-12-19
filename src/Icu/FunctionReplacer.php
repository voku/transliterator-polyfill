<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * "&Any-Lower($1)": runs a transliterator on the output of its argument (ICU's FunctionReplacer).
 *
 * @internal
 */
final class FunctionReplacer implements Replacer
{
    /** @var BaseTransliterator */
    private $translit;

    /** @var StringReplacer */
    private $replacer;

    public function __construct(BaseTransliterator $translit, StringReplacer $replacer)
    {
        $this->translit = $translit;
        $this->replacer = $replacer;
    }

    public function produce(Text $text): array
    {
        $arg = new Text($this->replacer->produce($text));
        $this->translit->transliterateRange($arg, 0, $arg->length());

        return $arg->slice(0, $arg->length());
    }

    public function toReplacerPattern(bool $escapeUnprintable = false): string
    {
        return '&' . $this->translit->id . '( ' . $this->replacer->toReplacerPattern($escapeUnprintable) . ' )';
    }
}
