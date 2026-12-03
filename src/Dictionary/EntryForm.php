<?php

declare(strict_types=1);

namespace Arab\Dictionary;

use Arab\I18n;
use Arab\ArabicText;
use Arab\Text;

/**
 * Разбор и проверка формы слова. Без базы: только то, что можно проверить по
 * самим данным. Существование категорий проверяет репозиторий.
 */
final class EntryForm
{
    private const MAX = [
        'arabic' => 300,
        'transliteration' => 300,
        'transliteration_ru' => TransliterationRu::MAX,
        'translation_ru' => 500,
        'translation_de' => 500,
        'plural' => 300,
        'note' => 4000,
    ];

    public const MAX_CATEGORY_NAME = 100;

    /**
     * @param array<string, mixed> $values поля entry, готовые к записи
     * @param list<int> $categoryIds
     * @param list<string> $newCategories
     * @param array<string, string> $errors поле => сообщение
     */
    private function __construct(
        public readonly array $values,
        public readonly array $categoryIds,
        public readonly array $newCategories,
        public readonly bool $confirmDuplicate,
        public readonly array $errors,
    ) {
    }

    /** @param array<string, mixed> $post */
    public static function fromPost(array $post): self
    {
        $errors = [];

        $kind = is_string($post['kind'] ?? null) ? $post['kind'] : 'word';
        if (!isset(Grammar::KINDS[$kind])) {
            $errors['kind'] = 'Неизвестный тип записи.';
            $kind = 'word';
        }

        $arabic = Text::nullable($post['arabic'] ?? null);
        if ($arabic === null) {
            $errors['arabic'] = 'Нужно арабское написание.';
        } elseif (!ArabicText::containsArabic($arabic)) {
            $errors['arabic'] = 'Здесь должны быть арабские буквы.';
        }

        $translationRu = Text::nullable($post['translation_ru'] ?? null);
        if ($translationRu === null) {
            $errors['translation_ru'] = 'Нужен перевод на русский.';
        }

        $rootInput = Text::nullable($post['root'] ?? null);
        $root = ArabicText::root($rootInput);
        if ($rootInput !== null && $root === null) {
            $errors['root'] = 'Корень — арабскими буквами, например «ك ت ب».';
        } elseif ($root !== null && (mb_strlen($root) < 2 || mb_strlen($root) > 5)) {
            $errors['root'] = 'В корне обычно 3 или 4 буквы.';
        }

        $plural = Text::nullable($post['plural'] ?? null);
        if ($plural !== null && !ArabicText::containsArabic($plural)) {
            $errors['plural'] = 'Множественное число — арабскими буквами.';
        }

        $partOfSpeech = Text::nullable($post['part_of_speech'] ?? null);
        if ($partOfSpeech !== null && !isset(Grammar::PARTS_OF_SPEECH[$partOfSpeech])) {
            $errors['part_of_speech'] = 'Неизвестная часть речи.';
            $partOfSpeech = null;
        }

        $gender = Text::nullable($post['gender'] ?? null);
        if ($gender !== null && !isset(Grammar::GENDERS[$gender])) {
            $errors['gender'] = 'Неизвестный род.';
            $gender = null;
        }

        $values = [
            'kind' => $kind,
            'arabic' => $arabic,
            'arabic_plain' => $arabic === null ? null : ArabicText::plain($arabic),
            'transliteration' => Text::nullable($post['transliteration'] ?? null),
            'transliteration_ru' => Text::nullable($post['transliteration_ru'] ?? null),
            'translation_ru' => $translationRu,
            'translation_de' => Text::nullable($post['translation_de'] ?? null),
            'note' => Text::multiline($post['note'] ?? null),
            'root' => $root,
            'plural' => $plural,
            'part_of_speech' => $partOfSpeech,
            'gender' => $gender,
        ];

        foreach (self::MAX as $field => $max) {
            if ($values[$field] !== null && mb_strlen($values[$field]) > $max && !isset($errors[$field])) {
                $errors[$field] = "Слишком длинно: не больше {$max} символов.";
            }
        }

        $newCategories = self::splitNames($post['new_categories'] ?? []);
        foreach ($newCategories as $name) {
            if (mb_strlen($name) > self::MAX_CATEGORY_NAME) {
                $errors['categories'] = I18n::t('Название категории не длиннее {n} символов.', ['n' => self::MAX_CATEGORY_NAME]);
            }
        }

        return new self(
            $values,
            self::ids($post['categories'] ?? []),
            $newCategories,
            ($post['confirm_duplicate'] ?? '') === '1',
            $errors,
        );
    }

    /**
     * Значения из записи в базе — для формы правки.
     *
     * @param array<string, mixed> $entry
     */
    public static function fromEntry(array $entry): self
    {
        $values = [];
        foreach (['kind', 'arabic', 'arabic_plain', 'transliteration', 'transliteration_ru', 'translation_ru', 'translation_de', 'note', 'root', 'plural', 'part_of_speech', 'gender'] as $field) {
            $values[$field] = $entry[$field] ?? null;
        }

        $ids = array_map(static fn(array $c): int => (int) $c['id'], $entry['categories'] ?? []);

        return new self($values, $ids, [], false, []);
    }

    /**
     * Пустая форма; для «сохранить и добавить ещё» — с категориями и типом
     * прошлого слова.
     *
     * @param list<int> $categoryIds
     */
    public static function blank(array $categoryIds = [], string $kind = 'word'): self
    {
        $form = self::fromPost(['kind' => isset(Grammar::KINDS[$kind]) ? $kind : 'word']);

        return new self($form->values, $categoryIds, [], false, []);
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    /** Ошибку, найденную репозиторием (конфликт имён категорий), — в форму. */
    public function withError(string $field, string $message): self
    {
        return new self($this->values, $this->categoryIds, $this->newCategories, $this->confirmDuplicate, $this->errors + [$field => $message]);
    }

    /**
     * Новые категории приходят полями new_categories[] (из JS) или одной
     * строкой через запятую (без JS). Делим по «,», «،» и «;».
     *
     * @return list<string>
     */
    public static function splitNames(mixed $raw): array
    {
        $chunks = is_array($raw) ? $raw : [$raw];
        $names = [];
        $seen = [];

        foreach ($chunks as $chunk) {
            if (!is_string($chunk)) {
                continue;
            }

            foreach (preg_split('/[,;\x{060C}]/u', $chunk) ?: [] as $part) {
                $name = Text::nullable($part);
                if ($name === null) {
                    continue;
                }

                $key = ArabicText::containsArabic($name) ? ArabicText::plain($name) : Text::key($name);
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $names[] = $name;
                }
            }
        }

        return $names;
    }

    /** @return list<int> */
    private static function ids(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $ids = [];
        foreach ($raw as $value) {
            if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
                $ids[(int) $value] = true;
            }
        }

        return array_keys($ids);
    }
}
