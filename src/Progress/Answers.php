<?php

declare(strict_types=1);

namespace Arab\Progress;

use Arab\Dictionary\Entries;
use DateTimeZone;
use PDO;

/**
 * Журнал ответов (answer) и сводка word_progress. Правила — Tally,
 * формула — Score; здесь только база.
 */
final class Answers
{
    /** Дольше думал — всё равно 10 минут: отошёл от экрана, а не думал. */
    public const MAX_DURATION_MS = 600_000;

    public function __construct(
        private readonly PDO $pdo,
        private readonly DateTimeZone $zone,
    ) {
    }

    /** Взаимоблокировка (1213) или ожидание блокировки (1205): транзакция повторяется. */
    private const RETRY_ERRORS = [1205, 1213];

    /**
     * Один ответ: строка в answer и пересчёт word_progress в одной
     * транзакции. Строка word_progress сначала создаётся пустой
     * (INSERT IGNORE), потом блокируется (FOR UPDATE): SELECT … FOR UPDATE
     * по отсутствующей строке берёт gap-блокировку, и два первых ответа
     * одновременно (два пользователя, два устройства) упирались бы во
     * взаимоблокировку. Если она всё же случится — транзакция повторяется
     * один раз.
     */
    public function record(
        int $userId,
        int $entryId,
        int $exerciseId,
        string $result,
        ?int $chosenEntryId,
        ?int $durationMs,
        int $now,
        int $required,
    ): void {
        if (!in_array($result, Tally::RESULTS, true)) {
            throw new \InvalidArgumentException("Неизвестный результат ответа: {$result}");
        }

        $durationMs = $durationMs === null ? null : max(0, min($durationMs, self::MAX_DURATION_MS));

        for ($attempt = 1; ; $attempt++) {
            try {
                $this->recordOnce($userId, $entryId, $exerciseId, $result, $chosenEntryId, $durationMs, $now, $required);

                return;
            } catch (\PDOException $e) {
                if ($attempt >= 2 || !in_array((int) ($e->errorInfo[1] ?? 0), self::RETRY_ERRORS, true)) {
                    throw $e;
                }
            }
        }
    }

