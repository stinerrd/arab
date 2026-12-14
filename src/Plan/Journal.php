<?php

declare(strict_types=1);

namespace Arab\Plan;

use Arab\UserSettings;
use PDO;

/**
 * Отметки задания дня (plan_done) и состояние плана пользователя в
 * user_setting: plan_phase (0–4), plan_phase_since (берлинская дата
 * перехода в фазу), plan_tutor (есть ли репетитор). Дни — строки Y-m-d
 * берлинского календаря, считает их контроллер.
 */
final class Journal
{
    private readonly UserSettings $settings;

    public function __construct(private readonly PDO $pdo)
    {
        $this->settings = new UserSettings($pdo);
    }

    /** @return list<string> коды пунктов, отмеченных в этот день */
    public function done(int $userId, string $day): array
    {
        $st = $this->pdo->prepare('SELECT code FROM plan_done WHERE user_id = ? AND day = ? ORDER BY code');
        $st->execute([$userId, $day]);

        return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    public function mark(int $userId, string $day, string $code, bool $done, int $now): void
    {
        if ($done) {
            $this->pdo->prepare('INSERT IGNORE INTO plan_done (user_id, day, code, done_at) VALUES (?, ?, ?, ?)')
                ->execute([$userId, $day, $code, $now]);

            return;
        }

        $this->pdo->prepare('DELETE FROM plan_done WHERE user_id = ? AND day = ? AND code = ?')
            ->execute([$userId, $day, $code]);
    }

    /**
     * Номер учебного дня фазы: 1 + дни с отметками начиная с $since и до
     * $today (сегодня не в счёт — номер не меняется посреди дня).
     */
    public function studyDay(int $userId, ?string $since, string $today): int
    {
        $st = $this->pdo->prepare('SELECT COUNT(DISTINCT day) FROM plan_done WHERE user_id = ? AND day >= ? AND day < ?');
        $st->execute([$userId, $since ?? '1970-01-01', $today]);

        return 1 + (int) $st->fetchColumn();
    }

    /** Дни с отметками в [$from, $to). */
    public function activeDays(int $userId, string $from, string $to): int
    {
        $st = $this->pdo->prepare('SELECT COUNT(DISTINCT day) FROM plan_done WHERE user_id = ? AND day >= ? AND day < ?');
        $st->execute([$userId, $from, $to]);

        return (int) $st->fetchColumn();
    }

    /** Минуты упражнений (answer.duration_ms) за [$from, $to), unix-время. */
    public function practiceMinutes(int $userId, int $from, int $to): int
    {
        $st = $this->pdo->prepare(
            'SELECT COALESCE(SUM(duration_ms), 0) FROM answer WHERE user_id = ? AND answered_at >= ? AND answered_at < ?'
        );
        $st->execute([$userId, $from, $to]);

        return intdiv((int) $st->fetchColumn(), 60000);
    }

    /** @return array{phase: int, since: ?string, tutor: bool} */
    public function state(int $userId): array
    {
        $phase = $this->settings->get($userId, 'plan_phase');
        $since = $this->settings->get($userId, 'plan_phase_since');

        return [
            'phase' => is_int($phase) ? max(0, min(4, $phase)) : 0,
            'since' => is_string($since) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $since) === 1 ? $since : null,
            'tutor' => $this->settings->get($userId, 'plan_tutor') === true,
        ];
    }

    /** Новая фаза начинается с учебного дня 1 — с сегодняшнего дня. */
    public function setPhase(int $userId, int $phase, string $today): void
    {
        $this->settings->set($userId, 'plan_phase', max(0, min(4, $phase)));
        $this->settings->set($userId, 'plan_phase_since', $today);
    }

    public function setTutor(int $userId, bool $tutor): void
    {
        $this->settings->set($userId, 'plan_tutor', $tutor);
    }
}
