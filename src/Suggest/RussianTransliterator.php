<?php

declare(strict_types=1);

namespace Arab\Suggest;

use Arab\Dictionary\Entries;
use Arab\Dictionary\TransliterationRu;
use Arab\Text;

/**
 * Транскрипция русских переводов латиницей с ударением (TransliterationRu)
 * для записей, где её нет. Модели доверяем как черновику: ответ, не
 * прошедший TransliterationRu::clean, отбрасывается, и запись остаётся без
 * транскрипции.
 */
final class RussianTransliterator
{
    /** Записей в одном запросе к модели. */
    public const BATCH = 40;

    public function __construct(private readonly Model $model)
    {
    }

    /**
     * @param list<string> $texts русские переводы
     * @return array<string, string> текст (как передан) => транскрипция
     * @throws SuggestException
     */
    public function transliterate(array $texts): array
    {
        $texts = array_values(array_unique(array_filter(array_map([Text::class, 'nullable'], $texts))));

        if ($texts === []) {
            return [];
        }

        $raw = $this->model->complete(self::system(), self::prompt($texts), self::schema());

        return self::clean($raw, $texts);
    }

    /**
     * Что получит каждая запись без транскрипции; в базу не пишет. Запросы
     * к модели — пачками по BATCH.
     *
     * @param list<int>|null $ids только эти; null — все без транскрипции
     * @return list<array{id: int, translation_ru: string, transliteration_ru: ?string}>
     * @throws SuggestException
     */
    public function propose(Entries $entries, ?array $ids = null): array
    {
        $result = [];

        foreach (array_chunk($entries->missingTransliterationRu($ids), self::BATCH) as $batch) {
            $found = $this->transliterate(array_column($batch, 'translation_ru'));
            foreach ($batch as $entry) {
                $result[] = $entry + ['transliteration_ru' => $found[Text::nullable($entry['translation_ru'])] ?? null];
            }
        }

        return $result;
    }

    /**
     * @param list<array{id: int, translation_ru: string, transliteration_ru: ?string}> $proposals
     * @return int сколько записей получили транскрипцию
     */
    public static function save(Entries $entries, array $proposals): int
    {
        $done = 0;
        foreach ($proposals as $proposal) {
            if ($proposal['transliteration_ru'] !== null && $entries->fillTransliterationRu($proposal['id'], $proposal['transliteration_ru'])) {
                $done++;
            }
        }

        return $done;
    }

    /**
     * @param list<int>|null $ids
     * @return int сколько записей получили транскрипцию
     * @throws SuggestException
     */
    public function fill(Entries $entries, ?array $ids = null): int
    {
        return self::save($entries, $this->propose($entries, $ids));
    }

    /**
     * @param array<string, mixed> $raw
     * @param list<string> $texts
     * @return array<string, string>
     */
    public static function clean(array $raw, array $texts): array
    {
        $byKey = [];
        foreach ($texts as $text) {
            $byKey[Text::key($text)] = $text;
        }

        $result = [];
        foreach (is_array($raw['items'] ?? null) ? $raw['items'] : [] as $item) {
            if (!is_array($item)) {
                continue;
            }
            $text = $byKey[Text::key(is_string($item['ru'] ?? null) ? $item['ru'] : '')] ?? null;
            $translit = TransliterationRu::clean($item['translit'] ?? null);

            if ($text !== null && $translit !== null && !isset($result[$text])) {
                $result[$text] = $translit;
            }
        }

        return $result;
    }

    private static function system(): string
    {
        return "You write Latin transcriptions of Russian words and phrases for an Arabic speaker learning Russian.\n"
            . TransliterationRu::FORMAT . "\n"
            . "Return every input text in \"ru\" exactly as given and its transcription in \"translit\". No explanations.";
    }

    /** @param list<string> $texts */
    private static function prompt(array $texts): string
    {
        return "Russian texts:\n" . implode("\n", array_map(static fn(string $t): string => '- ' . $t, $texts));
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
                        'properties' => ['ru' => ['type' => 'STRING'], 'translit' => ['type' => 'STRING']],
                        'required' => ['ru', 'translit'],
                    ],
                ],
            ],
            'required' => ['items'],
        ];
    }
}