    private function recordOnce(
        int $userId,
        int $entryId,
        int $exerciseId,
        string $result,
        ?int $chosenEntryId,
        ?int $durationMs,
        int $now,
        int $required,
    ): void {
        $this->pdo->beginTransaction();

        try {
            $this->pdo->prepare(
                'INSERT INTO answer (user_id, entry_id, exercise_id, result, chosen_entry_id, duration_ms, answered_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([$userId, $entryId, $exerciseId, $result, $chosenEntryId, $durationMs, $now]);

            // Пустая строка-заготовка: last_answered_at = 0 значит «ответов ещё не было».
            $this->pdo->prepare(
                'INSERT IGNORE INTO word_progress (user_id, entry_id, exercise_id, last_answered_at) VALUES (?, ?, ?, 0)'
            )->execute([$userId, $entryId, $exerciseId]);

            $st = $this->pdo->prepare(
                'SELECT counted, correct, wrong, last_counted_at, last_wrong_at, last_answered_at
                   FROM word_progress WHERE user_id = ? AND entry_id = ? AND exercise_id = ? FOR UPDATE'
            );
            $st->execute([$userId, $entryId, $exerciseId]);

            $state = Tally::apply($st->fetch() ?: null, $result, $now, $required, $this->zone);

            $this->pdo->prepare(
                'UPDATE word_progress SET counted = ?, correct = ?, wrong = ?, last_counted_at = ?, last_wrong_at = ?, last_answered_at = ?
                  WHERE user_id = ? AND entry_id = ? AND exercise_id = ?'
            )->execute([
                $state['counted'], $state['correct'], $state['wrong'],
                $state['last_counted_at'], $state['last_wrong_at'], $state['last_answered_at'],
                $userId, $entryId, $exerciseId,
            ]);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();

            throw $e;
        }
    }

    /**
     * counted по записям страницы — один запрос на страницу.
     *
     * @param list<int> $entryIds
     * @return array<int, array<int, int>> entry_id => exercise_id => counted
     */
    public function counted(int $userId, array $entryIds): array
    {
        if ($entryIds === []) {
            return [];
        }

        $marks = implode(',', array_fill(0, count($entryIds), '?'));
        $st = $this->pdo->prepare(
            "SELECT entry_id, exercise_id, counted FROM word_progress WHERE user_id = ? AND entry_id IN ({$marks})"
        );
        $st->execute([$userId, ...$entryIds]);

        $result = [];
        foreach ($st->fetchAll() as $row) {
            $result[(int) $row['entry_id']][(int) $row['exercise_id']] = (int) $row['counted'];
        }

        return $result;
    }

    /**
     * Сводка упражнения для подбора вопросов.
     *
     * @return array<int, array{counted: int, last_counted_at: ?int, last_wrong_at: ?int}>
     */
    public function forExercise(int $userId, int $exerciseId): array
    {
        $st = $this->pdo->prepare(
            'SELECT entry_id, counted, last_counted_at, last_wrong_at FROM word_progress WHERE user_id = ? AND exercise_id = ?'
        );
        $st->execute([$userId, $exerciseId]);

        $result = [];
        foreach ($st->fetchAll() as $row) {
            $result[(int) $row['entry_id']] = [
                'counted' => (int) $row['counted'],
                'last_counted_at' => $row['last_counted_at'] === null ? null : (int) $row['last_counted_at'],
                'last_wrong_at' => $row['last_wrong_at'] === null ? null : (int) $row['last_wrong_at'],
            ];
        }

        return $result;
    }

    /**
     * Первый ответ пользователя по каждому слову (любое упражнение): у кого
     * его нет — новое; сегодняшние — в дневном лимите новых. Ответы до
     * обнуления прогресса правкой (entry.progress_reset_at) не в счёт:
     * исправленное слово снова новое.
     *
     * @return array<int, int> entry_id => answered_at
     */
    public function firstAnswered(int $userId): array
    {
        $st = $this->pdo->prepare(
            'SELECT a.entry_id, MIN(a.answered_at) FROM answer a JOIN entry e ON e.id = a.entry_id
              WHERE a.user_id = ? AND a.answered_at >= COALESCE(e.progress_reset_at, 0)
              GROUP BY a.entry_id'
        );
        $st->execute([$userId]);

        return array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * Что пользователь выбирал вместо загаданного (только ответы wrong),
     * частое и недавнее первым. Ответы до обнуления прогресса загаданного или
     * выбранного слова не в счёт — они о прежнем слове.
     *
     * @return array<int, list<int>> загаданный entry_id => выбранные entry_id
     */
    public function confusions(int $userId, int $exerciseId): array
    {
        $st = $this->pdo->prepare(
            "SELECT a.entry_id, a.chosen_entry_id FROM answer a
               JOIN entry e ON e.id = a.entry_id
               JOIN entry c ON c.id = a.chosen_entry_id
              WHERE a.user_id = ? AND a.exercise_id = ? AND a.result = 'wrong'
                AND a.answered_at >= COALESCE(e.progress_reset_at, 0)
                AND a.answered_at >= COALESCE(c.progress_reset_at, 0)
              GROUP BY a.entry_id, a.chosen_entry_id
              ORDER BY COUNT(*) DESC, MAX(a.answered_at) DESC"
        );
        $st->execute([$userId, $exerciseId]);

        $result = [];
        foreach ($st->fetchAll() as $row) {
            $result[(int) $row['entry_id']][] = (int) $row['chosen_entry_id'];
        }

        return $result;
    }

    /**
     * Слово исправили по существу: прогресс всех пользователей с нуля,
     * журнал остаётся, но с метки progress_reset_at ответы о прежнем слове
     * не учитываются (firstAnswered, confusions, statusSql).
     */
    public function resetEntry(int $entryId, int $now): void
    {
        $this->pdo->prepare('DELETE FROM word_progress WHERE entry_id = ?')->execute([$entryId]);
        $this->pdo->prepare('UPDATE entry SET progress_reset_at = ? WHERE id = ?')->execute([$now, $entryId]);
    }

    /**
     * Сколько слов словаря изучено, в работе и новых у пользователя — одним
     * запросом, по тому же условию, что фильтр словаря.
     *
     * @param list<array<string, mixed>> $catalog Exercises::catalog
     * @return array{learned: int, learning: int, new: int, total: int}
     */
    public function summary(int $userId, array $catalog, int $required, ?string $ttsModel, string $lang): array
    {
        [$learned, $learnedParams] = self::statusSql(Score::LEARNED, $userId, $catalog, $required, $ttsModel, $lang);
        [$new, $newParams] = self::statusSql(Score::NEW, $userId, $catalog, $required, $ttsModel, $lang);

        $st = $this->pdo->prepare(
            "SELECT COUNT(*) AS total, COALESCE(SUM({$learned}), 0) AS learned, COALESCE(SUM({$new}), 0) AS new FROM entry e"
        );
        $st->execute([...$learnedParams, ...$newParams]);
        $row = $st->fetch();

        $total = (int) $row['total'];
        $learnedCount = (int) $row['learned'];
        $newCount = (int) $row['new'];

        return ['learned' => $learnedCount, 'learning' => $total - $learnedCount - $newCount, 'new' => $newCount, 'total' => $total];
    }

    /**
     * Условие на запись e: изучена / в работе / новая для пользователя —
     * формула Score в SQL. Изучена = есть ответ, есть подходящее упражнение
     * и по каждому подходящему counted ≥ N. Новая = ни одного ответа.
     *
     * @param list<array<string, mixed>> $catalog Exercises::catalog
     * @return array{string, list<mixed>}
     */
    public static function statusSql(string $status, int $userId, array $catalog, int $required, ?string $ttsModel, string $lang): array
    {
        $answered = 'EXISTS (SELECT 1 FROM answer a WHERE a.user_id = ? AND a.entry_id = e.id
            AND a.answered_at >= COALESCE(e.progress_reset_at, 0))';

        if ($status === Score::NEW) {
            return ["NOT {$answered}", [$userId]];
        }

        $any = [];
        $anyParams = [];
        $all = [];
        $allParams = [];

        foreach ($catalog as $x) {
            if ((int) $x['active'] !== 1 || (int) $x['counts_to_progress'] !== 1) {
                continue;
            }

            [$applies, $appliesParams] = self::appliesSql($x, $ttsModel, $lang);
            $any[] = $applies;
            array_push($anyParams, ...$appliesParams);
            $all[] = "(NOT ({$applies}) OR EXISTS (SELECT 1 FROM word_progress wp
                WHERE wp.user_id = ? AND wp.entry_id = e.id AND wp.exercise_id = ? AND wp.counted >= ?))";
            array_push($allParams, ...$appliesParams, ...[$userId, (int) $x['id'], max(1, $required)]);
        }

        $learned = $any === []
            ? ['FALSE', []]
            : ['((' . implode(' OR ', $any) . ') AND ' . implode(' AND ', $all) . ')', [...$anyParams, ...$allParams]];

        if ($status === Score::LEARNED) {
            return ["({$answered} AND {$learned[0]})", [$userId, ...$learned[1]]];
        }

        return ["({$answered} AND NOT {$learned[0]})", [$userId, ...$learned[1]]];
    }

    /** @return array{string, list<mixed>} подходит ли упражнение $x к записи e */
    private static function appliesSql(array $x, ?string $ttsModel, string $lang): array
    {
        $sql = [];
        $params = [];

        if ($x['applies_to'] !== 'any') {
            $sql[] = 'e.kind = ?';
            $params[] = (string) $x['applies_to'];
        }

        if ((int) $x['needs_audio'] === 1) {
            [$without, $withoutParams] = Entries::withoutAudioSql($ttsModel, $lang);
            $sql[] = "NOT ({$without})";
            array_push($params, ...$withoutParams);
        }

        return [$sql === [] ? 'TRUE' : implode(' AND ', $sql), $params];
    }
}
