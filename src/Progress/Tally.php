<?php

declare(strict_types=1);

namespace Arab\Progress;

use Arab\Practice\Choice;
use DateTimeZone;

/**
 * Правила сводки word_progress по одному ответу. Чистый PHP: время, часовой
 * пояс и N передаются параметрами.
 *
 * - correct: correct + 1; первый верный за берлинский день засчитывается —
 *   counted + 1 (не больше N), last_counted_at = сейчас. Второй верный в тот
 *   же день прогресс не двигает: зубрёжка подряд — не запоминание.
 * - wrong: wrong + 1, counted − 1 (не ниже 0), last_wrong_at = сейчас.
 * - hinted: нейтрально, меняется только last_answered_at.
 */
final class Tally
{
    public const CORRECT = 'correct';
    public const WRONG = 'wrong';
    public const HINTED = 'hinted';
    public const RESULTS = [self::CORRECT, self::WRONG, self::HINTED];

    /**
     * @param array{counted: int, correct: int, wrong: int, last_counted_at: ?int, last_wrong_at: ?int, last_answered_at: ?int}|null $row
     *     null — по этому упражнению слово ещё не отвечали
     * @return array{counted: int, correct: int, wrong: int, last_counted_at: ?int, last_wrong_at: ?int, last_answered_at: int}
     */
    public static function apply(?array $row, string $result, int $now, int $required, DateTimeZone $zone): array
    {
        $state = [
            'counted' => (int) ($row['counted'] ?? 0),
            'correct' => (int) ($row['correct'] ?? 0),
            'wrong' => (int) ($row['wrong'] ?? 0),
            'last_counted_at' => isset($row['last_counted_at']) ? (int) $row['last_counted_at'] : null,
            'last_wrong_at' => isset($row['last_wrong_at']) ? (int) $row['last_wrong_at'] : null,
            'last_answered_at' => $now,
        ];

        switch ($result) {
            case self::CORRECT:
                $state['correct']++;
                if (!self::countedOn($state['last_counted_at'], $now, $zone)) {
                    $state['counted'] = min($state['counted'] + 1, max(1, $required));
                    $state['last_counted_at'] = $now;
                }
                break;
            case self::WRONG:
                $state['wrong']++;
                $state['counted'] = max(0, $state['counted'] - 1);
                $state['last_wrong_at'] = $now;
                break;
            case self::HINTED:
                break;
            default:
                throw new \InvalidArgumentException("Неизвестный результат ответа: {$result}");
        }

        return $state;
    }

    /** Засчитан ли верный ответ в тот же берлинский день, что $now. */
    public static function countedOn(?int $lastCountedAt, int $now, DateTimeZone $zone): bool
    {
        return $lastCountedAt !== null && Day::same($lastCountedAt, $now, $zone);
    }

    /**
     * Сбрасывать ли прогресс слова после правки: да, если изменилась форма
     * без огласовок или перевод (по Choice::translationKey) — это уже другое
     * слово. Огласовки, регистр, ё/е, пробелы — нет.
     *
     * @param array{arabic_plain: string, translation_ru: string} $before
     * @param array{arabic_plain: string, translation_ru: string} $after
     */
    public static function resetsOnEdit(array $before, array $after): bool
    {
        return $before['arabic_plain'] !== $after['arabic_plain']
            || Choice::translationKey($before['translation_ru']) !== Choice::translationKey($after['translation_ru']);
    }
}
