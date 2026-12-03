<?php

declare(strict_types=1);

namespace Arab\Progress;

/**
 * Прогресс слова — чистый PHP. Подходящие упражнения слова: active ∧
 * counts_to_progress ∧ applies_to ∧ (¬needs_audio ∨ у слова есть звук).
 * Прогресс = Σ weight × min(counted / N, 1) / Σ weight по подходящим;
 * изучено — 100 %. Новое упражнение честно понижает прогресс изученных.
 *
 * Тот же расчёт в SQL — Answers::statusSql (фильтр словаря и сводка на
 * главной); ProgressTest сверяет их между собой.
 */
final class Score
{
    public const LEARNED = 'learned';
    public const LEARNING = 'learning';
    public const NEW = 'new';
    public const STATUSES = [self::LEARNED, self::LEARNING, self::NEW];

    /**
     * @param list<array<string, mixed>> $exercises строки exercise
     * @return list<array<string, mixed>>
     */
    public static function applicable(array $exercises, string $kind, bool $hasAudio): array
    {
        return array_values(array_filter(
            $exercises,
            static fn(array $x): bool => (int) $x['active'] === 1
                && (int) $x['counts_to_progress'] === 1
                && self::appliesTo($x, $kind)
                && ((int) $x['needs_audio'] === 0 || $hasAudio),
        ));
    }

    /** Подходит ли упражнение к записи этого типа (word / phrase). */
    public static function appliesTo(array $exercise, string $kind): bool
    {
        return $exercise['applies_to'] === 'any' || $exercise['applies_to'] === $kind;
    }

    /**
     * Доля 0…1. Подходящих упражнений нет — 0: изучать нечем.
     *
     * @param list<array<string, mixed>> $applicable
     * @param array<int, int> $counted exercise_id => counted
     */
    public static function fraction(array $applicable, array $counted, int $required): float
    {
        $total = 0;
        $done = 0.0;

        foreach ($applicable as $x) {
            $weight = max(1, (int) $x['weight']);
            $total += $weight;
            $done += $weight * self::share($counted[(int) $x['id']] ?? 0, $required);
        }

        return $total === 0 ? 0.0 : $done / $total;
    }

    /** min(counted / N, 1). */
    public static function share(int $counted, int $required): float
    {
        return min($counted / max(1, $required), 1.0);
    }

    public static function status(float $fraction, bool $answered): string
    {
        if (!$answered) {
            return self::NEW;
        }

        return $fraction >= 1.0 ? self::LEARNED : self::LEARNING;
    }

    /**
     * Отрезки полосы в словаре: по подходящему упражнению, ширина — вес.
     *
     * @param list<array<string, mixed>> $applicable
     * @param array<int, int> $counted
     * @return list<array{code: string, name_ru: string, name_ar: string, weight: int, counted: int, share: float}>
     */
    public static function segments(array $applicable, array $counted, int $required): array
    {
        return array_map(static fn(array $x): array => [
            'code' => (string) $x['code'],
            'name_ru' => (string) $x['name_ru'],
            'name_ar' => (string) $x['name_ar'],
            'weight' => max(1, (int) $x['weight']),
            'counted' => min($counted[(int) $x['id']] ?? 0, max(1, $required)),
            'share' => self::share($counted[(int) $x['id']] ?? 0, $required),
        ], $applicable);
    }
}
