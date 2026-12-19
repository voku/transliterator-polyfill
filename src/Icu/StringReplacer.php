<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * A rule's output: code points, "$n" segment copies and "&ID( )" function calls, plus the cursor (ICU's StringReplacer).
 *
 * @internal
 */
final class StringReplacer implements Replacer
{
    /** @var list<int> */
    private $output;

    /** @var int cursor position in the output, may be negative or past its end ("@") */
    private $cursorPos;

    /** @var bool */
    private $hasCursor;

    /** @var RuleData */
    private $data;

    /** @var list<int|Replacer>|null */
    private $elements;

    /** @var list<int>|null the output when it has no "$n" and no function call: the same on every match */
    private $static;

    /** @var int|null the cursor offset into $static */
    private $staticCursorAt;

    /**
     * @param list<int> $output
     */
    public function __construct(array $output, ?int $cursorPos, RuleData $data)
    {
        $this->output = $output;
        $this->cursorPos = $cursorPos ?? 0;
        $this->hasCursor = $cursorPos !== null;
        $this->data = $data;
    }

    /**
     * @return list<int|Replacer>
     */
    private function elements(): array
    {
        if ($this->elements === null) {
            $this->elements = [];
            $static = true;
            foreach ($this->output as $c) {
                $e = $this->data->lookupReplacer($c) ?? $c;
                $this->elements[] = $e;
                $static = $static && \is_int($e);
            }
            if ($static) {
                // the cursor offset as build() finds it: a cursor inside the output, or at its end
                $this->static = $this->output;
                $this->staticCursorAt = $this->cursorPos >= 0 && $this->cursorPos <= \count($this->output)
                    ? $this->cursorPos
                    : null;
            }
        }

        return $this->elements;
    }

    /**
     * The code points the output can put into the text that were not in it: its literal ones; null when a function
     * call can give any ("$n" copies code points of the text).
     *
     * @return list<int>|null
     */
    public function insertedCodePoints(): ?array
    {
        $out = [];
        foreach ($this->elements ?? $this->elements() as $e) {
            if (\is_int($e)) {
                $out[] = $e;
            } elseif (!$e instanceof StringMatcher) {
                return null;
            }
        }

        return $out;
    }

    /**
     * The output, and in $cursorAt the offset into it where the cursor goes (when the cursor is inside it).
     *
     * @return list<int>
     */
    private function build(Text $text, ?int &$cursorAt): array
    {
        $elements = $this->elements ?? $this->elements();
        if ($this->static !== null) {
            $cursorAt = $this->staticCursorAt;

            return $this->static;
        }
        $out = [];
        $cursorAt = null;
        // the output length up to the last "$n" or function call: ICU's StringReplacer::replace() keeps the literal
        // code points after it in a buffer and records a cursor inside the output before it writes them, so such a
        // cursor goes before them ("(a) > xc | $1;" puts it before "xc", not after it)
        $written = 0;
        foreach ($elements as $i => $e) {
            if ($i === $this->cursorPos) {
                $cursorAt = $written;
            }
            if (\is_int($e)) {
                $out[] = $e;
            } else {
                foreach ($e->produce($text) as $c) {
                    $out[] = $c;
                }
                $written = \count($out);
            }
        }
        if ($this->cursorPos === \count($this->output)) {
            $cursorAt = \count($out);
        }

        return $out;
    }

    public function produce(Text $text): array
    {
        return $this->build($text, $cursorAt);
    }

    /**
     * Replaces [$start, $limit) with the output; returns the output length and sets $cursor.
     */
    public function replace(Text $text, int $start, int $limit, int &$cursor): int
    {
        $out = $this->build($text, $cursorAt);
        $outLen = \count($out);
        $text->replace($start, $limit, $out);

        if ($this->hasCursor) {
            $outputLength = \count($this->output);
            if ($this->cursorPos < 0) {
                $newStart = $start;
                $n = $this->cursorPos;
                while ($n < 0 && $newStart > 0) {
                    --$newStart;
                    ++$n;
                }
                $newStart += $n;
            } elseif ($this->cursorPos > $outputLength) {
                $newStart = $start + $outLen;
                $n = $this->cursorPos - $outputLength;
                $length = $text->length();
                while ($n > 0 && $newStart < $length) {
                    ++$newStart;
                    --$n;
                }
                $newStart += $n;
            } else {
                $newStart = $start + (int) $cursorAt;
            }
            $cursor = $newStart;
        }

        return $outLen;
    }

    /**
     * StringReplacer::toReplacerPattern().
     */
    public function toReplacerPattern(bool $escapeUnprintable = false): string
    {
        $w = new RuleWriter($escapeUnprintable);
        $cursor = $this->cursorPos;
        if ($this->hasCursor && $cursor < 0) {
            while ($cursor++ < 0) {
                $w->append(0x40, true);
            }
        }
        $length = \count($this->output);
        foreach ($this->output as $i => $c) {
            if ($this->hasCursor && $i === $cursor) {
                $w->append(0x7C, true);
            }
            $r = $this->data->lookupReplacer($c);
            if ($r === null) {
                $w->append($c, false);
            } else {
                $w->appendText(' ' . $r->toReplacerPattern($escapeUnprintable) . ' ', true);
            }
        }
        if ($this->hasCursor && $cursor > $length) {
            $cursor -= $length;
            while ($cursor-- > 0) {
                $w->append(0x40, true);
            }
            $w->append(0x7C, true);
        }

        return $w->flush();
    }
}
