<?php

declare(strict_types=1);

namespace Arab\Suggest;

use Arab\I18n;
use Arab\ArabicText;
use Arab\Dictionary\Grammar;
use Arab\Dictionary\TransliterationRu;
use Arab\Text;

/**
 * Автозаполнение карточки слова. Модели доверяем как черновику: каждое поле
 * ответа проверяется, недопустимое отбрасывается, а арабское слово, которое
 * ввёл человек, модель может только огласовать — не заменить.
 */
final class Suggester
{
    private const MAX_NEW_CATEGORIES = 2;

    public function __construct(private readonly Model $model)
    {
    }

    /**
     * @param list<array{id: int|string, name_ru: ?string, name_ar: ?string}> $categories категории словаря
     * @param list<array{id: int|string, code: string, name_ru: string}> $dialects
     * @return array<string, mixed>
     * @throws SuggestException
     */
    public function suggest(?string $arabic, ?string $russian, string $kind, array $categories, array $dialects): array
    {
        $arabic = Text::nullable($arabic);
        $russian = Text::nullable($russian);

        if ($arabic !== null && !ArabicText::containsArabic($arabic)) {
            $arabic = null;
        }

        if ($arabic === null && $russian === null) {
            throw new SuggestException('Введи слово по-арабски или перевод на русский.');
        }

        $raw = $this->model->complete(
            self::system(),
            self::prompt($arabic, $russian, $kind, $categories, $dialects),
            self::schema(array_column($dialects, 'code')),
        );

        return $this->clean($raw, $arabic, $russian, $categories, $dialects);
    }

    /**
     * @param array<string, mixed> $raw
     * @param list<array<string, mixed>> $categories
     * @param list<array<string, mixed>> $dialects
     * @return array<string, mixed>
     */
    public function clean(array $raw, ?string $arabic, ?string $russian, array $categories, array $dialects): array
    {
        $warnings = [];

        $suggestedArabic = self::arabicOrNull($raw['arabic'] ?? null, 300);
        $finalArabic = $suggestedArabic;

        if ($arabic !== null) {
            if (ArabicText::hasHarakat($arabic)) {
                $finalArabic = $arabic;
            } elseif ($suggestedArabic === null || ArabicText::plain($suggestedArabic) !== ArabicText::plain($arabic)) {
                $finalArabic = $arabic;
                if ($suggestedArabic !== null) {
                    $warnings[] = I18n::t('Gemini предложил другое написание ({ar}) — оставлено как введено, огласовки не добавлены.', ['ar' => $suggestedArabic]);
                }
            } elseif (!ArabicText::hasHarakat($suggestedArabic)) {
                $warnings[] = I18n::t('Gemini не расставил огласовки.');
            }
        } elseif ($finalArabic === null) {
            throw new SuggestException('Gemini не нашёл арабского слова для этого перевода.');
        }

        $kind = is_string($raw['kind'] ?? null) && isset(Grammar::KINDS[$raw['kind']]) ? $raw['kind'] : null;
        $partOfSpeech = is_string($raw['part_of_speech'] ?? null) && isset(Grammar::PARTS_OF_SPEECH[$raw['part_of_speech']]) ? $raw['part_of_speech'] : null;
        $gender = is_string($raw['gender'] ?? null) && isset(Grammar::GENDERS[$raw['gender']]) ? $raw['gender'] : null;

        $root = ArabicText::root(is_string($raw['root'] ?? null) ? $raw['root'] : null);
        if ($root !== null && (mb_strlen($root) < 2 || mb_strlen($root) > 5)) {
            $root = null;
        }

        [$categoryIds, $newCategories] = self::categories($raw, $categories);

        return [
            'arabic' => $finalArabic,
            'transliteration' => self::text($raw['transliteration'] ?? null, 300),
            'translation_ru' => $russian ?? self::text($raw['translation_ru'] ?? null, 500),
            'transliteration_ru' => TransliterationRu::clean($raw['transliteration_ru'] ?? null),
            'translation_de' => self::text($raw['translation_de'] ?? null, 500),
            'kind' => $kind,
            'root' => $root === null ? null : implode(' ', mb_str_split($root)),
            'plural' => self::arabicOrNull($raw['plural'] ?? null, 300),
            'part_of_speech' => $partOfSpeech,
            'gender' => $gender,
            'note' => self::text($raw['note'] ?? null, 1000),
            'other_meanings' => self::text($raw['other_meanings'] ?? null, 500),
            'categories' => $categoryIds,
            'new_categories' => $newCategories,
            'variants' => self::variants($raw, $dialects, ArabicText::plain($finalArabic)),
            'warnings' => $warnings,
        ];
    }

