<?php

declare(strict_types=1);

namespace Arab;

use PDO;

/**
 * Пользователи, которых пускает приложение. Имя — логин Authelia
 * (Remote-User), сравнивается побайтно (utf8mb4_bin): «Stiner» и «stiner» —
 * разные люди, как и в Authelia.
 */
final class Users
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{id: int, name: string, role: ?string}|null */
    public function findByName(string $name): ?array
    {
        $st = $this->pdo->prepare('SELECT id, name, role FROM user WHERE name = ?');
        $st->execute([$name]);
        $row = $st->fetch();

        if ($row === false) {
            return null;
        }

        return ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'role' => $row['role']];
    }
}
