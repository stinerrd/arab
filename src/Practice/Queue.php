<?php

declare(strict_types=1);

namespace Arab\Practice;

use Random\Randomizer;

/**
 * Порядок, в котором упражнение перебирает кандидатов в загаданные:
 * случайный, но последние загаданные — в конце. Не выкинуты совсем: в
 * маленьком словаре годными могут оказаться только они.
 */
final class Queue
{
    /** Сколько последних загаданных отодвигать, если словарь позволяет. */
    public const RECENT = 5;

    /**
     * @template T of array{id: int}
     * @param list<T> $pool
     * @param list<int> $recent id последних загаданных, новые в конце
     * @return list<T>
     */
    public static function order(array $pool, array $recent, Randomizer $random): array
    {
        if ($pool === []) {
            return [];
        }

        $recent = array_flip(array_slice($recent, -min(self::RECENT, count($pool) - 1)));
        $shuffled = $random->shuffleArray($pool);
        usort($shuffled, static fn(array $a, array $b): int => isset($recent[$a['id']]) <=> isset($recent[$b['id']]));

        return $shuffled;
    }

    /**
     * @param list<int> $recent
     * @return list<int> с новым загаданным, не длиннее RECENT
     */
    public static function remember(array $recent, int $id): array
    {
        return array_slice([...$recent, $id], -self::RECENT);
    }
}
