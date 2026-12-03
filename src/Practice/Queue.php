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

        $byId = [];
        foreach ($random->shuffleArray($pool) as $entry) {
            $byId[$entry['id']] = $entry;
        }

        return array_map(static fn(int $id): array => $byId[$id], self::demote(array_keys($byId), $recent));
    }

    /**
     * Тот же порядок, но последние загаданные — в конце (между собой — как
     * были). Отодвигается не больше count − 1: одно слово в словаре
     * загадывается и подряд.
     *
     * @param list<int> $ordered
     * @param list<int> $recent
     * @return list<int>
     */
    public static function demote(array $ordered, array $recent): array
    {
        if ($ordered === []) {
            return [];
        }

        $recent = array_flip(array_slice($recent, -min(self::RECENT, count($ordered) - 1)));
        $fresh = array_values(array_filter($ordered, static fn(int $id): bool => !isset($recent[$id])));
        $stale = array_values(array_filter($ordered, static fn(int $id): bool => isset($recent[$id])));

        return [...$fresh, ...$stale];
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
