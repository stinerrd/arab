<?php

declare(strict_types=1);

namespace Arab;

/**
 * Ключ для сравнения и поиска нелатинского и латинского текста.
 *
 * LIKE и lower() в SQLite не знают регистра кириллицы и умлаутов, поэтому
 * сравнение идёт по заранее приведённой строке, а не по сырому полю.
 */
final class Text
{
    /** Транслитерация пишется по-разному: «kitāb», «kitab», «ḥubb», «7ubb». */
    private const LATIN_FOLD = [
        'ā' => 'a', 'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a',
        'ī' => 'i', 'í' => 'i', 'ì' => 'i', 'î' => 'i',
        'ū' => 'u', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ē' => 'e', 'é' => 'e', 'è' => 'e', 'ê' => 'e',
        'ō' => 'o', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o',
        'ý' => 'y',
        'ḥ' => 'h', 'ḫ' => 'h', 'ẖ' => 'h',
        'ṣ' => 's', 'š' => 's', 'ś' => 's',
        'ḍ' => 'd', 'ḏ' => 'd',
        'ṭ' => 't', 'ṯ' => 't',
        'ẓ' => 'z', 'ž' => 'z',
        'ġ' => 'g', 'ǧ' => 'g',
        'ʿ' => '', 'ʾ' => '', 'ʻ' => '', 'ʼ' => '', '’' => '', '‘' => '',
        'ß' => 'ss',
        'ё' => 'е',
    ];

    public static function key(?string $value): string
    {
        $value = mb_strtolower(trim((string) $value), 'UTF-8');
        $value = strtr($value, self::LATIN_FOLD);

        return (string) preg_replace('/\s+/u', ' ', $value);
    }

    /** Пустая строка после trim — null: в базе «нет значения», а не ''. */
    public static function nullable(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        return $value === '' ? null : $value;
    }

    /**
     * Многострочный текст (заметка): переносы строк сохраняются, лишние
     * пробелы по краям строк — нет.
     */
    public static function multiline(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = trim((string) preg_replace('/[ \t]+$/m', '', $value));

        return $value === '' ? null : $value;
    }
}
