<?php

declare(strict_types=1);

namespace Arab\Http;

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
        ]);
    }

    public function create(): void
    {
        try {
            $this->categories()->create($this->owner, $this->postString('name_ru'), $this->postString('name_ar'), time());
            Session::flash('Категория добавлена.');
        } catch (DomainException $e) {
            Session::flash($e->getMessage(), 'error');
        }

        View::redirect('/categories');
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

        View::redirect('/categories#category-' . $id);
    }

    public function delete(int $id): void
    {
        $category = $this->categories()->find($this->owner, $id) ?? View::error(404, 'Такой категории нет.');
        $this->categories()->delete($this->owner, $id);

        Session::flash('Категория удалена: ' . Categories::label($category) . '. Слова остались.');
        View::redirect('/categories');
    }
}
