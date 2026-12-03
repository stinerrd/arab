<?php

declare(strict_types=1);

namespace Arab\Progress;

use Arab\UserSettings;
use DomainException;
use PDO;

/**
 * Настройки прогресса пользователя (user_setting): N — сколько засчитанных
 * дней нужно упражнению, чтобы слово по нему считалось изученным, и сколько
 * новых слов в день подмешивать в упражнения. Нет настройки или она вне
 * пределов — умолчание.
 */
final class Settings
{
    public const REQUIRED = 'progress_required';
    public const REQUIRED_DEFAULT = 5;
    public const REQUIRED_MIN = 1;
    public const REQUIRED_MAX = 20;

    public const NEW_PER_DAY = 'new_per_day';
    public const NEW_PER_DAY_DEFAULT = 10;
    public const NEW_PER_DAY_MIN = 1;
    public const NEW_PER_DAY_MAX = 100;

    public static function required(PDO $pdo, int $userId): int
    {
        return self::read($pdo, $userId, self::REQUIRED, self::REQUIRED_DEFAULT, self::REQUIRED_MIN, self::REQUIRED_MAX);
    }

    public static function newPerDay(PDO $pdo, int $userId): int
    {
        return self::read($pdo, $userId, self::NEW_PER_DAY, self::NEW_PER_DAY_DEFAULT, self::NEW_PER_DAY_MIN, self::NEW_PER_DAY_MAX);
    }

    /** @throws DomainException значение вне пределов — текст для показа */
    public static function save(PDO $pdo, int $userId, int $required, int $newPerDay): void
    {
        if ($required < self::REQUIRED_MIN || $required > self::REQUIRED_MAX) {
            throw new DomainException('Сколько раз засчитать — от 1 до 20.');
        }

        if ($newPerDay < self::NEW_PER_DAY_MIN || $newPerDay > self::NEW_PER_DAY_MAX) {
            throw new DomainException('Новых слов в день — от 1 до 100.');
        }

        $settings = new UserSettings($pdo);
        $settings->set($userId, self::REQUIRED, $required);
        $settings->set($userId, self::NEW_PER_DAY, $newPerDay);
    }

    private static function read(PDO $pdo, int $userId, string $name, int $default, int $min, int $max): int
    {
        $value = (new UserSettings($pdo))->get($userId, $name);

        return is_int($value) && $value >= $min && $value <= $max ? $value : $default;
    }
}
