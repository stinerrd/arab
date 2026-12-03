<?php

declare(strict_types=1);

namespace Arab\Dictionary;

use Arab\ArabicText;
use Arab\Text;

/**
 * Строка entry.search_text и приведение поискового запроса к той же форме.
 * Обе стороны приводятся одинаково, и LIKE сравнивает побайтно одинаковые
 * строки — регистр кириллицы и огласовки SQLite знать не нужно.
 */
final class SearchText
{
    /**
     * @param array<string, mixed> $entry
     * @param list<array<string, mixed>> $variants
     */
    public static function build(array $entry, array $variants): string
    {
        $parts = [
            Text::key($entry['translation_ru'] ?? null),
            Text::key($entry['translation_de'] ?? null),
            Text::key($entry['transliteration'] ?? null),
            TransliterationRu::plain($entry['transliteration_ru'] ?? null),
            ArabicText::plain($entry['arabic'] ?? null),
            ArabicText::plain($entry['plural'] ?? null),
        ];

        foreach ($variants as $variant) {
            $parts[] = ArabicText::plain($variant['arabic'] ?? null);
            $parts[] = Text::key($variant['transliteration'] ?? null);
        }

        return implode("\n", array_values(array_filter($parts, static fn(string $p): bool => $p !== '')));
    }

    /** Запрос в форме search_text: арабский — без огласовок, остальное — ключом. */
    public static function query(string $query): string
    {
        return ArabicText::containsArabic($query) ? ArabicText::plain($query) : Text::key($query);
    }

    /** Шаблон для LIKE … ESCAPE '\': % и _ из запроса ищутся буквально. */
    public static function likePattern(string $normalized): string
    {
        return '%' . strtr($normalized, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
    }
}
