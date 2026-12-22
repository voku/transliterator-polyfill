<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

use voku\helper\UTF8;

/**
 * Any-NFC, Any-NFD, Any-NFKC and Any-NFKD; uses Normalizer (ext-intl or symfony/polyfill-intl-normalizer).
 *
 * @internal
 */
final class NormalizationTransliterator extends BaseTransliterator
{
    /** Any-FCD: decomposes only what is not "fast C or D" already */
    public const FCD = -1;

    /** Any-FCC: NFC that composes only adjacent characters */
    public const FCC = -2;

    /** @var int a Normalizer::FORM_* constant, FCD or FCC */
    private $form;

    /** @var array<int, int>|null */
    private static $fcd16;

    /** @var array<string, int|null> at most 10,000 pairs of characters that stood next to each other */
    private static $composites = [];

    public function __construct(string $id, int $form)
    {
        parent::__construct($id);
        $this->form = $form;
    }

    public function handleTransliterate(Text $text, Position $pos): void
    {
        if ($pos->start >= $pos->limit) {
            return;
        }
        $slice = $text->slice($pos->start, $pos->limit);
        if ($this->form === self::FCD) {
            $cps = self::makeFcd($slice);
        } elseif ($this->form === self::FCC) {
            $cps = self::composeContiguous(self::nfd($slice));
        } else {
            $cps = $this->normalize($slice);
        }
        if ($cps !== $slice) {
            $text->replace($pos->start, $pos->limit, $cps);
            $delta = \count($cps) - ($pos->limit - $pos->start);
            $pos->limit += $delta;
            $pos->contextLimit += $delta;
        }
        $pos->start = $pos->limit;
    }

    /**
     * Normalizer::normalize() on the whole slice, in one call, if a character of it can change; with a lone
     * surrogate, which gives no UTF-8, on the pieces around it.
     *
     * @param list<int> $slice
     *
     * @return list<int>
     */
    private function normalize(array $slice): array
    {
        $inert = $this->inert();
        foreach ($slice as $c) {
            if ($c >= $inert) {
                $string = Text::encode($slice);
                $normalized = $string === null ? null : \Normalizer::normalize($string, $this->form);
                if (!\is_string($normalized)) {
                    return $this->normalizePieces($slice);
                }

                return $normalized === $string ? $slice : UTF8::codepoints($normalized);
            }
        }

        return $slice;
    }

    /**
     * Below this code point every character is a normalization boundary (quick check "yes", combining class 0).
     */
    private function inert(): int
    {
        if ($this->form === \Normalizer::FORM_D) {
            return 0xC0;
        }
        if ($this->form === \Normalizer::FORM_C) {
            return 0x300;
        }

        return 0xA0;
    }

    /**
     * Normalizer::normalize() on the pieces that need it. Below U+00C0 (NFD), U+0300 (NFC) and U+00A0 (NFKD,
     * NFKC) every character is a normalization boundary (quick check "yes", combining class 0), so text in between
     * normalizes on its own; for NFC and NFKC a piece starts one character early, with the starter that the
     * piece's first character can compose with.
     *
     * @param list<int> $slice
     *
     * @return list<int>
     */
    private function normalizePieces(array $slice): array
    {
        $inert = $this->inert();
        $compose = $this->form === \Normalizer::FORM_C || $this->form === \Normalizer::FORM_KC;

        $out = [];
        $n = \count($slice);
        $changed = false;
        for ($i = 0; $i < $n; ++$i) {
            if ($slice[$i] < $inert) {
                $out[] = $slice[$i];

                continue;
            }
            $start = $i;
            if ($compose && $i > 0) {
                --$start;
                \array_pop($out);
            }
            while ($i < $n && $slice[$i] >= $inert) {
                ++$i;
            }
            $piece = \array_slice($slice, $start, $i - $start);
            $string = Text::encode($piece);
            $normalized = $string === null ? null : \Normalizer::normalize($string, $this->form);
            if (\is_string($normalized)) {
                $normalizedPiece = UTF8::codepoints($normalized);
                $changed = $changed || $normalizedPiece !== $piece;
                $piece = $normalizedPiece;
            }
            foreach ($piece as $c) {
                $out[] = $c;
            }
            --$i;
        }

        return $changed ? $out : $slice;
    }

