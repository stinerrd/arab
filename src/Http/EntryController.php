<?php

declare(strict_types=1);

namespace Arab\Http;

use Arab\I18n;
use Arab\Config;
use Arab\Dictionary\EntryFilter;
use Arab\Dictionary\EntryForm;
use Arab\Session;
use Arab\View;
use DomainException;

final class EntryController extends Controller
{
    public function index(): void
    {
        $filter = EntryFilter::fromQuery($_GET);
        $result = $this->entries()->search($this->owner, $filter);
        $categories = $this->categories()->all($this->owner);

        $activeCategory = null;
        foreach ($categories as $category) {
            if ((int) $category['id'] === $filter->categoryId) {
                $activeCategory = $category;
            }
        }

        View::page('entries/index', 'Словарь', [
            'filter' => $filter,
            'entries' => $result['items'],
            'recordingIds' => $this->recordings()->firstForEntries(array_map(static fn(array $e): int => (int) $e['id'], $result['items'])),
            'ttsKeys' => $this->tts()->cached($texts = array_map(static fn(array $e): array => [(string) $e['arabic'], null], $result['items'])),
            'ttsFailed' => $this->tts()->failedOf($texts),
            'total' => $result['total'],
            'categories' => $categories,
            'activeCategory' => $activeCategory,
        ]);
    }

    public function new(): void
    {
        // «Сохранить и добавить ещё» возвращает сюда с категориями прошлого
        // слова: слова обычно вносят пачкой по одной теме.
        $preset = [];
        foreach (explode(',', is_string($_GET['categories'] ?? null) ? $_GET['categories'] : '') as $id) {
            if (ctype_digit($id) && (int) $id > 0) {
                $preset[] = (int) $id;
            }
        }

        $preset = $this->categories()->ownedIds($this->owner, $preset);
        $this->renderForm(EntryForm::blank($preset, is_string($_GET['kind'] ?? null) ? $_GET['kind'] : 'word'), null, []);
    }

    public function create(): void
    {
        $form = EntryForm::fromPost($this->post());
        $this->save($form, null);
    }

    public function show(int $id): void
    {
        $entry = $this->entries()->find($this->owner, $id) ?? View::error(404, 'Такого слова нет.');

        $recordings = [];
        foreach ($this->recordings()->forEntry($this->owner, $id) as $recording) {
            $key = $recording['target'] === 'variant' ? 'variant:' . $recording['variant_id'] : $recording['target'];
            $recordings[$key][] = $recording;
        }

        View::page('entries/show', (string) $entry['translation_ru'], [
            'entry' => $entry,
            'dialects' => $this->variants()->dialects(),
            'recordings' => $recordings,
            'sources' => $this->recordings()->sources($this->owner),
            'ttsKeys' => $this->tts()->cached($texts = $this->tts()->textsForEntry($this->owner, $id)),
            'ttsFailed' => $this->tts()->failedOf($texts),
        ]);
    }

    public function edit(int $id): void
    {
        $entry = $this->entries()->find($this->owner, $id) ?? View::error(404, 'Такого слова нет.');

        $this->renderForm(EntryForm::fromEntry($entry), $id, []);
    }

    public function update(int $id): void
    {
        $this->entries()->find($this->owner, $id) ?? View::error(404, 'Такого слова нет.');

        $this->save(EntryForm::fromPost($this->post()), $id);
    }

    public function delete(int $id): void
    {
        $entry = $this->entries()->find($this->owner, $id) ?? View::error(404, 'Такого слова нет.');
        $this->entries()->delete($this->owner, $id);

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
            $duplicates = $this->entries()->duplicates($this->owner, (string) $form->values['arabic_plain'], (string) $form->values['kind'], $id);

            if ($duplicates !== []) {
                $this->renderForm($form, $id, $duplicates, 409);

                return;
            }
        }

        try {
            if ($id === null) {
                $id = $this->entries()->create($this->owner, $form, time());
            } else {
                $this->entries()->update($this->owner, $id, $form, time());
            }
        } catch (DomainException $e) {
            $this->renderForm($form->withError('categories', $e->getMessage()), $id, [], 422);

            return;
        }

        $this->addSuggestedVariants($id);
        $this->synthesizeAfterResponse($id);
        $this->translateCategoriesAfterResponse();

        $entry = $this->entries()->find($this->owner, $id);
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
                $this->variants()->add($this->owner, $entryId, [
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

    /** @param list<array<string, mixed>> $duplicates */
    private function renderForm(EntryForm $form, ?int $id, array $duplicates, int $status = 200): void
    {
        http_response_code($status);

        View::page('entries/form', $id === null ? 'Новое слово' : 'Правка', [
            'form' => $form,
            'id' => $id,
            'duplicates' => $duplicates,
            'categories' => $this->categories()->all($this->owner),
            'suggestEnabled' => Config::geminiApiKey() !== null,
            'suggestedVariants' => $this->postedSuggestedVariants(),
            'dialects' => $this->variants()->dialects(),
        ]);
    }
}
