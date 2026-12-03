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

    /** Слово при числе на языке интерфейса (I18n::plural), экранировано. */
    public static function plural(int $n, string $one, string $few, string $many): string
    {
        return self::e(I18n::plural($n, $one, $few, $many));
    }

    /**
     * Строка интерфейса на текущем языке, экранированная для HTML. Значения
     * подстановок — тоже: в них бывает ввод пользователя.
     *
     * @param array<string, string|int> $params
     */
    public static function t(string $ru, array $params = []): string
    {
        return self::e(I18n::t($ru, $params));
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
            'title' => I18n::t('Ошибка {code}', ['code' => $code]),
            'content' => self::capture('error', ['code' => $code, 'message' => I18n::t($message)]),
            'user' => null,
            'flash' => [],
        ]);

        exit;
    }

    /**
     * Вошёл через Authelia, но в arab не зарегистрирован. Ссылка «на главную»
     * вела бы сюда же — вместо неё выход, чтобы войти под другим именем.
     */
    public static function unknownUser(string $name): never
    {
        http_response_code(403);
        echo self::capture('layout', [
            'title' => I18n::t('Нет доступа'),
            'content' => self::capture('unknown-user', ['name' => $name]),
            'user' => null,
            'flash' => [],
        ]);

        exit;
    }

    /** @param array<string, mixed> $data */
    public static function json(array $data, int $code = 200): never
    {
        // Сообщение об ошибке — на языке интерфейса, как и flash.
        if (is_string($data['error'] ?? null)) {
            $data['error'] = I18n::t($data['error']);
        }
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        exit;
    }
}
