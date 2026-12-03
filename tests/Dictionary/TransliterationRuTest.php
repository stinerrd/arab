<?php

declare(strict_types=1);

namespace Arab\Tests\Dictionary;

use Arab\Dictionary\TransliterationRu;
use PHPUnit\Framework\TestCase;

final class TransliterationRuTest extends TestCase
{
    public function testAcceptsLatinWithStressAndPunctuation(): void
    {
        self::assertSame('yábloko', TransliterationRu::clean('  yábloko '));
        self::assertSame('vsyo v poryádke?', TransliterationRu::clean('vsyo v poryádke?'));
        self::assertSame("dozhd'; kto-to!", TransliterationRu::clean("dozhd'; kto-to!"));
        self::assertSame('Mýshka, Ýly.', TransliterationRu::clean('Mýshka, Ýly.'));
    }

    public function testCombiningAcuteBecomesPrecomposedLetter(): void
    {
        self::assertSame('yábloko', TransliterationRu::clean('ya' . mb_chr(0x0301) . 'bloko'));
        self::assertSame('Óblako', TransliterationRu::clean('O' . mb_chr(0x0301) . 'blako'));
    }

    public function testRejectsEverythingElse(): void
    {
        self::assertNull(TransliterationRu::clean('яблоко'));        // кириллица
        self::assertNull(TransliterationRu::clean('tuffāḥa'));        // арабская транслитерация
        self::assertNull(TransliterationRu::clean('yabloko (apple)')); // пояснение в скобках
        self::assertNull(TransliterationRu::clean('yabloko: apple'));
        self::assertNull(TransliterationRu::clean('?!'));             // без букв
        self::assertNull(TransliterationRu::clean(''));
        self::assertNull(TransliterationRu::clean(null));
        self::assertNull(TransliterationRu::clean(['yabloko']));
        self::assertNull(TransliterationRu::clean(str_repeat('a', 301)));
        self::assertSame(300, mb_strlen((string) TransliterationRu::clean(str_repeat('a', 300))));
    }

    public function testPlainDropsStress(): void
    {
        self::assertSame('yabloko', TransliterationRu::plain('Yábloko'));
        self::assertSame('myshka', TransliterationRu::plain('mýshka'));
        self::assertSame('yabloko', TransliterationRu::plain('ya' . mb_chr(0x0301) . 'bloko'));
        self::assertSame('', TransliterationRu::plain(null));
    }
}
