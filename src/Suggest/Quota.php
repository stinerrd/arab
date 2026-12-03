<?php

declare(strict_types=1);

namespace Arab\Suggest;

use Arab\UserSettings;
use PDO;

/**
 * Сколько автозаполнений сделано сегодня. Хранится в user_setting, чтобы
 * случайный цикл в браузере не сжёг платный лимит.
 */
final class Quota
{
    private const NAME = 'suggest_quota';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Списывает один запрос; false — лимит на сегодня исчерпан. */
    public function take(int $userId, int $limit, string $today): bool
    {
        $settings = new UserSettings($this->pdo);
        $this->pdo->beginTransaction();

        try {
            // FOR UPDATE: два одновременных запроса иначе прочли бы один и
            // тот же счётчик и оба прошли бы последним разрешённым.
            $stored = $settings->get($userId, self::NAME, forUpdate: true);
            $count = is_array($stored) && ($stored['date'] ?? null) === $today ? (int) ($stored['count'] ?? 0) : 0;

            if ($count >= $limit) {
                $this->pdo->commit();

                return false;
            }

            $settings->set($userId, self::NAME, ['date' => $today, 'count' => $count + 1]);
            $this->pdo->commit();

            return true;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();

            throw $e;
        }
    }
}
