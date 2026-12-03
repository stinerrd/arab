<?php

declare(strict_types=1);

namespace Arab\Practice;

use Random\Randomizer;

/**
 * Упражнение «выбери перевод»: слово на одном языке и OPTIONS вариантов на
 * изучаемом (учит арабский — русское слово и арабские варианты, учит русский
 * — наоборот), верный — один. Выбор записей от направления не зависит:
 * варианты различаются и по-арабски, и по-русски. Чистый PHP без базы: пул записей и источник случайности
 * передаются параметрами, иначе не протестировать.
 *
 * Неверные варианты не должны быть верными по сути: у них другая форма без
 * огласовок (омограф كَتَبَ / كُتُب неотличим на слух и почти на глаз) и
 * другой перевод (два слова «лук» — оба правильный ответ). Между собой они
 * тоже различны. Похожие отвлекают лучше: сначала того же типа (слово /
 * фраза) и той же части речи, потом того же типа, потом любые. Ещё раньше
 * — те, что пользователь уже выбирал вместо этого слова (answer.chosen_entry_id).
 */
final class Choice implements Exercise
{
    public const CODE = 'choice';
    public const OPTIONS = 5;

    public static function code(): string
    {
        return self::CODE;
    }

    /** Загадать можно любую запись: и слово, и фразу. */
    public static function accepts(array $entry, string $lang): bool
    {
        return true;
    }

    public static function question(array $order, array $pool, string $lang, Randomizer $random, array $confused = []): ?array
    {
        return self::build($pool, [], $random, $order, $confused);
    }

    public static function correct(array $question, array $target, array $pool, string $response, string $lang): bool
    {
        return (int) $response === (int) $question['target'];
    }

    /**
     * @param list<array{id: int, kind: string, arabic_plain: string, translation_ru: string, part_of_speech: ?string}> $pool
     * @param list<int> $recent id последних загаданных, новые в конце
     * @param list<int>|null $order кандидаты в загаданные по приоритету (Progress\Picker); null — Queue::order
     * @param array<int, list<int>> $confused загаданный => что выбирали вместо него, частые первыми
     * @return array{target: int, options: list<int>}|null null — в словаре не набрать OPTIONS различных записей
     */
    public static function build(array $pool, array $recent, Randomizer $random, ?array $order = null, array $confused = []): ?array
    {
        if (count($pool) < self::OPTIONS) {
            return null;
        }

        $shuffled = Queue::order($pool, $recent, $random);
        $byId = array_column($shuffled, null, 'id');
        $targets = $order === null
            ? $shuffled
            : array_values(array_filter(array_map(static fn(int $id): ?array => $byId[$id] ?? null, $order)));

        foreach ($targets as $target) {
            $rank = array_flip($confused[$target['id']] ?? []);
            $candidates = $shuffled;
            // Сначала спутанные с этим словом, потом ближе по типу; дальше
            // distractors() оставит первую из одинаковых.
            usort($candidates, static fn(array $a, array $b): int => [$rank[$a['id']] ?? PHP_INT_MAX, self::closeness($target, $a)]
                <=> [$rank[$b['id']] ?? PHP_INT_MAX, self::closeness($target, $b)]);

            $distractors = self::distractors($candidates, $target);
            if (count($distractors) < self::OPTIONS - 1) {
                continue;
            }

            $options = [$target['id']];
            foreach (array_slice($distractors, 0, self::OPTIONS - 1) as $entry) {
                $options[] = $entry['id'];
            }

            return ['target' => $target['id'], 'options' => $random->shuffleArray($options)];
        }

        return null;
    }

    /** Русский перевод без регистра, крайних пробелов и разницы ё/е: «Тёплый» и «теплый » — одно. */
    public static function translationKey(string $translation): string
    {
        $key = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $translation) ?? $translation));

        return str_replace(mb_chr(0x0451), mb_chr(0x0435), $key);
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
