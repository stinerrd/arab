<?php

declare(strict_types=1);

namespace Arab\Http;

use Arab\I18n;
use Arab\StudyLanguage;
use Arab\View;

final class SettingsController extends Controller
{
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

    private function back(): never
    {
        // Только свой адрес: «//evil» и «https://…» — открытый редирект.
        $back = (string) $this->postString('back');
        View::redirect(preg_match('#^/(?![/\\\\])#', $back) === 1 ? $back : '/');
    }
}
