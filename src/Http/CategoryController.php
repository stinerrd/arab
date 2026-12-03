<?php

declare(strict_types=1);

namespace Arab\Http;

use Arab\I18n;
use Arab\Config;
use Arab\Dictionary\Categories;
use Arab\Session;
use Arab\View;
use DomainException;

final class CategoryController extends Controller
{
    public function index(): void
    {
        View::page('categories/index', 'Категории', [
            'categories' => $this->categories()->all($this->owner),
            'missingArabic' => Config::geminiApiKey() === null ? 0 : count($this->categories()->missingArabic($this->owner)),
        ]);
    }

    public function create(): void
    {
        try {
            $id = $this->categories()->create($this->owner, $this->postString('name_ru'), $this->postString('name_ar'), time());
            $translated = $this->translateCategories([$id]) > 0;
            $category = $this->categories()->find($this->owner, $id);
            $name = ['name' => Categories::label($category)];
            Session::flash($translated ? I18n::t('Категория добавлена: {name}. Арабское имя — от модели, можно поправить.', $name) : I18n::t('Категория добавлена: {name}.', $name));
        } catch (DomainException $e) {
            Session::flash($e->getMessage(), 'error');
        }

        View::redirect('/entries/categories');
    }

    public function update(int $id): void
    {
        $this->categories()->find($this->owner, $id) ?? View::error(404, 'Такой категории нет.');

        try {
            $this->categories()->update($this->owner, $id, $this->postString('name_ru'), $this->postString('name_ar'));
            Session::flash('Категория сохранена.');
        } catch (DomainException $e) {
            Session::flash($e->getMessage(), 'error');
        }

        View::redirect('/entries/categories#category-' . $id);
    }

    /** Перевести на арабский все категории, у которых есть только русское имя. */
    public function translate(): void
    {
        $missing = count($this->categories()->missingArabic($this->owner));
        $done = $this->translateCategories();

        Session::flash(
            $done > 0 ? I18n::t('Переведено на арабский: {done} из {total}. Проверь и поправь, если надо.', ['done' => $done, 'total' => $missing]) : I18n::t('Перевести не получилось — модель недоступна или лимит на сегодня исчерпан.'),
            $done > 0 ? 'ok' : 'error',
        );
        View::redirect('/entries/categories');
    }

    /** Старый адрес /categories — закладки. */
    public function moved(): void
    {
        header('Location: /entries/categories', true, 301);
        exit;
    }

    public function delete(int $id): void
    {
        $category = $this->categories()->find($this->owner, $id) ?? View::error(404, 'Такой категории нет.');
        $this->categories()->delete($this->owner, $id);

        Session::flash(I18n::t('Категория удалена: {name}. Слова остались.', ['name' => Categories::label($category)]));
        View::redirect('/entries/categories');
    }
}
