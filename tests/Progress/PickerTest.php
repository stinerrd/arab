<?php

declare(strict_types=1);

namespace Arab\Tests\Progress;

use Arab\Progress\Day;
use Arab\Progress\Picker;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class PickerTest extends TestCase
{
    private static function berlin(string $time): int
    {
        return (new DateTimeImmutable($time, new DateTimeZone('Europe/Berlin')))->getTimestamp();
    }

    private static function order(array $candidates, array $progress, array $first, array $recent = [], int $seed = 1, int $newPerDay = 10, int $required = 5): array
    {
        return Picker::order($candidates, $progress, $first, $recent, self::berlin('2026-12-03 12:00'), Day::zone(), $required, $newPerDay, new Randomizer(new Mt19937($seed)));
    }

    private static function row(int $counted, ?string $countedAt = null, ?string $wrongAt = null): array
    {
        return [
            'counted' => $counted,
            'last_counted_at' => $countedAt === null ? null : self::berlin($countedAt),
            'last_wrong_at' => $wrongAt === null ? null : self::berlin($wrongAt),
        ];
    }

    public function testWorkingBeforeNewBeforeLearnedBeforeCountedToday(): void
    {
        $old = self::berlin('2026-11-01 12:00');
        $progress = [
            1 => self::row(5, '2026-12-01 12:00'),       // изучено
            2 => self::row(2, '2026-12-03 09:00'),       // засчитано сегодня
            3 => self::row(3, '2026-12-02 09:00'),       // в работе
        ];
        $first = [1 => $old, 2 => $old, 3 => $old];

        // Изученные первыми — примерно раз в десять; ищем зёрна без этого.
        for ($seed = 0; $seed < 40; $seed++) {
            $order = self::order([1, 2, 3, 4], $progress, $first, [], $seed);
            if ($order[0] !== 1) {
                self::assertSame([3, 4, 1, 2], $order, "seed {$seed}");
            }
        }
    }

    public function testLowerProgressAndRecentWrongFirst(): void
    {
        $old = self::berlin('2026-11-01 12:00');
        $progress = [
            1 => self::row(4, '2026-11-20 12:00'),
            2 => self::row(1, '2026-11-20 12:00'),
            3 => self::row(3, '2026-11-20 12:00', '2026-12-02 18:00'), // ошибка вчера
            4 => self::row(2, '2026-11-20 12:00', '2026-11-10 18:00'), // ошибка давно
        ];
        $first = array_fill_keys([1, 2, 3, 4], $old);

        for ($seed = 0; $seed < 20; $seed++) {
            self::assertSame([3, 2, 4, 1], self::order([1, 2, 3, 4], $progress, $first, [], $seed));
        }
    }

    public function testNewWordsAreLimitedPerBerlinDay(): void
    {
        $today = self::berlin('2026-12-03 08:00');
        $yesterday = self::berlin('2026-12-02 23:30');
        // 1 и 2 впервые отвечены сегодня, 3 — вчера; лимит 3 — места для одного нового.
        $first = [1 => $today, 2 => $today, 3 => $yesterday];
        $progress = [1 => self::row(1, '2026-12-03 08:00'), 2 => self::row(1, '2026-12-03 08:00'), 3 => self::row(1, '2026-12-02 23:30')];

        for ($seed = 0; $seed < 20; $seed++) {
            $order = self::order([1, 2, 3, 10, 11, 12], $progress, $first, [], $seed, 3);
            self::assertSame(3, $order[0], 'в работе — первым');
            self::assertContains($order[1], [10, 11, 12], 'одно новое в пределах лимита');
            self::assertEqualsCanonicalizing([1, 2], array_slice($order, 2, 2), 'засчитанные сегодня — до новых сверх лимита');
            self::assertCount(6, $order);
        }

        self::assertSame(2, Picker::newToday($first, self::berlin('2026-12-03 12:00'), Day::zone()));
    }

    public function testLimitReachedLeavesNoNewUpFront(): void
    {
        $today = self::berlin('2026-12-03 08:00');
        $first = [1 => $today, 2 => $today];
        $progress = [1 => self::row(1, '2026-12-03 08:00'), 2 => self::row(1, '2026-12-03 08:00')];

        $order = self::order([1, 2, 10], $progress, $first, [], 1, 2);

        self::assertSame(10, $order[2]);
    }

    public function testLearnedComeFirstAboutOnceInTen(): void
    {
        $old = self::berlin('2026-11-01 12:00');
        $progress = [1 => self::row(5, '2026-11-20 12:00'), 2 => self::row(1, '2026-11-20 12:00')];
        $first = [1 => $old, 2 => $old];

        $learnedFirst = 0;
        for ($seed = 0; $seed < 1000; $seed++) {
            $learnedFirst += self::order([1, 2], $progress, $first, [], $seed)[0] === 1 ? 1 : 0;
        }

        self::assertGreaterThan(50, $learnedFirst);
        self::assertLessThan(150, $learnedFirst);
    }

    public function testRecentGoLastWhateverThePriority(): void
    {
        $old = self::berlin('2026-11-01 12:00');
        $progress = [1 => self::row(0, null, '2026-12-03 11:00'), 2 => self::row(4, '2026-11-20 12:00')];
        $first = [1 => $old, 2 => $old];

        self::assertSame([2, 1], self::order([1, 2], $progress, $first, [1]));
        self::assertSame([1], self::order([1], $progress, $first, [1]), 'единственное слово загадывается и подряд');
    }
}
