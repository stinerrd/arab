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

    public function testRussianIgnoresCaseYoAndPunctuation(): void
    {
        self::assertTrue(SpokenMatch::matches('тёплый', 'Теплый.', false, 'ru'));
        self::assertTrue(SpokenMatch::matches('кто-то', 'Кто то!', false, 'ru'));
        self::assertTrue(SpokenMatch::matches('всё в порядке', 'Всё в порядке?', false, 'ru'));
        self::assertTrue(SpokenMatch::matches('добро пожаловать', 'добро-пожаловать', false, 'ru'));
    }

    public function testRussianOtherWordFails(): void
    {
        self::assertFalse(SpokenMatch::matches('книга', 'книги', false, 'ru'));
        self::assertFalse(SpokenMatch::matches('книга', '', false, 'ru'));
        self::assertFalse(SpokenMatch::matches('книга', 'كتاب', false, 'ru'));
        self::assertFalse(SpokenMatch::matches('123', '123', false, 'ru'));
    }

    public function testRussianInstructionReadAloudFails(): void
    {
        self::assertFalse(SpokenMatch::matches('книга', 'Say it in Russian: книга', false, 'ru'));
    }

    public function testArabicIsNotComparedAsRussian(): void
    {
        self::assertFalse(SpokenMatch::matches('книга', 'книга', false));
    }

    public function testEmptyHeardFails(): void
    {
        self::assertFalse(SpokenMatch::matches('كتاب', '', false));
    }
}
