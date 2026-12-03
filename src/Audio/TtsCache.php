<?php

declare(strict_types=1);

namespace Arab\Audio;

use PDO;

/**
 * Синтезированный звук по тексту, mp3 в tts_cache.audio. Ключ —
 * sha256(модель, стиль, текст[, язык]): правка огласовок даёт новый ключ и
 * новый звук, одинаковый текст в двух словах синтезируется один раз.
 *
 * Язык (lang): ar — арабский (слово, мн. число, варианты диалектов, стиль —
 * код диалекта), ru — русский перевод translation_ru (стиля нет). Текст
 * везде — тройка [текст, стиль, язык]; язык можно опустить, тогда ar.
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

    public const AR = 'ar';
    public const RU = 'ru';

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $model,
        private readonly Ffmpeg $ffmpeg,
        private readonly ?Synthesizer $synthesizer = null,
    ) {
    }

    /**
     * Язык входит в ключ только у русского: ключи арабского остались такими
     * же, как до появления русского, и пересчитывать кэш не пришлось.
     */
    public static function key(string $model, string $text, ?string $style, string $lang = self::AR): string
    {
        return hash('sha256', $model . "\0" . ($style ?? '') . "\0" . $text . ($lang === self::AR ? '' : "\0" . $lang));
    }

    /**
     * Можно ли проверить синтез распознаванием. Русский с латиницей или
     * цифрами (или без кириллицы вовсе) самопроверку не пройдёт никогда:
     * латиница в услышанном — провал, цифры распознавание пишет словами.
     * Такой текст не синтезируется — не тратить на него попытки и лимит.
     */
    public static function speakable(string $text, string $lang): bool
    {
        if ($lang !== self::RU) {
            return true;
        }

        return preg_match('/[A-Za-z0-9]/', $text) !== 1 && SpokenMatch::russian($text) !== '';
    }

    /**
     * Ключ текста в ответах cached() / failedOf(): "стиль|текст" для
     * арабского, "ru|стиль|текст" для русского.
     */
    public static function ref(string $text, ?string $style = null, string $lang = self::AR): string
    {
        return ($lang === self::AR ? '' : $lang . '|') . ($style ?? '') . '|' . $text;
    }

    /**
     * Какие из текстов уже озвучены.
     *
     * @param list<array{0: string, 1: ?string, 2?: string}> $texts [текст, стиль, язык]
     * @return array<string, string> ref() => ключ кэша
     */
    public function cached(array $texts): array
    {
        return $this->lookup('tts_cache', $texts);
    }

    /**
     * Какие из текстов не прошли самопроверку и звука не имеют: у них 🔊
     * играет голос браузера, и это стоит показать.
     *
     * @param list<array{0: string, 1: ?string, 2?: string}> $texts [текст, стиль, язык]
     * @return array<string, string> ref() => ключ кэша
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

    /** @return array<string, mixed>|null строка без самого звука */
    public function find(string $key): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT hash, text, style, lang, model, bytes, duration_ms, transcript, created_at, last_used_at
               FROM tts_cache WHERE hash = ?'
        );
        $st->execute([$key]);
        $row = $st->fetch();

        return $row === false ? null : $row;
    }

    /** Звук (mp3) или null — нет в кэше или старый файл ещё не перенесён в базу. */
    public function audio(string $key): ?string
    {
        $st = $this->pdo->prepare('SELECT audio FROM tts_cache WHERE hash = ? AND audio IS NOT NULL');
        $st->execute([$key]);
        $audio = $st->fetchColumn();

        return is_string($audio) ? $audio : null;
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
    public function ensure(string $text, ?string $style, int $now, bool $retryFailed = false, string $lang = self::AR): string
    {
        $this->lastAttempts = 0;
        $style = $lang === self::AR ? $style : null;
        $key = self::key($this->model, $text, $style, $lang);

        if ($this->find($key) !== null) {
            return 'cached';
        }

        if (!self::speakable($text, $lang) || (!$retryFailed && $this->failedRounds($key) >= self::MAX_FAILED_ROUNDS)) {
            return 'skipped';
        }

        if ($this->synthesizer === null) {
            return 'error';
        }

        $heardAll = [];
        do {
            $this->lastAttempts++;
            try {
                $wav = $this->synthesizer->synthesize($text, $style, $lang);
                $heard = $this->synthesizer->transcribe($wav, $lang);
            } catch (AudioException $e) {
                error_log('arab: tts «' . $text . '»: ' . $e->getMessage());

                return 'error';
            }
            $ok = SpokenMatch::matches($text, $heard, $style !== null, $lang);
            $heardAll[] = $heard;
        } while (!$ok && $this->lastAttempts < self::ATTEMPTS);

        if (!$ok) {
            $this->recordFailure($key, $text, $lang, 'услышано: ' . mb_substr(implode(' / ', $heardAll), 0, 300), $now);

            return 'failed';
        }

        $wavFile = tempnam(sys_get_temp_dir(), 'arab-tts-');
        $mp3File = $wavFile . '.mp3';

        try {
            file_put_contents($wavFile, $wav);
            $duration = $this->ffmpeg->toMp3($wavFile, $mp3File);
            $audio = (string) file_get_contents($mp3File);

            $st = $this->pdo->prepare(
                'INSERT INTO tts_cache (hash, text, style, lang, model, audio, bytes, duration_ms, transcript, created_at, last_used_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE hash = hash'
            );
            $st->bindValue(1, $key);
            $st->bindValue(2, $text);
            $st->bindValue(3, $style);
            $st->bindValue(4, $lang);
            $st->bindValue(5, $this->model);
            $st->bindValue(6, $audio, PDO::PARAM_LOB);
            $st->bindValue(7, strlen($audio), PDO::PARAM_INT);
            $st->bindValue(8, $duration, PDO::PARAM_INT);
            $st->bindValue(9, mb_substr($heard, 0, 500));
            $st->bindValue(10, $now, PDO::PARAM_INT);
            $st->bindValue(11, $now, PDO::PARAM_INT);
            $st->execute();
            $this->pdo->prepare('DELETE FROM tts_failure WHERE hash = ?')->execute([$key]);
        } catch (AudioException $e) {
            error_log('arab: tts «' . $text . '»: ' . $e->getMessage());

            return 'error';
        } finally {
            @unlink($wavFile);
            @unlink($mp3File);
        }

        return 'created';
    }

    /**
     * Что озвучивать у слова: само слово, мн. число, варианты диалектов и
     * русский перевод.
     *
     * @return list<array{0: string, 1: ?string, 2: string}>
     */
    public function textsForEntry(int $entryId): array
    {
        $st = $this->pdo->prepare(
            "SELECT arabic AS text, NULL AS style, 'ar' AS lang, 0 AS part, 0 AS n FROM entry WHERE id = ?
             UNION ALL SELECT plural, NULL, 'ar', 1, 0 FROM entry WHERE id = ? AND plural IS NOT NULL
             UNION ALL SELECT v.arabic, d.code, 'ar', 2, v.id FROM entry_variant v
                        JOIN dialect d ON d.id = v.dialect_id WHERE v.entry_id = ?
             UNION ALL SELECT translation_ru, NULL, 'ru', 3, 0 FROM entry WHERE id = ?
             ORDER BY part, n"
        );
        $st->execute([$entryId, $entryId, $entryId, $entryId]);

        return array_map(static fn(array $r): array => [(string) $r['text'], $r['style'], (string) $r['lang']], $st->fetchAll());
    }

    /**
     * Все тексты словаря без звука — для ночной досинтезации: сначала
     * арабские, потом русские.
     *
     * @return list<array{0: string, 1: ?string, 2: string}>
     */
    public function pending(int $limit, bool $retryFailed): array
    {
        $rows = $this->pdo->query(
            "SELECT text, style, lang FROM (
                SELECT arabic AS text, NULL AS style, 'ar' AS lang FROM entry
                UNION SELECT plural, NULL, 'ar' FROM entry WHERE plural IS NOT NULL
                UNION SELECT v.arabic, d.code, 'ar' FROM entry_variant v JOIN dialect d ON d.id = v.dialect_id
                UNION SELECT translation_ru, NULL, 'ru' FROM entry
             ) t ORDER BY lang"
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
            $key = self::key($this->model, (string) $row['text'], $row['style'], (string) $row['lang']);
            if (!isset($cached[$key]) && !isset($failed[$key]) && self::speakable((string) $row['text'], (string) $row['lang'])) {
                $result[] = [(string) $row['text'], $row['style'], (string) $row['lang']];
                if (count($result) >= $limit) {
                    break;
                }
            }
        }

        return $result;
    }

    /**
     * Звук текстов, которых в словаре больше нет и которые месяц не
     * проигрывались.
     *
     * @return int сколько строк удалено
     */
    public function collectGarbage(int $now, bool $dryRun = false): int
    {
        $removed = 0;
        $st = $this->pdo->query('SELECT hash, text, style, lang, last_used_at FROM tts_cache');

        foreach ($st->fetchAll() as $row) {
            if ((int) $row['last_used_at'] > $now - 30 * 86400 || $this->stillUsed((string) $row['text'], $row['style'], (string) $row['lang'])) {
                continue;
            }
            if (!$dryRun) {
                $this->pdo->prepare('DELETE FROM tts_cache WHERE hash = ?')->execute([$row['hash']]);
            }
            $removed++;
        }

        return $removed;
    }

    private function stillUsed(string $text, ?string $style, string $lang): bool
    {
        if ($lang === self::RU) {
            $st = $this->pdo->prepare('SELECT 1 FROM entry WHERE translation_ru = ? LIMIT 1');
            $st->execute([$text]);
        } elseif ($style === null) {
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
     * @param list<array{0: string, 1: ?string, 2?: string}> $texts
     * @return array<string, string>
     */
    private function lookup(string $table, array $texts): array
    {
        $byKey = [];
        foreach ($texts as $item) {
            [$text, $style] = $item;
            $lang = $item[2] ?? self::AR;
            $byKey[self::key($this->model, $text, $style, $lang)] = self::ref($text, $style, $lang);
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

    private function recordFailure(string $key, string $text, string $lang, string $reason, int $now): void
    {
        $this->pdo->prepare(
            'INSERT INTO tts_failure (hash, text, lang, reason, attempts, failed_at) VALUES (?, ?, ?, ?, 1, ?) AS new
             ON DUPLICATE KEY UPDATE reason = new.reason, attempts = tts_failure.attempts + 1, failed_at = new.failed_at'
        )->execute([$key, $text, $lang, $reason, $now]);
    }
}
