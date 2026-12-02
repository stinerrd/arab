<?php

declare(strict_types=1);

namespace Arab\Http;

use Arab\Session;
use Arab\View;
use DomainException;

final class VariantController extends Controller
{
    public function create(int $entryId): void
    {
        try {
            $this->variants()->add($this->owner, $entryId, $this->post(), time());
            $this->synthesizeAfterResponse($entryId);
            Session::flash('Вариант добавлен.');
        } catch (DomainException $e) {
            Session::flash($e->getMessage(), 'error');
        }

        View::redirect('/entries/' . $entryId . '#variants');
    }

    public function edit(int $id): void
    {
        $variant = $this->variants()->find($this->owner, $id) ?? View::error(404, 'Такого варианта нет.');

        View::page('variants/edit', 'Вариант', [
            'variant' => $variant,
            'dialects' => $this->variants()->dialects(),
        ]);
    }

    public function update(int $id): void
    {
        $variant = $this->variants()->find($this->owner, $id) ?? View::error(404, 'Такого варианта нет.');

        try {
            $this->variants()->update($this->owner, $id, $this->post(), time());
            $this->synthesizeAfterResponse((int) $variant['entry_id']);
            Session::flash('Вариант сохранён.');
        } catch (DomainException $e) {
            Session::flash($e->getMessage(), 'error');
            View::redirect('/variants/' . $id . '/edit');
        }

        View::redirect('/entries/' . $variant['entry_id'] . '#variants');
    }

    public function delete(int $id): void
    {
        $entryId = $this->variants()->delete($this->owner, $id) ?? View::error(404, 'Такого варианта нет.');

        Session::flash('Вариант удалён.');
        View::redirect('/entries/' . $entryId . '#variants');
    }
}
