<?php

declare(strict_types=1);

namespace Arab\Dictionary;

use Arab\Progress\Day;
use Arab\UserSettings;
use DateTimeZone;
use PDO;

/**
 * Сколько новых записей пользователь может завести за берлинские сутки.
 * Лимит — user_setting entry_daily_limit (целое ≥ 0); нет настройки —
 * без лимита. Счёт — по записям в словаре с created_by = автор и
 * created_at с начала дня: удалённая запись место освобождает, правка
 * чужой или старой записи в счёт не идёт.
 */
final class EntryLimit
{
    public const NAME = 'entry_daily_limit';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Лимит в сутки; null — без лимита. */
    public function limit(int $userId): ?int
    {
        $value = (new UserSettings($this->pdo))->get($userId, self::NAME);

        return is_int($value) && $value >= 0 ? $value : null;
    }

    /** Сколько ещё можно завести сегодня; null — без лимита. */
    public function left(int $userId, string $author, int $now, DateTimeZone $zone): ?int
    {
        $limit = $this->limit($userId);

        if ($limit === null) {
            return null;
        }

        $st = $this->pdo->prepare('SELECT COUNT(*) FROM entry WHERE created_by = ? AND created_at >= ?');
        $st->execute([$author, Day::start($now, $zone)]);

        return max(0, $limit - (int) $st->fetchColumn());
    }
}
