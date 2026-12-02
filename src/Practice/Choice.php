<?php

declare(strict_types=1);

namespace Arab\Practice;

use Random\Randomizer;

/**
 * Упражнение «выбери перевод»: русское слово и OPTIONS арабских вариантов,
 * верный — один. Чистый PHP без базы: пул записей и источник случайности
 * передаются параметрами, иначе не протестировать.
 *
 * Неверные варианты не должны быть верными по сути: у них другая форма без
 * огласовок (омограф كَتَبَ / كُتُب неотличим на слух и почти на глаз) и
 * другой перевод (два слова «лук» — оба правильный ответ). Между собой они
 * тоже различны. Похожие отвлекают лучше: сначала того же типа (слово /
 * фраза) и той же части речи, потом того же типа, потом любые.
 */
final class Choice
{
    public const OPTIONS = 5;

    /** Сколько последних загаданных не повторять, если словарь позволяет. */
    public const RECENT = 5;

    /**
     * @param list<array{id: int, kind: string, arabic_plain: string, translation_ru: string, part_of_speech: ?string}> $pool
     * @param list<int> $recent id последних загаданных, новые в конце
     * @return array{target: int, options: list<int>}|null null — в словаре не набрать OPTIONS различных записей
     */
    public static function build(array $pool, array $recent, Randomizer $random): ?array
    {
        if (count($pool) < self::OPTIONS) {
            return null;
        }

        // Последние загаданные — в конец очереди, а не прочь: в маленьком
        // словаре годными могут оказаться только они.
        $recent = array_flip(array_slice($recent, -min(self::RECENT, count($pool) - 1)));
        $shuffled = $random->shuffleArray($pool);
        usort($shuffled, static fn(array $a, array $b): int => isset($recent[$a['id']]) <=> isset($recent[$b['id']]));

        foreach ($shuffled as $target) {
            $distractors = self::distractors($shuffled, $target);
            if (count($distractors) < self::OPTIONS - 1) {
                continue;
            }

            usort($distractors, static fn(array $a, array $b): int => self::closeness($target, $a) <=> self::closeness($target, $b));

            $options = [$target['id']];
            foreach (array_slice($distractors, 0, self::OPTIONS - 1) as $entry) {
                $options[] = $entry['id'];
            }

            return ['target' => $target['id'], 'options' => $random->shuffleArray($options)];
        }

        return null;
    }

    /** Русский перевод без регистра и крайних пробелов: «Лук» и «лук » — одно. */
    public static function translationKey(string $translation): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $translation) ?? $translation));
    }

    /**
     * Записи, годные в неверные варианты к $target, без повторов между собой.
     * Порядок входа сохраняется: первая из одинаковых остаётся.
     *
     * @param list<array<string, mixed>> $pool
     * @param array<string, mixed> $target
     * @return list<array<string, mixed>>
     */
    private static function distractors(array $pool, array $target): array
    {
        $plains = [$target['arabic_plain'] => true];
        $translations = [self::translationKey($target['translation_ru']) => true];
        $result = [];

        foreach ($pool as $entry) {
            $key = self::translationKey($entry['translation_ru']);
            if (isset($plains[$entry['arabic_plain']]) || isset($translations[$key])) {
                continue;
            }
            $plains[$entry['arabic_plain']] = true;
            $translations[$key] = true;
            $result[] = $entry;
        }

        return $result;
    }

    /** 0 — того же типа и части речи, 1 — того же типа, 2 — другого. */
    private static function closeness(array $target, array $entry): int
    {
        if ($entry['kind'] !== $target['kind']) {
            return 2;
        }

        return $target['part_of_speech'] !== null && $entry['part_of_speech'] === $target['part_of_speech'] ? 0 : 1;
    }
}
