<?php

declare(strict_types=1);

namespace Arab;

use RuntimeException;

/**
 * Настройки из окружения: то, что различается между машиной разработчика и
 * сервером.
 */
final class Config
{
    /**
     * Подключение к MySQL. Умолчаний нет намеренно: иначе локальный прогон
     * однажды запишет в боевую базу.
     *
     * @return array{dsn: string, user: string, password: string}
     */
    public static function database(): array
    {
        return [
            'dsn' => self::require('ARAB_DB_DSN'),
            'user' => self::require('ARAB_DB_USER'),
            'password' => self::require('ARAB_DB_PASSWORD'),
        ];
    }

    /**
     * Каталог данных вне рабочей копии: backup/ — копии базы перед
     * миграциями. audio/ — звук до миграции 006 (теперь он в базе), его
     * читает только bin/audio-to-db.php.
     */
    public static function dataDir(): string
    {
        return rtrim(self::require('ARAB_DATA_DIR'), '/');
    }

    public static function audioDir(): string
    {
        return self::dataDir() . '/audio';
    }

    public static function baseUrl(): string
    {
        return rtrim(self::env('ARAB_BASE_URL', 'https://arab.drepp.de'), '/');
    }

    /**
     * Адреса прокси, от которых принимается заголовок Remote-User.
     * Пусто — вход по заголовку выключен целиком.
     *
     * @return list<string>
     */
    public static function trustedProxies(): array
    {
        return self::parseList(self::env('ARAB_TRUSTED_PROXIES', ''));
    }

    /**
     * Имя, под которым приложение открывается без единого входа. Только для
     * машины разработчика; игнорируется, если задан список прокси (см. Auth).
     */
    public static function devUser(): ?string
    {
        $name = self::env('ARAB_DEV_USER', '');

        return $name === '' ? null : $name;
    }

    /**
     * Группы для входа в обход единого входа (ARAB_DEV_USER) — проверить
     * функции, закрытые группой, без Authelia.
     *
     * @return list<string>
     */
    public static function devGroups(): array
    {
        return self::parseList(self::env('ARAB_DEV_GROUPS', ''));
    }

    /** Куда уводить не вошедшего. Пусто — отдаём 403 (локально Authelia нет). */
    public static function ssoLoginUrl(): ?string
    {
        $url = self::env('ARAB_SSO_LOGIN_URL', '');

        return $url === '' ? null : $url;
    }

    /** Ключ Gemini API. Нет ключа — кнопки «Заполнить» нет. */
    public static function geminiApiKey(): ?string
    {
        $key = self::env('ARAB_GEMINI_API_KEY', '');

        return $key === '' ? null : $key;
    }

    /**
     * Модели по порядку предпочтения: при перегрузке (503) пробуется
     * следующая.
     *
     * @return list<string>
     */
    public static function geminiModels(): array
    {
        $models = self::parseList(self::env('ARAB_GEMINI_MODELS', ''));

        return $models !== [] ? $models : ['gemini-3.5-flash', 'gemini-3.5-flash-lite'];
    }

    /** Модель синтеза речи (проба 2026-12-02: lite читает по огласовкам точнее). */
    public static function ttsModel(): string
    {
        return self::env('ARAB_TTS_MODEL', 'gemini-3.8-flash-lite-tts');
    }

    /** Модель для самопроверки синтеза распознаванием — первая из текстовых. */
    public static function sttModel(): string
    {
        return self::geminiModels()[0];
    }

    public static function suggestDailyLimit(): int
    {
        return max(1, (int) self::env('ARAB_SUGGEST_DAILY_LIMIT', '200'));
    }

    /** @return list<string> */
    public static function parseList(string $raw): array
    {
        return array_values(array_filter(
            array_map('trim', explode(',', $raw)),
            static fn(string $item): bool => $item !== '',
        ));
    }

    private static function env(string $name, string $default): string
    {
        $value = getenv($name);

        return $value === false || $value === '' ? $default : $value;
    }

    private static function require(string $name): string
    {
        $value = getenv($name);

        if ($value === false || $value === '') {
            throw new RuntimeException("Не задана переменная окружения {$name}");
        }

        return $value;
    }
}
