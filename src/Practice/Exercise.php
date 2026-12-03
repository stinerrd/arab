<?php

declare(strict_types=1);

namespace Arab\Practice;

use Random\Randomizer;

/**
 * Общее у упражнений: строка справочника exercise (code) и класс с этим
 * интерфейсом, зарегистрированный в Exercises. Чистый PHP: пул записей,
 * порядок загадывания (Progress\Picker) и случайность — параметрами.
 */
interface Exercise
{
    /** exercise.code */
    public static function code(): string;

    /**
     * Годится ли запись в загаданные, когда учат $lang.
     *
     * @param array{id: int, kind: string, arabic_plain: string, translation_ru: string} $entry
     */
    public static function accepts(array $entry, string $lang): bool;

    /**
     * Вопрос: первый годный загаданный из $order.
     *
     * @param list<int> $order id кандидатов в загаданные по приоритету
     * @param list<array<string, mixed>> $pool весь словарь (practicePool)
     * @param array<int, list<int>> $confused загаданный => что пользователь выбирал вместо него
     * @return array{target: int}|null null — задать нечего
     */
    public static function question(array $order, array $pool, string $lang, Randomizer $random, array $confused = []): ?array;

    /**
     * Верен ли ответ $response на вопрос $question.
     *
     * @param array{target: int} $question
     * @param array<string, mixed> $target запись загаданного
     * @param list<array<string, mixed>> $pool
     */
    public static function correct(array $question, array $target, array $pool, string $response, string $lang): bool;
}
