<?php

declare(strict_types=1);

namespace Arab;

/**
 * Кто зашёл: Authelia ставит заголовок Remote-User, своей формы входа нет.
 */
final class Auth
{
    private static ?string $user = null;
    private static bool $resolved = false;

    public static function user(): ?string
    {
        if (!self::$resolved) {
            self::$user = self::resolve($_SERVER, Config::trustedProxies(), Config::devUser());
            self::$resolved = true;
        }

        return self::$user;
    }

    /**
     * Заголовку верим ТОЛЬКО от известного прокси: до контейнера можно
     * достучаться по сети Docker мимо Traefik, и тогда Remote-User пришлёт
     * кто угодно.
     *
     * ARAB_PROXY_ADDR ставит nginx из $realip_remote_addr: REMOTE_ADDR после
     * real_ip — уже адрес посетителя, а сверять надо адрес прокси (на этом
     * наступили в tandemlp). Откат на REMOTE_ADDR — для локального `php -S`.
     *
     * Обход входа (devUser) работает только при пустом списке прокси: на
     * сервере список заполнен всегда, и забытая переменная ничего не откроет.
     *
     * @param array<string, mixed> $server
     * @param list<string> $trustedProxies
     */
    public static function resolve(array $server, array $trustedProxies, ?string $devUser): ?string
    {
        if ($trustedProxies === []) {
            if ($devUser !== null) {
                error_log('arab: вход в обход единого входа как ' . $devUser . ' (ARAB_DEV_USER)');
            }

            return $devUser;
        }

        $proxy = (string) ($server['ARAB_PROXY_ADDR'] ?? '');

        if ($proxy === '') {
            $proxy = (string) ($server['REMOTE_ADDR'] ?? '');
        }

        if (!in_array($proxy, $trustedProxies, true)) {
            return null;
        }

        $name = trim((string) ($server['HTTP_REMOTE_USER'] ?? ''));

        return $name === '' ? null : $name;
    }

    /**
     * Требует входа. На сервере сюда обычно не доходит — Traefik с forwardAuth
     * уводит на Authelia раньше; это вторая линия.
     */
    public static function requireUser(): string
    {
        $user = self::user();

        if ($user !== null) {
            return $user;
        }

        $login = Config::ssoLoginUrl();

        if ($login !== null) {
            $target = Config::baseUrl() . (string) ($_SERVER['REQUEST_URI'] ?? '/');
            View::redirect($login . (str_contains($login, '?') ? '&' : '?') . 'rd=' . rawurlencode($target));
        }

        View::error(403, 'Нужен вход через login.drepp.de.');
    }

    public static function csrfToken(): string
    {
        self::session();

        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }

        return (string) $_SESSION['csrf'];
    }

    public static function checkCsrf(string $token): bool
    {
        self::session();

        $expected = (string) ($_SESSION['csrf'] ?? '');

        return $expected !== '' && hash_equals($expected, $token);
    }

    private static function session(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        session_name('arab_session');
        session_set_cookie_params([
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => ($_SERVER['HTTPS'] ?? '') !== '' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
        ]);
        session_start();
    }
}
