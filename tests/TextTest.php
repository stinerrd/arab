<?php

declare(strict_types=1);

namespace Arab\Tests;

use Arab\Text;
use PHPUnit\Framework\TestCase;

final class TextTest extends TestCase
{
    public function testKeyLowercasesCyrillic(): void
    {
        self::assertSame('холодное оружие', Text::key('  Холодное   ОРУЖИЕ '));
    }

    public function testKeyTreatsYoAsYe(): void
    {
        self::assertSame(Text::key('ёлка'), Text::key('елка'));
    }

    public function testKeyFoldsGermanAndTransliteration(): void
    {
        self::assertSame('messer', Text::key('MESSER'));
        self::assertSame('kitab', Text::key('kitāb'));
        self::assertSame('hubb', Text::key('ḥubb'));
        self::assertSame('ain', Text::key('ʿain'));
        self::assertSame('strasse', Text::key('Straße'));
    }

    public function testNullable(): void
    {
        self::assertNull(Text::nullable('   '));
        self::assertNull(Text::nullable(null));
        self::assertNull(Text::nullable(['x']));
        self::assertSame('нож', Text::nullable("  нож\t"));
        self::assertSame('столовый нож', Text::nullable("столовый \n нож"));
    }

    public function testMultilineKeepsLineBreaks(): void
    {
        self::assertSame("строка 1\nстрока 2", Text::multiline("  строка 1  \r\nстрока 2\n\n"));
        self::assertNull(Text::multiline(" \n "));
    }
}
