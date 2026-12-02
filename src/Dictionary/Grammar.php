<?php

declare(strict_types=1);

namespace Arab\Dictionary;

/**
 * Допустимые значения грамматических полей и их подписи. Ключи совпадают с
 * CHECK в db/migrations/002_dictionary.sql.
 */
final class Grammar
{
    public const KINDS = [
        'word' => 'слово',
        'phrase' => 'фраза',
    ];

    public const PARTS_OF_SPEECH = [
        'noun' => 'существительное',
        'verb' => 'глагол',
        'adjective' => 'прилагательное',
        'adverb' => 'наречие',
        'pronoun' => 'местоимение',
        'preposition' => 'предлог',
        'particle' => 'частица',
    ];

    public const GENDERS = [
        'm' => 'мужской род',
        'f' => 'женский род',
    ];
}
