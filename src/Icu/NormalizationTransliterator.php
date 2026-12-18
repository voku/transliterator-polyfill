<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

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

    /** @var array<string, int|null> */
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
            $string = (new Text($slice))->toString();
            $normalized = \Normalizer::normalize($string, $this->form);
            $cps = \is_string($normalized) ? Utf8::codePoints($normalized) : $slice;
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
                if ($fcd <= 1 || ($fcd & 0xFF) === 0) {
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

        return $out;
    }

    /**
     * The primary composite of a starter and the next character, if any.
     */
    private static function compose(int $a, int $b): ?int
    {
        $key = $a . ',' . $b;
        if (!\array_key_exists($key, self::$composites)) {
            $composed = \Normalizer::normalize(Utf8::chr($a) . Utf8::chr($b), \Normalizer::FORM_C);
            $cps = \is_string($composed) ? Utf8::codePoints($composed) : [];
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
        $normalized = \Normalizer::normalize((new Text($cps))->toString(), \Normalizer::FORM_D);

        return \is_string($normalized) ? Utf8::codePoints($normalized) : $cps;
    }

    private static function fcd16(int $c): int
    {
        if (self::$fcd16 === null) {
            self::$fcd16 = require __DIR__ . '/../../resources/unicode/fcd.php';
        }

        return self::$fcd16[$c] ?? 0;
    }
}
