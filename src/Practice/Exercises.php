<?php

declare(strict_types=1);

namespace Arab\Practice;

use PDO;

/**
 * Реестр упражнений: exercise.code → класс. Новое упражнение — строка в
 * справочнике (миграцией) и класс здесь; строка без класса в прогрессе не
 * участвует, иначе слово никогда не стало бы изученным.
 */
final class Exercises
{
    /** @var array<string, class-string<Exercise>> */
    public const CLASSES = [
        Choice::CODE => Choice::class,
        Typing::CODE => Typing::class,
    ];

    /**
     * Строки справочника, у которых есть класс, по sort_order.
     *
     * @return list<array{id: int, code: string, name_ru: string, name_ar: string, applies_to: string, needs_audio: int, weight: int, counts_to_progress: int, active: int}>
     */
    public static function catalog(PDO $pdo): array
    {
        $rows = $pdo->query(
            'SELECT id, code, name_ru, name_ar, applies_to, needs_audio, weight, counts_to_progress, active
               FROM exercise ORDER BY sort_order, id'
        )->fetchAll();

        return array_values(array_map(
            static fn(array $r): array => [
                'id' => (int) $r['id'],
                'code' => (string) $r['code'],
                'name_ru' => (string) $r['name_ru'],
                'name_ar' => (string) $r['name_ar'],
                'applies_to' => (string) $r['applies_to'],
                'needs_audio' => (int) $r['needs_audio'],
                'weight' => (int) $r['weight'],
                'counts_to_progress' => (int) $r['counts_to_progress'],
                'active' => (int) $r['active'],
            ],
            array_filter($rows, static fn(array $r): bool => isset(self::CLASSES[$r['code']])),
        ));
    }

    /** @return array<string, mixed>|null строка справочника по коду */
    public static function find(array $catalog, string $code): ?array
    {
        foreach ($catalog as $row) {
            if ($row['code'] === $code) {
                return $row;
            }
        }

        return null;
    }
}
