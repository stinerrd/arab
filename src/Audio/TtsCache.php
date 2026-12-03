<?php

declare(strict_types=1);

namespace Arab\Audio;

use PDO;

/**
 * Синтезированный звук по тексту. Ключ — sha256(модель, стиль, текст): правка
 * огласовок даёт новый ключ и новый звук, одинаковый текст в двух словах
 * синтезируется один раз.
 *
 * Запись, не прошедшая самопроверку распознаванием, не сохраняется. Модель
 * недетерминирована: тот же текст со второго раза часто читается верно,
 * поэтому за один вызов ensure() — до ATTEMPTS синтезов. Не вышло — текст
 * попадает в tts_failure (attempts = число таких неудачных вызовов), и ночью
 * его пробуют снова, пока неудач меньше MAX_FAILED_ROUNDS. Дальше — только
 * вручную, --retry-failed.
 */
final class TtsCache
{
    /** Синтезов за один вызов ensure(), пока запись не пройдёт самопроверку. */
    public const ATTEMPTS = 3;

    /** Сколько неудачных вызовов ensure() терпеть, прежде чем бросить текст. */
    public const MAX_FAILED_ROUNDS = 4;

    private int $lastAttempts = 0;

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $audioDir,
        private readonly string $model,
        private readonly Ffmpeg $ffmpeg,
        private readonly ?Synthesizer $synthesizer = null,
    ) {
    }

    public static function key(string $model, string $text, ?string $style): string
    {
        return hash('sha256', $model . "\0" . ($style ?? '') . "\0" . $text);
    }

    /**
     * Какие из текстов уже озвучены.
     *
     * @param list<array{0: string, 1: ?string}> $texts [текст, стиль]
     * @return array<string, string> ключ запроса "стиль|текст" => ключ кэша
     */
    public function cached(array $texts): array
    {
        return $this->lookup('tts_cache', $texts);
    }

    /**
     * Какие из текстов не прошли самопроверку и звука не имеют: у них 🔊
     * играет голос браузера, и это стоит показать.
     *
     * @param list<array{0: string, 1: ?string}> $texts [текст, стиль]
     * @return array<string, string> ключ запроса "стиль|текст" => ключ кэша
     */
    public function failedOf(array $texts): array
    {
        return $this->lookup('tts_failure', $texts);
    }

    /** Сколько синтезов сделал последний вызов ensure() — для темпа запросов. */
    public function lastAttempts(): int
    {
        return $this->lastAttempts;
    }

    /** @return array<string, mixed>|null */
    public function find(string $key): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM tts_cache WHERE hash = ?');
        $st->execute([$key]);
        $row = $st->fetch();

        return $row === false ? null : $row;
    }

    public function absolutePath(array $row): string
    {
        return $this->audioDir . '/' . $row['path'];
    }

    public function touch(string $key, int $now): void
    {
        $this->pdo->prepare('UPDATE tts_cache SET last_used_at = ? WHERE hash = ? AND last_used_at < ?')
            ->execute([$now, $key, $now - 86400]);
    }

    /**
     * Озвучить, если ещё не озвучено и не помечено неудачей.
     *
     * @return string статус: cached | created | failed | skipped | error
     */
    public function ensure(string $text, ?string $style, int $now, bool $retryFailed = false): string
    {
        $this->lastAttempts = 0;
        $key = self::key($this->model, $text, $style);

        if ($this->find($key) !== null) {
            return 'cached';
        }

        if (!$retryFailed && $this->failedRounds($key) >= self::MAX_FAILED_ROUNDS) {
            return 'skipped';
        }

        if ($this->synthesizer === null) {
            return 'error';
        }

        $heardAll = [];
        do {
            $this->lastAttempts++;
            try {
                $wav = $this->synthesizer->synthesize($text, $style);
                $heard = $this->synthesizer->transcribe($wav);
            } catch (AudioException $e) {
                error_log('arab: tts «' . $text . '»: ' . $e->getMessage());

                return 'error';
            }
            $ok = SpokenMatch::matches($text, $heard, $style !== null);
            $heardAll[] = $heard;
        } while (!$ok && $this->lastAttempts < self::ATTEMPTS);

        if (!$ok) {
            $this->recordFailure($key, $text, 'услышано: ' . mb_substr(implode(' / ', $heardAll), 0, 300), $now);

            return 'failed';
        }

        $relative = 'tts/' . substr($key, 0, 2) . '/' . $key . '.mp3';
        $absolute = $this->audioDir . '/' . $relative;
        $wavFile = tempnam(sys_get_temp_dir(), 'arab-tts-');

        try {
            if (!is_dir(dirname($absolute))) {
                mkdir(dirname($absolute), 0755, true);
            }
            file_put_contents($wavFile, $wav);
            $duration = $this->ffmpeg->toMp3($wavFile, $absolute);

            $this->pdo->prepare(
                'INSERT INTO tts_cache (hash, text, style, model, path, bytes, duration_ms, transcript, created_at, last_used_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE hash = hash'
            )->execute([$key, $text, $style, $this->model, $relative, (int) filesize($absolute), $duration, mb_substr($heard, 0, 500), $now, $now]);
            $this->pdo->prepare('DELETE FROM tts_failure WHERE hash = ?')->execute([$key]);
        } catch (AudioException $e) {
            error_log('arab: tts «' . $text . '»: ' . $e->getMessage());

            return 'error';
        } finally {
            @unlink($wavFile);
        }

        return 'created';
    }

    /**
     * Что озвучивать у слова: само слово, мн. число, варианты диалектов.
     *
     * @return list<array{0: string, 1: ?string}>
     */
    public function textsForEntry(string $owner, int $entryId): array
    {
        $st = $this->pdo->prepare(
            'SELECT arabic AS text, NULL AS style, 0 AS part, 0 AS n FROM entry WHERE owner = ? AND id = ?
             UNION ALL SELECT plural, NULL, 1, 0 FROM entry WHERE owner = ? AND id = ? AND plural IS NOT NULL
             UNION ALL SELECT v.arabic, d.code, 2, v.id FROM entry_variant v JOIN entry e ON e.id = v.entry_id
                        JOIN dialect d ON d.id = v.dialect_id WHERE e.owner = ? AND e.id = ?
             ORDER BY part, n'
        );
        $st->execute([$owner, $entryId, $owner, $entryId, $owner, $entryId]);

        return array_map(static fn(array $r): array => [(string) $r['text'], $r['style']], $st->fetchAll());
    }

    /**
     * Все тексты словаря без звука — для ночной досинтезации.
     *
     * @return list<array{0: string, 1: ?string}>
     */
    public function pending(int $limit, bool $retryFailed): array
    {
        $rows = $this->pdo->query(
            "SELECT arabic AS text, NULL AS style FROM entry
             UNION SELECT plural, NULL FROM entry WHERE plural IS NOT NULL
             UNION SELECT v.arabic, d.code FROM entry_variant v JOIN dialect d ON d.id = v.dialect_id"
        )->fetchAll();

        $failed = [];
        if (!$retryFailed) {
            $st = $this->pdo->prepare('SELECT hash FROM tts_failure WHERE attempts >= ?');
            $st->execute([self::MAX_FAILED_ROUNDS]);
            $failed = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
        }
        $cached = array_flip($this->pdo->query('SELECT hash FROM tts_cache')->fetchAll(PDO::FETCH_COLUMN));
        $result = [];

        foreach ($rows as $row) {
            $key = self::key($this->model, (string) $row['text'], $row['style']);
            if (!isset($cached[$key]) && !isset($failed[$key])) {
                $result[] = [(string) $row['text'], $row['style']];
                if (count($result) >= $limit) {
                    break;
                }
            }
        }

        return $result;
    }

    /**
     * Звук текстов, которых в словаре больше нет и которые месяц не
     * проигрывались, плюс файлы без строк.
     *
     * @return int сколько файлов удалено
     */
    public function collectGarbage(int $now, bool $dryRun = false): int
    {
        $removed = 0;
        $st = $this->pdo->query('SELECT hash, text, style, model, path, last_used_at FROM tts_cache');

        foreach ($st->fetchAll() as $row) {
            $inDictionary = $this->stillUsed((string) $row['text'], $row['style']);
            if ($inDictionary || (int) $row['last_used_at'] > $now - 30 * 86400) {
                continue;
            }
            if (!$dryRun) {
                $this->pdo->prepare('DELETE FROM tts_cache WHERE hash = ?')->execute([$row['hash']]);
                @unlink($this->audioDir . '/' . $row['path']);
            }
            $removed++;
        }

        $known = array_flip($this->pdo->query('SELECT path FROM tts_cache')->fetchAll(PDO::FETCH_COLUMN));
        foreach (glob($this->audioDir . '/tts/*/*.mp3') ?: [] as $file) {
            $relative = substr($file, strlen($this->audioDir) + 1);
            if (!isset($known[$relative]) && filemtime($file) < $now - 3600) {
                if (!$dryRun) {
                    unlink($file);
                }
                $removed++;
            }
        }

        return $removed;
    }

    private function stillUsed(string $text, ?string $style): bool
    {
        if ($style === null) {
            $st = $this->pdo->prepare('SELECT 1 FROM entry WHERE arabic = ? OR plural = ? LIMIT 1');
            $st->execute([$text, $text]);
        } else {
            $st = $this->pdo->prepare(
                'SELECT 1 FROM entry_variant v JOIN dialect d ON d.id = v.dialect_id WHERE v.arabic = ? AND d.code = ? LIMIT 1'
            );
            $st->execute([$text, $style]);
        }

        return $st->fetchColumn() !== false;
    }

    private function failedRounds(string $key): int
    {
        $st = $this->pdo->prepare('SELECT attempts FROM tts_failure WHERE hash = ?');
        $st->execute([$key]);

        return (int) $st->fetchColumn();
    }

    /**
     * @param 'tts_cache'|'tts_failure' $table
     * @param list<array{0: string, 1: ?string}> $texts
     * @return array<string, string>
     */
    private function lookup(string $table, array $texts): array
    {
        $byKey = [];
        foreach ($texts as [$text, $style]) {
            $byKey[self::key($this->model, $text, $style)] = ($style ?? '') . '|' . $text;
        }

        if ($byKey === []) {
            return [];
        }

        $marks = implode(',', array_fill(0, count($byKey), '?'));
        $st = $this->pdo->prepare("SELECT hash FROM {$table} WHERE hash IN ({$marks})");
        $st->execute(array_keys($byKey));

        $result = [];
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $key) {
            $result[$byKey[$key]] = $key;
        }

        return $result;
    }

    private function recordFailure(string $key, string $text, string $reason, int $now): void
    {
        $this->pdo->prepare(
            'INSERT INTO tts_failure (hash, text, reason, attempts, failed_at) VALUES (?, ?, ?, 1, ?) AS new
             ON DUPLICATE KEY UPDATE reason = new.reason, attempts = tts_failure.attempts + 1, failed_at = new.failed_at'
        )->execute([$key, $text, $reason, $now]);
    }
}