    /**
     * Normalizer2Impl::makeFCD(): copies the text and decomposes (NFD) only the pieces, between FCD boundaries,
     * where a trail combining class is greater than the next lead combining class.
     *
     * @param list<int> $src
     *
     * @return list<int>
     */
    private static function makeFcd(array $src): array
    {
        $n = \count($src);
        $out = [];
        $i = 0;
        $prevBoundary = 0;
        $prevFcd = 0;
        while (true) {
            $prevSrc = $i;
            while ($i < $n && ($fcd = self::fcd16($src[$i])) <= 0xFF) {
                $prevFcd = $fcd;
                $out[] = $src[$i++];
            }
            if ($i !== $prevSrc) {
                if ($i === $n) {
                    break;
                }
                $prevBoundary = $prevFcd > 1 ? $i - 1 : $i;
            } elseif ($i === $n) {
                break;
            }
            $start = $i;
            $c = $src[$i++];
            $fcd = self::fcd16($c);
            if (($prevFcd & 0xFF) <= ($fcd >> 8)) {
                if (($fcd & 0xFF) <= 1) {
                    $prevBoundary = $i;
                }
                $out[] = $c;
                $prevFcd = $fcd;

                continue;
            }
            // back out what was copied since the boundary and decompose up to the next boundary
            \array_splice($out, \count($out) - ($start - $prevBoundary));
            while ($i < $n) {
                $fcd = self::fcd16($src[$i]);
                if ($fcd <= 0xFF) {
                    break;
                }
                ++$i;
                if (($fcd & 0xFF) === 0) {
                    break;
                }
            }
            foreach (self::nfd(\array_slice($src, $prevBoundary, $i - $prevBoundary)) as $d) {
                $out[] = $d;
            }
            $prevBoundary = $i;
            $prevFcd = 0;
        }

        return $out;
    }

    /**
     * Normalizer2Impl::recompose() with onlyContiguous, on NFD text: a character combines with the last starter
     * only if nothing that stayed is between them.
     *
     * @param list<int> $nfd
     *
     * @return list<int>
     */
    private static function composeContiguous(array $nfd): array
    {
        $out = [];
        $starter = -1;
        $prevCc = 0;
        foreach ($nfd as $c) {
            $cc = self::fcd16($c) & 0xFF;
            if ($starter >= 0 && ($prevCc < $cc || $prevCc === 0)) {
                $composite = self::compose($out[$starter], $c);
                if ($composite !== null) {
                    $out[$starter] = $composite;

                    continue;
                }
            }
            $prevCc = $cc;
            $out[] = $c;
            if ($cc === 0) {
                $starter = \count($out) - 1;
            } else {
                // FCC: any character in between blocks
                $starter = -1;
            }
        }

        // $out[$starter] = ... keeps the keys in order
        return \array_values($out);
    }

    /**
     * The primary composite of a starter and the next character, if any.
     */
    private static function compose(int $a, int $b): ?int
    {
        $key = $a . ',' . $b;
        if (!\array_key_exists($key, self::$composites)) {
            $composed = \Normalizer::normalize(UTF8::chr($a) . UTF8::chr($b), \Normalizer::FORM_C);
            $cps = \is_string($composed) ? UTF8::codepoints($composed) : [];
            if (\count(self::$composites) >= 10000) {
                self::$composites = [];
            }
            self::$composites[$key] = \count($cps) === 1 ? $cps[0] : null;
        }

        return self::$composites[$key];
    }

    /**
     * @param list<int> $cps
     *
     * @return list<int>
     */
    private static function nfd(array $cps): array
    {
        $string = Text::encode($cps);
        $normalized = $string === null ? null : \Normalizer::normalize($string, \Normalizer::FORM_D);

        return \is_string($normalized) ? UTF8::codepoints($normalized) : $cps;
    }

    private static function fcd16(int $c): int
    {
        if (self::$fcd16 === null) {
            self::$fcd16 = require __DIR__ . '/../../resources/unicode/fcd.php';
        }

        return self::$fcd16[$c] ?? 0;
    }
}