    private static function system(): string
    {
        return self::SYSTEM . "\n- transliteration_ru: the Russian translation_ru exactly as returned (the given Russian, if any), as a\n  " . str_replace("\n", "\n  ", TransliterationRu::FORMAT) . "\n";
    }

    private const SYSTEM = <<<'TXT'
            You are an Arabic lexicographer helping a Russian-speaking learner of Modern Standard Arabic (MSA) fill one card of a personal dictionary. Return exactly one card as JSON.

            Input: an Arabic word or phrase, a Russian translation, or both.
            - If Arabic is given, the card is about that exact word. Keep exactly the same letters: never add, drop or replace a letter, not even alif or hamza forms. Only add diacritics.
            - If only Russian is given, choose the most common MSA equivalent for the most common meaning. List other common meanings of the Russian word, with their Arabic, in other_meanings.

            Fields:
            - arabic: the MSA form in Arabic script with full diacritics (fatha, kasra, damma, sukun, shadda). Nouns and adjectives: singular, indefinite, without the final case vowel or tanwin (كِتَاب, not كِتَابٌ). Verbs: 3rd person masculine singular past with final fatha (كَتَبَ). Phrases: fully vowelled as normally read.
            - transliteration: simple Latin; long vowels ā ī ū; ʿ for ʿayn, ʾ for hamza; ḥ ṣ ḍ ṭ ẓ for emphatics; kh, gh, sh, th, dh.
            - translation_ru: concise Russian; several meanings separated by "; ". translation_de: concise German.
            - kind: "phrase" for multi-word expressions, otherwise "word".
            - root: root letters separated by spaces ("ك ت ب"); null for phrases, particles and loanwords without a root.
            - plural: for nouns and adjectives, the usual plural with full diacritics (broken plural if one exists); several forms separated by "، "; otherwise null.
            - part_of_speech and gender (gender only for nouns and adjectives); null when not applicable.
            - categories: 0-3 names copied exactly from the provided list that fit the word. new_categories: 0-2 short Russian topic names only if nothing in the list fits.
            - variants: how the word is commonly said in each listed dialect, Arabic script as pronounced with diacritics, plus transliteration. Leave a dialect out if it is the same as MSA or if you are not sure. Never invent.
            - note: one short Russian sentence only if genuinely useful (irregularity, usage); otherwise null.
            TXT;

