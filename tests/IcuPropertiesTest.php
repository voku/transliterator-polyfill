<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

/**
 * Every Unicode property set gives the code points ICU 74 gives it, see IcuProperties.
 *
 * @internal
 */
final class IcuPropertiesTest extends \PHPUnit\Framework\TestCase
{
    public function testSetsMatchIcu(): void
    {
        $mismatches = [];
        foreach (IcuProperties::recorded() as $pattern => $icu) {
            $polyfill = IcuProperties::polyfill((string) $pattern);
            if ($polyfill !== $icu) {
                $mismatches[] = \sprintf(
                    '%s  ICU: %s  polyfill: %s',
                    $pattern,
                    $icu === null ? 'rejected' : $icu[0] . ' code points',
                    $polyfill === null ? 'rejected' : $polyfill[0] . ' code points'
                );
            }
        }

        static::assertSame([], $mismatches);
    }

    /**
     * The fixtures hold ICU's sets; check a few of them against the ICU of this PHP when it is ICU 74.
     */
    public function testFixturesMatchThisIcu(): void
    {
        if (!\class_exists(\Transliterator::class) || (int) \INTL_ICU_VERSION !== 74) {
            static::markTestSkipped('needs ext-intl with ICU 74');
        }

        foreach (['[:Greek:]', '[:lb=AL:]', '[:Age=3.2:]', '[:nv=0.5:]', '[:scx=Deva:]', '\N{SPACE}', '[:sc≠Latn:]'] as $pattern) {
            $filter = \Transliterator::create('[^' . $pattern . '] Any-Remove');
            $icu = null;
            if ($filter !== null) {
                $ranges = [];
                $text = (string) $filter->transliterate(self::everything());
                foreach (\preg_split('//u', $text, -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
                    $c = (int) \IntlChar::ord($char);
                    $n = \count($ranges);
                    if ($n > 0 && $ranges[$n - 1] === $c - 1) {
                        $ranges[$n - 1] = $c;
                    } else {
                        $ranges[] = $c;
                        $ranges[] = $c;
                    }
                }
                $icu = IcuProperties::describe($ranges);
            }

            static::assertSame(IcuProperties::recorded()[$pattern], $icu, $pattern);
        }
    }

    private static function everything(): string
    {
        static $everything = null;
        if ($everything === null) {
            $everything = '';
            for ($c = 0; $c <= 0x10FFFF; ++$c) {
                if ($c < 0xD800 || $c > 0xDFFF) {
                    $everything .= \IntlChar::chr($c);
                }
            }
        }

        return $everything;
    }
}
