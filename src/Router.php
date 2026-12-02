<?php

declare(strict_types=1);

namespace Arab;

use Throwable;

final class Router
{
    public function dispatch(): void
    {
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $path = is_string($path) ? rawurldecode($path) : '/';
        $segments = array_values(array_filter(explode('/', trim($path, '/')), static fn(string $s): bool => $s !== ''));
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');

        try {
            $this->route($method, $segments);
        } catch (Throwable $e) {
            error_log('arab: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());

            if (($segments[0] ?? '') === 'api') {
                View::json(['error' => 'internal error'], 500);
            }

            View::error(500, 'Что-то сломалось. Подробности — в журнале.');
        }
    }

    /** @param list<string> $segments */
    private function route(string $method, array $segments): void
    {
        $head = $segments[0] ?? '';

        // Единственный маршрут мимо входа: healthcheck ходит без cookie.
        if ($head === 'health') {
            View::json(['status' => 'ok']);
        }

        // Проверка до разбора маршрутов, чтобы её нельзя было забыть в новом.
        $user = Auth::requireUser();

        if ($method === 'POST' && !Auth::checkCsrf((string) ($_POST['_csrf'] ?? ''))) {
            View::error(400, 'Форма устарела. Обнови страницу и отправь ещё раз.');
        }

        match (true) {
            $head === '' && $method === 'GET' => $this->home($user),
            default => View::error(404, 'Такой страницы нет.'),
        };
    }

    private function home(string $user): void
    {
        View::page('home', 'Арабский', ['user' => $user]);
    }
}
