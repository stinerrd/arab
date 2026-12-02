<?php

declare(strict_types=1);

namespace Arab\Tests\Audio;

use Arab\Audio\SpokenMatch;
use PHPUnit\Framework\TestCase;

final class SpokenMatchTest extends TestCase
{
    public function testSameLettersWithDifferentVowelsMatch(): void
    {
        self::assertTrue(SpokenMatch::matches('كِتَاب', 'كِتَابٌ', false));
        self::assertTrue(SpokenMatch::matches('مَدْرَسَة', 'مدرسه', false));
        self::assertTrue(SpokenMatch::matches('صَبَاحُ الْخَيْرِ', 'صباح الخير.', false));
    }

    public function testSubstitutedWordFails(): void
    {
        self::assertFalse(SpokenMatch::matches('حِلْو', 'أَهْلًا', false));
    }

    public function testLongVowelInsertedFailsForMsa(): void
    {
        self::assertFalse(SpokenMatch::matches('عَلَم', 'عَالَم', false));
    }

    public function testInstructionReadAloudFails(): void
    {
        self::assertFalse(SpokenMatch::matches('حِلْو', 'Say it in Egyptian Arabic. حلو', true));
    }

    public function testDialectToleratesSmallDifference(): void
    {
        self::assertTrue(SpokenMatch::matches('قَلْب', 'ألب', true));
        self::assertFalse(SpokenMatch::matches('قَلْب', 'ألب', false));
        self::assertFalse(SpokenMatch::matches('سِكِّينَة', 'مرحبا بك', true));
    }

    public function testEmptyHeardFails(): void
    {
        self::assertFalse(SpokenMatch::matches('كتاب', '', false));
    }
}
