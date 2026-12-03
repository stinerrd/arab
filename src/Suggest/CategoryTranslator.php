<?php

declare(strict_types=1);

namespace Arab\Suggest;

use Arab\ArabicText;
use Arab\Dictionary\Categories;
use Arab\Text;
use DomainException;

/**
 * Арабские имена для категорий, введённых по-русски. Модели доверяем как
 * черновику: ответ — только арабские буквы, огласовки и пробелы, коротко;
 * остальное отбрасывается, и категория остаётся без арабского имени.
 */
final class CategoryTranslator
{
    private const MAX_LENGTH = 60;

    public function __construct(private readonly Model $model)
    {
    }

    /**
     * @param list<string> $names русские имена
     * @return array<string, string> русское имя (как передано) => арабское
     * @throws SuggestException
     */
    public function translate(array $names): array
    {
        $names = array_values(array_unique(array_filter(array_map([Text::class, 'nullable'], $names))));

        if ($names === []) {
            return [];
        }

        $raw = $this->model->complete(self::SYSTEM, self::prompt($names), self::schema());

        return self::clean($raw, $names);
    }

    /**
     * Дописать арабские имена категориям, у которых есть только русское.
     * Имя, уже занятое другой категорией, пропускается — пусть решит человек.
     *
     * @param list<int>|null $ids только эти; null — все без арабского имени
     * @return int сколько категорий получили арабское имя
     * @throws SuggestException
     */
    public function fill(Categories $categories, string $owner, ?array $ids = null): int
    {
        $missing = $categories->missingArabic($owner, $ids);
        $names = $this->translate(array_column($missing, 'name_ru'));
        $done = 0;

        foreach ($missing as $category) {
            $arabic = $names[$category['name_ru']] ?? null;
            if ($arabic === null) {
                continue;
            }
            try {
                $categories->update($owner, (int) $category['id'], $category['name_ru'], $arabic);
                $done++;
            } catch (DomainException) {
            }
        }

        return $done;
    }

    /**
     * @param array<string, mixed> $raw
     * @param list<string> $names
     * @return array<string, string>
     */
    public static function clean(array $raw, array $names): array
    {
        $byKey = [];
        foreach ($names as $name) {
            $byKey[Text::key($name)] = $name;
        }

        $result = [];
        foreach (is_array($raw['items'] ?? null) ? $raw['items'] : [] as $item) {
            $name = $byKey[Text::key((string) ($item['ru'] ?? ''))] ?? null;
            $arabic = Text::nullable(is_string($item['ar'] ?? null) ? $item['ar'] : null);

            if ($name === null || $arabic === null || isset($result[$name])) {
                continue;
            }
            $arabic = preg_replace('/\s+/u', ' ', $arabic) ?? $arabic;
            if (mb_strlen($arabic) > self::MAX_LENGTH || preg_match('/^[\p{Arabic}\s]+$/u', $arabic) !== 1 || ArabicText::plain($arabic) === '') {
                continue;
            }
            $result[$name] = $arabic;
        }

        return $result;
    }

    private const SYSTEM = <<<'TXT'
        You translate category names of a personal Arabic vocabulary notebook from Russian
        into Modern Standard Arabic. Categories are topics like "food", "weather", "family".
        Rules: give the usual short MSA name (1–3 words) with full harakat; prefer the form
        used as a topic heading (often with the definite article al-, as for "weather");
        Arabic script only, no Latin, no transliteration, no explanations.
        Return every input name in "ru" exactly as given.
        TXT;

    /** @param list<string> $names */
    private static function prompt(array $names): string
    {
        return "Categories:\n" . implode("\n", array_map(static fn(string $n): string => '- ' . $n, $names));
    }

    /** @return array<string, mixed> */
    public static function schema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'items' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => ['ru' => ['type' => 'STRING'], 'ar' => ['type' => 'STRING']],
                        'required' => ['ru', 'ar'],
                    ],
                ],
            ],
            'required' => ['items'],
        ];
    }
}
