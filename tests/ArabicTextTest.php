<?php

declare(strict_types=1);

namespace Arab\Tests;

use Arab\ArabicText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ArabicTextTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function plainCases(): iterable
    {
        yield 'харакат' => ['كِتَابٌ', 'كتاب'];
        yield 'шадда и сукун' => ['سِكِّين', 'سكين'];
        yield 'надстрочный алиф' => ['هٰذَا', 'هذا'];
        yield 'татвиль' => ['كتـــاب', 'كتاب'];
        yield 'алиф с хамзой сверху' => ['أَكَلَ', 'اكل'];
        yield 'алиф с хамзой снизу' => ['إِسْلَام', 'اسلام'];
        yield 'алиф с маддой' => ['آمَنَ', 'امن'];
        yield 'алиф васла' => ['ٱلْكِتَاب', 'الكتاب'];
        yield 'пробелы фразы' => ["  صَبَاحُ   الْخَيْرِ ", 'صباح الخير'];
        yield 'уже без огласовок' => ['كتاب', 'كتاب'];
        yield 'та марбута и алиф максура не трогаются' => ['مَدْرَسَة عَلَى', 'مدرسة على'];
    }

    #[DataProvider('plainCases')]
    public function testPlain(string $input, string $expected): void
    {
        self::assertSame($expected, ArabicText::plain($input));
    }

    public function testHomographsHaveSamePlainForm(): void
    {
        self::assertSame(ArabicText::plain('كَتَبَ'), ArabicText::plain('كُتُب'));
    }

    public function testHasHarakat(): void
    {
        self::assertTrue(ArabicText::hasHarakat('كِتَاب'));
        self::assertTrue(ArabicText::hasHarakat('سكّين'));
        self::assertFalse(ArabicText::hasHarakat('كتاب'));
        self::assertFalse(ArabicText::hasHarakat('كتـاب'));
        self::assertFalse(ArabicText::hasHarakat('книга'));
    }

    public function testContainsArabic(): void
    {
        self::assertTrue(ArabicText::containsArabic('كتاب'));
        self::assertTrue(ArabicText::containsArabic('урок كتاب'));
        self::assertFalse(ArabicText::containsArabic('kitab'));
        self::assertFalse(ArabicText::containsArabic(''));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function rootCases(): iterable
    {
        yield 'через пробел' => ['ك ت ب', 'كتب'];
        yield 'через дефис' => ['ك-ت-ب', 'كتب'];
        yield 'слитно' => ['كتب', 'كتب'];
        yield 'с огласовками' => ['كَتَبَ', 'كتب'];
        yield 'с хамзой' => ['أ ك ل', 'اكل'];
        yield 'пусто' => ['   ', null];
        yield 'не арабский' => ['k t b', null];
    }

    #[DataProvider('rootCases')]
    public function testRoot(string $input, ?string $expected): void
    {
        self::assertSame($expected, ArabicText::root($input));
    }
}
