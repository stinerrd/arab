<?php

declare(strict_types=1);

namespace Arab\Http;

use Arab\Audio\TtsCache;
use Arab\I18n;
use Arab\Config;
use Arab\Dictionary\Entries;
use Arab\Dictionary\EntryFilter;
use Arab\Dictionary\EntryForm;
use Arab\Dictionary\EntryLimit;
use Arab\Progress\Answers;
use Arab\Progress\Day;
use Arab\Progress\Score;
use Arab\Progress\Settings;
use Arab\Session;
use Arab\View;
use DomainException;

final class EntryController extends Controller
{
    public function index(): void
    {
        $filter = EntryFilter::fromQuery($_GET);
        $required = Settings::required($this->pdo, $this->userId);
        $result = $this->entries()->search(
            $filter,
            $filter->progress === null ? null : Answers::statusSql($filter->progress, $this->userId, $this->exerciseCatalog(), $required, Config::ttsModel(), $this->studyLang()),
        );
        $categories = $this->categories()->all();

        $activeCategory = null;
        foreach ($categories as $category) {
            if ((int) $category['id'] === $filter->categoryId) {
                $activeCategory = $category;
            }
        }

        $ids = array_map(static fn(array $e): int => (int) $e['id'], $result['items']);
        $texts = [];
        foreach ($result['items'] as $e) {
            $texts[] = [(string) $e['arabic'], null, TtsCache::AR];
            $texts[] = [(string) $e['translation_ru'], null, TtsCache::RU];
        }

        View::page('entries/index', 'Словарь', [
            'filter' => $filter,
            'entries' => $result['items'],
            'recordingIds' => $this->recordings()->firstForEntries($ids),
            'ruRecordingIds' => $this->recordings()->firstForEntries($ids, 'translation'),
            'ttsKeys' => $this->tts()->cached($texts),
            'ttsFailed' => $this->tts()->failedOf($texts),
            'studyLang' => $this->studyLang(),
            'progress' => $this->progressBars($result['items'], $required),
            'required' => $required,
            'total' => $result['total'],
            'categories' => $categories,
            'activeCategory' => $activeCategory,
        ]);
    }

    /**
     * Полоса прогресса смотрящего у каждой записи страницы: отрезки по
     * подходящим упражнениям (Progress\Score). Один запрос word_progress на
     * страницу; звук спрашивается, только если есть упражнение needs_audio.
     *
     * @param list<array<string, mixed>> $items
     * @return array<int, list<array{code: string, name_ru: string, name_ar: string, weight: int, counted: int, share: float}>>
     */
    private function progressBars(array $items, int $required): array
    {
        $ids = array_map(static fn(array $e): int => (int) $e['id'], $items);
        $catalog = $this->exerciseCatalog();
        $counted = $this->answers()->counted($this->userId, $ids);
        $withAudio = in_array(1, array_column($catalog, 'needs_audio'), true) ? $this->withAudio($ids) : [];

        $bars = [];
        foreach ($items as $entry) {
            $id = (int) $entry['id'];
            $applicable = Score::applicable($catalog, (string) $entry['kind'], isset($withAudio[$id]));
            $bars[$id] = Score::segments($applicable, $counted[$id] ?? [], $required);
        }

        return $bars;
    }

