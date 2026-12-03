<?php

declare(strict_types=1);

namespace Arab\Progress;

use Arab\Practice\Queue;
use DateTimeZone;
use Random\Randomizer;

/**
 * Порядок загадывания по прогрессу, на одно упражнение. Чистый PHP: время,
 * часовой пояс и случайность — параметрами.
 *
 * 1. В работе: ответ уже был, counted < N и сегодня (Берлин) по этому
 *    упражнению не засчитано. Сначала с ошибкой за последние
 *    RECENT_WRONG секунд, потом с меньшим counted.
 * 2. Новые (ни одного ответа пользователя ни в одном упражнении) — пока за
 *    сегодня новых меньше лимита new_per_day.
 * 3. Изученные (counted ≥ N) — проверка; примерно в каждом LEARNED_EVERY-м
 *    вопросе они идут первыми.
 * 4. Остальное: засчитанные сегодня, затем новые сверх лимита — чтобы
 *    упражнение не встало, когда годных больше нет.
 *
 * Последние загаданные (Queue) уходят в конец при любом приоритете — одно
 * слово не загадывается два раза подряд.
 */
final class Picker
{
    public const RECENT_WRONG = 3 * 86400;
    public const LEARNED_EVERY = 10;

    /**
     * @param list<int> $candidates записи, к которым упражнение подходит
     * @param array<int, array{counted: int, last_counted_at: ?int, last_wrong_at: ?int}> $progress word_progress этого упражнения
     * @param array<int, int> $firstAnswered entry_id => время первого ответа пользователя (любое упражнение)
     * @param list<int> $recent последние загаданные, новые в конце
     * @return list<int>
     */
    public static function order(
        array $candidates,
        array $progress,
        array $firstAnswered,
        array $recent,
        int $now,
        DateTimeZone $zone,
        int $required,
        int $newPerDay,
        Randomizer $random,
    ): array {
        $working = [];
        $new = [];
        $learned = [];
        $countedToday = [];

        foreach ($random->shuffleArray($candidates) as $id) {
            $row = $progress[$id] ?? null;
            $counted = (int) ($row['counted'] ?? 0);

            if (!isset($firstAnswered[$id])) {
                $new[] = $id;
            } elseif ($counted >= $required) {
                $learned[] = $id;
            } elseif (Tally::countedOn(isset($row['last_counted_at']) ? (int) $row['last_counted_at'] : null, $now, $zone)) {
                $countedToday[] = $id;
            } else {
                $wrongRecently = isset($row['last_wrong_at']) && $now - (int) $row['last_wrong_at'] <= self::RECENT_WRONG;
                $working[] = ['id' => $id, 'key' => [$wrongRecently ? 0 : 1, $counted]];
            }
        }

        // usort стабилен: при равном ключе остаётся случайный порядок.
        usort($working, static fn(array $a, array $b): int => $a['key'] <=> $b['key']);
        $working = array_column($working, 'id');

        $room = max(0, $newPerDay - self::newToday($firstAnswered, $now, $zone));
        $newAllowed = array_slice($new, 0, $room);
        $newOver = array_slice($new, $room);

        $checkLearned = $learned !== [] && $random->getInt(1, self::LEARNED_EVERY) === 1;
        $ordered = $checkLearned
            ? [...$learned, ...$working, ...$newAllowed, ...$countedToday, ...$newOver]
            : [...$working, ...$newAllowed, ...$learned, ...$countedToday, ...$newOver];

        return Queue::demote($ordered, $recent);
    }

    /**
     * Сколько слов стали «не новыми» сегодня: первый ответ — в этот
     * берлинский день.
     *
     * @param array<int, int> $firstAnswered
     */
    public static function newToday(array $firstAnswered, int $now, DateTimeZone $zone): int
    {
        $start = Day::start($now, $zone);

        return count(array_filter($firstAnswered, static fn(int $at): bool => $at >= $start));
    }
}
