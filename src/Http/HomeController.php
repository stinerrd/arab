<?php

declare(strict_types=1);

namespace Arab\Http;

use Arab\Config;
use Arab\Dictionary\Stats;
use Arab\Progress\Settings;
use Arab\View;

/** Главная — сводка по словарю. Сам словарь — /entries. */
final class HomeController extends Controller
{
    public function index(): void
    {
        // Старые закладки вида /?q=… вели в словарь, когда он был на главной.
        if (($_SERVER['QUERY_STRING'] ?? '') !== '') {
            View::redirect('/entries?' . $_SERVER['QUERY_STRING']);
        }

        View::page('home', 'Обзор', [
            'stats' => (new Stats($this->pdo, Config::ttsModel(), $this->studyLang()))->summary(time()),
            'progress' => $this->answers()->summary(
                $this->userId,
                $this->exerciseCatalog(),
                Settings::required($this->pdo, $this->userId),
                Config::ttsModel(),
                $this->studyLang(),
            ),
        ]);
    }
}
