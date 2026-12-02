<?php

declare(strict_types=1);

namespace Arab;

/**
 * Шаблоны — чистый PHP из templates/. Страница рисуется в буфер и
 * вставляется в layout.
 */
final class View
{
    /** @param array<string, mixed> $vars */
    public static function page(string $template, string $title, array $vars = []): void
    {
        $content = self::capture($template, $vars);
        echo self::capture('layout', [
            'title' => $title,
            'content' => $content,
            'user' => Auth::user(),
            'flash' => Session::takeFlash(),
        ]);
    }

    /** @param array<string, mixed> $vars */
    public static function capture(string $template, array $vars = []): string
    {
        $file = dirname(__DIR__) . '/templates/' . $template . '.php';

        if (!is_file($file)) {
            throw new \RuntimeException("Шаблона нет: {$template}");
        }

        ob_start();

        try {
            (static function (string $__file, array $__vars): void {
                extract($__vars, EXTR_SKIP);
                require $__file;
            })($file, $vars);
        } catch (\Throwable $e) {
            ob_end_clean();

            throw $e;
        }

        return (string) ob_get_clean();
    }

    /** @param array<string, mixed> $vars */
    public static function partial(string $template, array $vars = []): void
    {
        echo self::capture($template, $vars);
    }

    /** Русское множественное: 1 слово, 2 слова, 5 слов. */
    public static function plural(int $n, string $one, string $few, string $many): string
    {
        $mod10 = $n % 10;
        $mod100 = $n % 100;

        return match (true) {
            $mod10 === 1 && $mod100 !== 11 => $one,
            $mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14) => $few,
            default => $many,
        };
    }

    public static function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Адрес статики с версией по времени изменения: браузер кеширует файл
     * надолго и всё равно получает новый после деплоя.
     */
    public static function asset(string $path): string
    {
        $file = dirname(__DIR__) . '/public/assets/' . ltrim($path, '/');
        $version = is_file($file) ? (string) filemtime($file) : '0';

        return '/assets/' . ltrim($path, '/') . '?v=' . $version;
    }

    /** Скрытое поле с CSRF-токеном — в каждую форму с method="post". */
    public static function csrf(): string
    {
        return '<input type="hidden" name="_csrf" value="' . self::e(Auth::csrfToken()) . '">';
    }

    /** @param array<string, string|int> $params */
    public static function url(string $path, array $params = []): string
    {
        return $params === [] ? $path : $path . '?' . http_build_query($params);
    }

    public static function redirect(string $url): never
    {
        header('Location: ' . $url, true, 303);

        exit;
    }

    public static function error(int $code, string $message): never
    {
        http_response_code($code);
        echo self::capture('layout', [
            'title' => 'Ошибка ' . $code,
            'content' => self::capture('error', ['code' => $code, 'message' => $message]),
            'user' => null,
            'flash' => [],
        ]);

        exit;
    }

    /** @param array<string, mixed> $data */
    public static function json(array $data, int $code = 200): never
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        exit;
    }
}
