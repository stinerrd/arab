<?php

declare(strict_types=1);

namespace Arab\Http;

use Arab\I18n;
use Arab\Progress\Settings;
use Arab\Session;
use Arab\StudyLanguage;
use Arab\View;
use DomainException;

final class SettingsController extends Controller
{
    /** Страница настроек: N и лимит новых слов в день. */
    public function index(): void
    {
        View::page('settings', 'Настройки', [
            'required' => Settings::required($this->pdo, $this->userId),
            'newPerDay' => Settings::newPerDay($this->pdo, $this->userId),
        ]);
    }

    public function save(): void
    {
        $required = $this->postInt('progress_required');
        $newPerDay = $this->postInt('new_per_day');

        try {
            if ($required === null || $newPerDay === null) {
                throw new DomainException('Нужны целые числа.');
            }

            Settings::save($this->pdo, $this->userId, $required, $newPerDay);
            Session::flash('Настройки сохранены.');
        } catch (DomainException $e) {
            Session::flash($e->getMessage(), 'error');
        }

        View::redirect('/settings');
    }

    /** Язык интерфейса — и назад, на ту же страницу. */
    public function language(): void
    {
        I18n::save($this->pdo, $this->userId, (string) $this->postString('lang'));

        $this->back();
    }

    /** Какой язык учу — и назад. Упражнения сразу строятся в другую сторону. */
    public function studyLanguage(): void
    {
        StudyLanguage::save($this->pdo, $this->userId, (string) $this->postString('lang'));
        $this->back();
    }

    private function postInt(string $name): ?int
    {
        $value = trim((string) $this->postString($name));

        return preg_match('/^\d{1,4}$/', $value) === 1 ? (int) $value : null;
    }

    private function back(): never
    {
        // Только свой адрес: «//evil» и «https://…» — открытый редирект.
        $back = (string) $this->postString('back');
        View::redirect(preg_match('#^/(?![/\\\\])#', $back) === 1 ? $back : '/');
    }
}
