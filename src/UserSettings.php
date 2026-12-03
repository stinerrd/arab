<?php

declare(strict_types=1);

namespace Arab;

use PDO;

/**
 * Настройки пользователя: user_setting, (user_id, name) → JSON.
 */
final class UserSettings
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Значение настройки; нет её или JSON битый — null. */
    public function get(int $userId, string $name, bool $forUpdate = false): mixed
    {
        $st = $this->pdo->prepare(
            'SELECT value FROM user_setting WHERE user_id = ? AND name = ?' . ($forUpdate ? ' FOR UPDATE' : '')
        );
        $st->execute([$userId, $name]);
        $value = $st->fetchColumn();

        return $value === false ? null : json_decode((string) $value, true);
    }

    public function set(int $userId, string $name, mixed $value): void
    {
        $this->pdo->prepare(
            'INSERT INTO user_setting (user_id, name, value) VALUES (?, ?, ?) AS new
             ON DUPLICATE KEY UPDATE value = new.value'
        )->execute([$userId, $name, json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
    }
}