    /**
     * @param list<array<string, mixed>> $categories
     * @param list<array<string, mixed>> $dialects
     */
    private static function prompt(?string $arabic, ?string $russian, string $kind, array $categories, array $dialects): string
    {
        $names = [];
        foreach ($categories as $category) {
            foreach (['name_ru', 'name_ar'] as $field) {
                if (($category[$field] ?? null) !== null) {
                    $names[] = $category[$field];
                }
            }
        }

        return json_encode([
            'arabic' => $arabic,
            'russian' => $russian,
            'kind_hint' => $kind,
            'existing_categories' => $names,
            'dialects' => array_map(static fn(array $d): array => ['code' => $d['code'], 'name' => $d['name_ru']], $dialects),
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    }

    /**
     * Схема ответа в подмножестве OpenAPI, которое понимает Gemini.
     *
     * @param list<string> $dialectCodes
     * @return array<string, mixed>
     */
    public static function schema(array $dialectCodes): array
    {
        $string = ['type' => 'STRING'];
        $nullable = ['type' => 'STRING', 'nullable' => true];
        $enum = static fn(array $values, bool $nullable): array => ['type' => 'STRING', 'format' => 'enum', 'enum' => array_values($values)] + ($nullable ? ['nullable' => true] : []);

        return [
            'type' => 'OBJECT',
            'properties' => [
                'arabic' => $string,
                'transliteration' => $string,
                'translation_ru' => $string,
                'transliteration_ru' => $nullable,
                'translation_de' => $nullable,
                'kind' => $enum(array_keys(Grammar::KINDS), false),
                'root' => $nullable,
                'plural' => $nullable,
                'part_of_speech' => $enum(array_keys(Grammar::PARTS_OF_SPEECH), true),
                'gender' => $enum(array_keys(Grammar::GENDERS), true),
                'note' => $nullable,
                'other_meanings' => $nullable,
                'categories' => ['type' => 'ARRAY', 'items' => $string],
                'new_categories' => ['type' => 'ARRAY', 'items' => $string],
                'variants' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'dialect' => $enum($dialectCodes, false),
                            'arabic' => $string,
                            'transliteration' => $nullable,
                        ],
                        'required' => ['dialect', 'arabic'],
                    ],
                ],
            ],
            'required' => ['arabic', 'transliteration', 'translation_ru', 'kind', 'categories', 'variants'],
        ];
    }

    /**
     * Имена из ответа → id существующих категорий; не найденное — в новые.
     *
     * @param array<string, mixed> $raw
     * @param list<array<string, mixed>> $categories
     * @return array{list<int>, list<string>}
     */
    private static function categories(array $raw, array $categories): array
    {
        $byKey = [];
        foreach ($categories as $category) {
            if (($category['name_ru'] ?? null) !== null) {
                $byKey[Text::key($category['name_ru'])] = (int) $category['id'];
            }
            if (($category['name_ar'] ?? null) !== null) {
                $byKey[ArabicText::plain($category['name_ar'])] = (int) $category['id'];
            }
        }

        $ids = [];
        $new = [];

        $candidates = array_merge(self::strings($raw['categories'] ?? []), self::strings($raw['new_categories'] ?? []));

        foreach ($candidates as $name) {
            $key = ArabicText::containsArabic($name) ? ArabicText::plain($name) : Text::key($name);

            if (isset($byKey[$key])) {
                $ids[$byKey[$key]] = true;
            } elseif (count($new) < self::MAX_NEW_CATEGORIES && mb_strlen($name) <= 100 && !isset($new[$key])) {
                $new[$key] = $name;
            }
        }

        return [array_keys($ids), array_values($new)];
    }

    /**
     * @param array<string, mixed> $raw
     * @param list<array<string, mixed>> $dialects
     * @return list<array<string, mixed>>
     */
    private static function variants(array $raw, array $dialects, string $mainPlain): array
    {
        $byCode = [];
        foreach ($dialects as $dialect) {
            $byCode[$dialect['code']] = $dialect;
        }

        $result = [];
        $seen = [];

        foreach (is_array($raw['variants'] ?? null) ? $raw['variants'] : [] as $variant) {
            if (!is_array($variant)) {
                continue;
            }

            $dialect = $byCode[$variant['dialect'] ?? ''] ?? null;
            $arabic = self::arabicOrNull($variant['arabic'] ?? null, 300);

            if ($dialect === null || $arabic === null) {
                continue;
            }

            $key = $dialect['code'] . '|' . ArabicText::plain($arabic);
            if (isset($seen[$key]) || ArabicText::plain($arabic) === $mainPlain) {
                continue;
            }
            $seen[$key] = true;

            $result[] = [
                'dialect_id' => (int) $dialect['id'],
                'dialect_name' => $dialect['name_ru'],
                'arabic' => $arabic,
                'transliteration' => self::text($variant['transliteration'] ?? null, 300),
            ];
        }

        return $result;
    }

    private static function text(mixed $value, int $max): ?string
    {
        $value = Text::nullable($value);

        return $value === null ? null : mb_substr($value, 0, $max);
    }

    private static function arabicOrNull(mixed $value, int $max): ?string
    {
        $value = self::text($value, $max);

        return $value !== null && ArabicText::containsArabic($value) ? $value : null;
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_filter(array_map([Text::class, 'nullable'], $value)));
    }
}