    /**
     * @param list<int> $ids
     * @return array<int, true> записи со звуком изучаемого языка
     */
    private function withAudio(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        [$without, $params] = Entries::withoutAudioSql(Config::ttsModel(), $this->studyLang());
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $st = $this->pdo->prepare("SELECT e.id FROM entry e WHERE e.id IN ({$marks}) AND NOT ({$without})");
        $st->execute([...$ids, ...$params]);

        return array_fill_keys(array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN)), true);
    }

    public function new(): void
    {
        if ($this->entriesLeftToday() === 0) {
            $this->flashLimitReached();
            View::redirect('/entries');
        }

        // «Сохранить и добавить ещё» возвращает сюда с категориями прошлого
        // слова: слова обычно вносят пачкой по одной теме.
        $preset = [];
        foreach (explode(',', is_string($_GET['categories'] ?? null) ? $_GET['categories'] : '') as $id) {
            if (ctype_digit($id) && (int) $id > 0) {
                $preset[] = (int) $id;
            }
        }

        $preset = $this->categories()->existingIds($preset);
        $this->renderForm(EntryForm::blank($preset, is_string($_GET['kind'] ?? null) ? $_GET['kind'] : 'word'), null, []);
    }

    public function create(): void
    {
        $form = EntryForm::fromPost($this->post());
        $this->save($form, null);
    }

    public function show(int $id): void
    {
        $entry = $this->entries()->find($id) ?? View::error(404, 'Такого слова нет.');

        $recordings = [];
        foreach ($this->recordings()->forEntry($id) as $recording) {
            $key = $recording['target'] === 'variant' ? 'variant:' . $recording['variant_id'] : $recording['target'];
            $recordings[$key][] = $recording;
        }

        View::page('entries/show', (string) $entry['translation_ru'], [
            'entry' => $entry,
            'dialects' => $this->variants()->dialects(),
            'recordings' => $recordings,
            'sources' => $this->recordings()->sources(),
            'ttsKeys' => $this->tts()->cached($texts = $this->tts()->textsForEntry($id)),
            'ttsFailed' => $this->tts()->failedOf($texts),
            'studyLang' => $this->studyLang(),
        ]);
    }

    public function edit(int $id): void
    {
        $entry = $this->entries()->find($id) ?? View::error(404, 'Такого слова нет.');

        $this->renderForm(EntryForm::fromEntry($entry), $id, []);
    }

    public function update(int $id): void
    {
        $this->entries()->find($id) ?? View::error(404, 'Такого слова нет.');

        $this->save(EntryForm::fromPost($this->post()), $id);
    }

    public function delete(int $id): void
    {
        $entry = $this->entries()->find($id) ?? View::error(404, 'Такого слова нет.');
        $this->entries()->delete($id);

        Session::flash(I18n::t('Удалено: {ar} — {ru}', ['ar' => $entry['arabic'], 'ru' => $entry['translation_ru']]));
        View::redirect('/entries');
    }

    private function save(EntryForm $form, ?int $id): void
    {
        if (!$form->isValid()) {
            $this->renderForm($form, $id, [], 422);

            return;
        }

        if (!$form->confirmDuplicate) {
            $duplicates = $this->entries()->duplicates((string) $form->values['arabic_plain'], (string) $form->values['kind'], $id);

            if ($duplicates !== []) {
                $this->renderForm($form, $id, $duplicates, 409);

                return;
            }
        }

        if ($id === null && $this->entriesLeftToday() === 0) {
            // Форма рисуется заново: введённое не теряется, можно сохранить завтра.
            $this->flashLimitReached();
            $this->renderForm($form, $id, [], 429);

            return;
        }

        try {
            if ($id === null) {
                $id = $this->entries()->create($this->userName, $form, time());
            } else {
                $this->entries()->update($this->userName, $id, $form, time());
            }
        } catch (DomainException $e) {
            $this->renderForm($form->withError('categories', $e->getMessage()), $id, [], 422);

            return;
        }

        $this->addSuggestedVariants($id);
        $this->synthesizeAfterResponse($id);
        $this->translateCategoriesAfterResponse();
        $this->transliterateRussianAfterResponse($id);

        $entry = $this->entries()->find($id);
        Session::flash(I18n::t('Сохранено: {ar} — {ru}', ['ar' => $form->values['arabic'], 'ru' => $form->values['translation_ru']]));

        if ($this->postString('next') === 'new') {
            $ids = array_column($entry['categories'] ?? [], 'id');
            View::redirect(View::url('/entries/new', array_filter([
                'categories' => implode(',', $ids),
                'kind' => $form->values['kind'] === 'phrase' ? 'phrase' : null,
            ])));
        }

        View::redirect('/entries/' . $id);
    }

    /**
     * Варианты диалектов, отмеченные в подсказке автозаполнения. Приходят
     * JSON-строками в suggested_variants[] и проходят ту же проверку, что
     * и введённые руками; негодный вариант пропускается с сообщением.
     */
    private function addSuggestedVariants(int $entryId): void
    {
        foreach ($this->postedSuggestedVariants() as $variant) {
            try {
                $this->variants()->add($entryId, [
                    'dialect_id' => (string) ($variant['dialect_id'] ?? ''),
                    'arabic' => (string) ($variant['arabic'] ?? ''),
                    'transliteration' => is_string($variant['transliteration'] ?? null) ? $variant['transliteration'] : null,
                ], time());
            } catch (DomainException $e) {
                Session::flash(I18n::t('Вариант не добавлен: {reason}', ['reason' => I18n::t($e->getMessage())]), 'error');
            }
        }
    }

    /**
     * Отмеченные варианты из подсказки — чтобы не потерять их, когда форма
     * рисуется заново после ошибки или предупреждения о дубле.
     *
     * @return list<array<string, mixed>>
     */
    private function postedSuggestedVariants(): array
    {
        $raw = $_POST['suggested_variants'] ?? [];
        $variants = [];

        foreach (is_array($raw) ? array_slice($raw, 0, 10) : [] as $json) {
            $variant = is_string($json) ? json_decode($json, true) : null;

            if (is_array($variant) && is_string($variant['arabic'] ?? null)) {
                $variants[] = $variant;
            }
        }

        return $variants;
    }

    /** Сколько новых записей вошедший ещё может завести сегодня; null — без лимита. */
    private function entriesLeftToday(): ?int
    {
        return (new EntryLimit($this->pdo))->left($this->userId, $this->userName, time(), Day::zone());
    }

    private function flashLimitReached(): void
    {
        Session::flash(I18n::t('На сегодня лимит новых слов исчерпан: {limit} в день. Завтра можно снова.', [
            'limit' => (string) (new EntryLimit($this->pdo))->limit($this->userId),
        ]), 'error');
    }

    /** @param list<array<string, mixed>> $duplicates */
    private function renderForm(EntryForm $form, ?int $id, array $duplicates, int $status = 200): void
    {
        http_response_code($status);

        View::page('entries/form', $id === null ? 'Новое слово' : 'Правка', [
            'form' => $form,
            'id' => $id,
            'duplicates' => $duplicates,
            'categories' => $this->categories()->all(),
            'suggestEnabled' => Config::geminiApiKey() !== null,
            'suggestedVariants' => $this->postedSuggestedVariants(),
            'dialects' => $this->variants()->dialects(),
            'entriesLeft' => $id === null ? $this->entriesLeftToday() : null,
        ]);
    }
}
