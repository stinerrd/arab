<?php

declare(strict_types=1);

namespace Arab\Tests\Plan;

use Arab\Plan\Letters;
use PHPUnit\Framework\TestCase;

final class LettersTest extends TestCase
{
    public function testGroupsCoverAlphabetOnce(): void
    {
        $all = array_merge(...Letters::GROUPS);
        $alphabet = [...range(0x0627, 0x063A), ...range(0x0641, 0x064A), 0x0621];
        $alphabet = array_values(array_diff($alphabet, [0x0629, 0x0649]));
        $expected = [...$alphabet, 0x0629, 0x0649];

        self::assertSame(count($all), count(array_unique($all)));
        self::assertEqualsCanonicalizing($expected, $all);
    }

    public function testFormsFollowJoining(): void
    {
        self::assertSame(['isolated', 'initial', 'medial', 'final'], array_keys(Letters::forms(0x0628)));
        self::assertSame(['isolated', 'final'], array_keys(Letters::forms(0x062F)));
        self::assertSame(['isolated'], array_keys(Letters::forms(0x0621)));
        self::assertSame(mb_chr(0x200D) . mb_chr(0x0628) . mb_chr(0x200D), Letters::forms(0x0628)['medial']);
    }
}
