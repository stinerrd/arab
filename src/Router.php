<?php

declare(strict_types=1);

namespace Arab;

use Arab\Http\CategoryController;
use Arab\Http\EntryController;
use Arab\Http\HomeController;
use Arab\Http\PlanController;
use Arab\Http\PracticeController;
use Arab\Http\RecordingController;
use Arab\Http\SettingsController;
use Arab\Http\SuggestController;
use Arab\Http\TypingController;
use Arab\Http\VariantController;
use Throwable;

final class Router
{
    /**
     * Метод, шаблон пути, контроллер, действие. Группы шаблона — числовые id,
     * они приходят в действие аргументами.
     *
     * @return list<array{string, string, class-string, string}>
     */
    private static function routes(): array
    {
        return [
            ['GET', '#^/$#', HomeController::class, 'index'],
            ['GET', '#^/entries$#', EntryController::class, 'index'],
            ['GET', '#^/entries/new$#', EntryController::class, 'new'],
            ['POST', '#^/entries$#', EntryController::class, 'create'],
            ['GET', '#^/entries/(\d+)$#', EntryController::class, 'show'],
            ['GET', '#^/entries/(\d+)/edit$#', EntryController::class, 'edit'],
            ['POST', '#^/entries/(\d+)$#', EntryController::class, 'update'],
            ['POST', '#^/entries/(\d+)/delete$#', EntryController::class, 'delete'],

            ['POST', '#^/entries/(\d+)/variants$#', VariantController::class, 'create'],
            ['GET', '#^/variants/(\d+)/edit$#', VariantController::class, 'edit'],
            ['POST', '#^/variants/(\d+)$#', VariantController::class, 'update'],
            ['POST', '#^/variants/(\d+)/delete$#', VariantController::class, 'delete'],

            ['GET', '#^/entries/categories$#', CategoryController::class, 'index'],
            ['POST', '#^/entries/categories$#', CategoryController::class, 'create'],
            ['POST', '#^/entries/categories/translate$#', CategoryController::class, 'translate'],
            ['POST', '#^/entries/categories/(\d+)$#', CategoryController::class, 'update'],
            ['POST', '#^/entries/categories/(\d+)/delete$#', CategoryController::class, 'delete'],
            ['GET', '#^/categories$#', CategoryController::class, 'moved'],

            ['POST', '#^/entries/(\d+)/recordings$#', RecordingController::class, 'create'],
            ['POST', '#^/recordings/(\d+)/delete$#', RecordingController::class, 'delete'],
            ['GET', '#^/audio/recordings/(\d+)$#', RecordingController::class, 'play'],
            ['GET', '#^/audio/tts/([0-9a-f]{64})$#', RecordingController::class, 'playTts'],

            ['GET', '#^/practice$#', PracticeController::class, 'index'],
            ['GET', '#^/practice/choice$#', PracticeController::class, 'choice'],
            ['POST', '#^/practice/choice$#', PracticeController::class, 'answer'],
            ['POST', '#^/practice/choice/hint$#', PracticeController::class, 'hint'],
            ['GET', '#^/practice/typing$#', TypingController::class, 'show'],
            ['POST', '#^/practice/typing$#', TypingController::class, 'check'],
            ['POST', '#^/practice/typing/hint$#', TypingController::class, 'hint'],

            ['POST', '#^/api/suggest$#', SuggestController::class, 'suggest'],

            ['GET', '#^/plan$#', PlanController::class, 'index'],
            ['POST', '#^/plan/done$#', PlanController::class, 'mark'],
            ['POST', '#^/plan/phase$#', PlanController::class, 'phase'],
            ['POST', '#^/plan/tutor$#', PlanController::class, 'tutor'],
            ['GET', '#^/plan/([A-Za-z]+)$#', PlanController::class, 'doc'],

            ['GET', '#^/settings$#', SettingsController::class, 'index'],
            ['POST', '#^/settings$#', SettingsController::class, 'save'],
            ['POST', '#^/settings/language$#', SettingsController::class, 'language'],
            ['POST', '#^/settings/study-language$#', SettingsController::class, 'studyLanguage'],
        ];
    }

    public function dispatch(): void
    {
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $path = is_string($path) ? rawurldecode($path) : '/';
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');

        try {
            $this->route($method === 'HEAD' ? 'GET' : $method, $path);
        } catch (Throwable $e) {
            error_log('arab: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());

            if (str_starts_with($path, '/api/')) {
                View::json(['error' => 'Что-то сломалось. Подробности — в журнале.'], 500);
            }

            View::error(500, 'Что-то сломалось. Подробности — в журнале.');
        }
    }

    private function route(string $method, string $path): void
    {
        // Единственный маршрут мимо входа: healthcheck ходит без cookie.
        // База на хосте, а не файл рядом: без неё сайт не живой, и деплой
        // (Step 9) должен это увидеть.
        if ($path === '/health') {
            try {
                Db::pdo()->query('SELECT 1');
            } catch (\Throwable) {
                View::json(['status' => 'database unavailable'], 503);
            }

            View::json(['status' => 'ok']);
        }

        // Проверка до разбора маршрутов, чтобы её нельзя было забыть в новом.
        $user = Auth::requireUser();

        // Учётка Authelia общая на все сервисы drepp.de: пускаем только тех,
        // кто есть в таблице user. Своего языка у незнакомца нет —
        // страница отказа по-русски.
        $account = (new Users(Db::pdo()))->findByName($user);

        if ($account === null) {
            error_log('arab: вход без учётной записи: ' . $user);
            View::unknownUser($user);
        }

        I18n::load(Db::pdo(), $account['id']);
        StudyLanguage::load(Db::pdo(), $account['id']);

        if ($method === 'POST' && !Auth::checkCsrf((string) ($_POST['_csrf'] ?? ''))) {
            if (str_starts_with($path, '/api/')) {
                View::json(['error' => 'Сессия устарела. Обнови страницу.'], 400);
            }

            View::error(400, 'Форма устарела. Обнови страницу и отправь ещё раз.');
        }

        $pathMatched = false;

        foreach (self::routes() as [$routeMethod, $pattern, $controller, $action]) {
            if (preg_match($pattern, $path, $m) !== 1) {
                continue;
            }

            $pathMatched = true;

            if ($routeMethod !== $method) {
                continue;
            }

            $args = array_map(
                static fn(string $v): int|string => ctype_digit($v) && strlen($v) < 19 ? (int) $v : $v,
                array_slice($m, 1),
            );
            (new $controller($user, Db::pdo(), $account['id']))->$action(...$args);

            return;
        }

        if ($pathMatched) {
            View::error(405, 'Так к этой странице не обращаются.');
        }

        View::error(404, 'Такой страницы нет.');
    }
}
