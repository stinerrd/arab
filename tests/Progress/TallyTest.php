<?php

declare(strict_types=1);

namespace Arab\Tests\Progress;

use Arab\Progress\Day;
use Arab\Progress\Tally;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class TallyTest extends TestCase
{
    private static function berlin(string $time): int
    {
        return (new DateTimeImmutable($time, new DateTimeZone('Europe/Berlin')))->getTimestamp();
    }

    /** @param list<array{string, int}> $answers [результат, время] */
    private static function replay(array $answers, int $required = 5, ?array $row = null): array
    {
        foreach ($answers as [$result, $at]) {
            $row = Tally::apply($row, $result, $at, $required, Day::zone());
        }

        return $row;
    }

    public function testFirstCorrectCounts(): void
    {
        $row = self::replay([['correct', self::berlin('2026-12-03 10:00')]]);

        self::assertSame(1, $row['counted']);
        self::assertSame(1, $row['correct']);
        self::assertSame(self::berlin('2026-12-03 10:00'), $row['last_counted_at']);
    }

    public function testTwoCorrectsSameBerlinDayCountOnce(): void
    {
        $row = self::replay([
            ['correct', self::berlin('2026-12-03 08:00')],
            ['correct', self::berlin('2026-12-03 22:00')],
        ]);

        self::assertSame(1, $row['counted']);
        self::assertSame(2, $row['correct']);
        self::assertSame(self::berlin('2026-12-03 08:00'), $row['last_counted_at']);
    }

    public function testBerlinMidnightNotUtcSeparatesDays(): void
    {
        // 23:30 и 00:30 по Берлину — разные дни, хотя по UTC (22:30 и 23:30) один.
        $row = self::replay([
            ['correct', self::berlin('2026-12-03 23:30')],
            ['correct', self::berlin('2026-12-04 00:30')],
        ]);
        self::assertSame(2, $row['counted']);

        // 00:30 и 11:00 по Берлину — один день, хотя по UTC (2-е 23:30 и 3-е 10:00) разные.
        $row = self::replay([
            ['correct', self::berlin('2026-12-03 00:30')],
            ['correct', self::berlin('2026-12-03 11:00')],
        ]);
        self::assertSame(1, $row['counted']);
    }

    public function testSummerTimeDayBoundary(): void
    {
        self::assertTrue(Day::same(self::berlin('2026-07-01 00:10'), self::berlin('2026-07-01 23:50'), Day::zone()));
        self::assertFalse(Day::same(self::berlin('2026-06-30 23:50'), self::berlin('2026-07-01 00:10'), Day::zone()));
    }

    public function testCountedStopsAtRequired(): void
    {
        $answers = [];
        for ($day = 1; $day <= 5; $day++) {
            $answers[] = ['correct', self::berlin("2026-12-0{$day} 12:00")];
        }

        $row = self::replay($answers, 3);

        self::assertSame(3, $row['counted']);
        self::assertSame(5, $row['correct']);
    }

    public function testWrongDecrementsButNotBelowZero(): void
    {
        $row = self::replay([
            ['correct', self::berlin('2026-12-01 12:00')],
            ['correct', self::berlin('2026-12-02 12:00')],
            ['wrong', self::berlin('2026-12-03 12:00')],
        ]);
        self::assertSame(1, $row['counted']);
        self::assertSame(1, $row['wrong']);
        self::assertSame(self::berlin('2026-12-03 12:00'), $row['last_wrong_at']);

        $row = self::replay([
            ['wrong', self::berlin('2026-12-03 12:00')],
            ['wrong', self::berlin('2026-12-03 12:01')],
        ]);
        self::assertSame(0, $row['counted']);
        self::assertSame(2, $row['wrong']);
    }

    public function testWrongAfterCountedDoesNotReopenTheDay(): void
    {
        // Засчитал утром, ошибся днём, снова верно вечером — второй раз за день не засчитывается.
        $row = self::replay([
            ['correct', self::berlin('2026-12-03 08:00')],
            ['wrong', self::berlin('2026-12-03 12:00')],
            ['correct', self::berlin('2026-12-03 20:00')],
        ]);

        self::assertSame(0, $row['counted']);
    }

    public function testHintedIsNeutral(): void
    {
        $before = self::replay([['correct', self::berlin('2026-12-01 12:00')]]);
        $after = Tally::apply($before, 'hinted', self::berlin('2026-12-03 12:00'), 5, Day::zone());

        self::assertSame($before['counted'], $after['counted']);
        self::assertSame($before['correct'], $after['correct']);
        self::assertSame($before['wrong'], $after['wrong']);
        self::assertSame($before['last_counted_at'], $after['last_counted_at']);
        self::assertSame(self::berlin('2026-12-03 12:00'), $after['last_answered_at']);
    }

    public function testHintedDoesNotUseUpTheDay(): void
    {
        $row = self::replay([
            ['hinted', self::berlin('2026-12-03 08:00')],
            ['correct', self::berlin('2026-12-03 09:00')],
        ]);

        self::assertSame(1, $row['counted']);
    }

    public function testUnknownResultIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Tally::apply(null, 'skipped', 1000, 5, Day::zone());
    }

    public function testEditResetsOnlyOnPlainFormOrTranslation(): void
    {
        $book = ['arabic_plain' => 'كتاب', 'translation_ru' => 'книга'];

        self::assertFalse(Tally::resetsOnEdit($book, $book), 'огласовки поменялись — arabic_plain тот же');
        self::assertFalse(Tally::resetsOnEdit($book, ['arabic_plain' => 'كتاب', 'translation_ru' => ' Книга ']), 'регистр и пробелы');
        self::assertFalse(Tally::resetsOnEdit(['arabic_plain' => 'x', 'translation_ru' => 'ёлка'], ['arabic_plain' => 'x', 'translation_ru' => 'елка']), 'ё/е');
        self::assertTrue(Tally::resetsOnEdit($book, ['arabic_plain' => 'كتب', 'translation_ru' => 'книга']), 'другая форма');
        self::assertTrue(Tally::resetsOnEdit($book, ['arabic_plain' => 'كتاب', 'translation_ru' => 'тетрадь']), 'другой перевод');
    }
}
