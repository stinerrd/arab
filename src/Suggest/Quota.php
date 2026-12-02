<?php

declare(strict_types=1);

namespace Arab\Suggest;

use PDO;

/**
 * Сколько автозаполнений сделано сегодня. Хранится в setting, чтобы
 * случайный цикл в браузере не сжёг платный лимит.
 */
final class Quota
{
    private const NAME = 'suggest_quota';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Списывает один запрос; false — лимит на сегодня исчерпан. */
    public function take(string $owner, int $limit, string $today): bool
    {
        $this->pdo->beginTransaction();

        try {
            $st = $this->pdo->prepare('SELECT value FROM setting WHERE owner = ? AND name = ?');
            $st->execute([$owner, self::NAME]);
            $stored = json_decode((string) $st->fetchColumn(), true);

            $count = is_array($stored) && ($stored['date'] ?? null) === $today ? (int) ($stored['count'] ?? 0) : 0;

            if ($count >= $limit) {
                $this->pdo->commit();

                return false;
            }

            $this->pdo->prepare(
                'INSERT INTO setting (owner, name, value) VALUES (?, ?, ?)
                 ON CONFLICT (owner, name) DO UPDATE SET value = excluded.value'
            )->execute([$owner, self::NAME, json_encode(['date' => $today, 'count' => $count + 1])]);

            $this->pdo->commit();

            return true;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();

            throw $e;
        }
    }
}
