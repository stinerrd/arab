<?php

declare(strict_types=1);

namespace Arab;

/**
 * Кто зашёл: Authelia ставит заголовок Remote-User, своей формы входа нет.
 */
final class Auth
{
    private static ?string $user = null;
    /** @var list<string> */
    private static array $groups = [];
    private static bool $resolved = false;

    public static function user(): ?string
    {
        self::load();

        return self::$user;
    }

    /**
     * Группы вошедшего из Authelia (users.yml). Доступ к сайту целиком
     * решает Authelia (группы arab и admins); здесь — для функций, открытых
     * только части пользователей.
     *
     * @return list<string>
     */
    public static function groups(): array
    {
        self::load();

        return self::$groups;
    }

    public static function inGroup(string $group): bool
    {
        return in_array($group, self::groups(), true);
    }

    private static function load(): void
    {
        if (self::$resolved) {
            return;
        }

        self::$user = self::resolve($_SERVER, Config::trustedProxies(), Config::devUser());
        self::$groups = self::$user === null ? [] : self::resolveGroups($_SERVER, Config::trustedProxies(), Config::devGroups());
        self::$resolved = true;
    }

    /**
     * Remote-Groups — по тем же правилам, что Remote-User: только от
     * доверенного прокси (Traefik вырезает присланный снаружи заголовок,
     * strip-remote), при входе в обход — из ARAB_DEV_GROUPS.
     *
     * @param array<string, mixed> $server
     * @param list<string> $trustedProxies
     * @param list<string> $devGroups
     * @return list<string>
     */
    public static function resolveGroups(array $server, array $trustedProxies, array $devGroups): array
    {
        if ($trustedProxies === []) {
            return $devGroups;
        }

        if (!in_array(self::proxyAddress($server), $trustedProxies, true)) {
            return [];
        }

        return Config::parseList((string) ($server['HTTP_REMOTE_GROUPS'] ?? ''));
    }

    /** @param array<string, mixed> $server */
    private static function proxyAddress(array $server): string
    {
        $proxy = (string) ($server['ARAB_PROXY_ADDR'] ?? '');

        return $proxy !== '' ? $proxy : (string) ($server['REMOTE_ADDR'] ?? '');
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

        if (!in_array(self::proxyAddress($server), $trustedProxies, true)) {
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
        Session::start();

        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }

        return (string) $_SESSION['csrf'];
    }

    public static function checkCsrf(string $token): bool
    {
        Session::start();

        $expected = (string) ($_SESSION['csrf'] ?? '');

        return $expected !== '' && hash_equals($expected, $token);
    }
}
