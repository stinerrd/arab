<?php

declare(strict_types=1);

namespace Arab\Audio;

use Arab\I18n;
use PDO;

/**
 * Записи носителей. Файл приводится к mp3 и хранится в recording.audio
 * (BLOB): бэкап базы — бэкап и звука. Словарь общий: записи видят, добавляют
 * и удаляют все пользователи.
 *
 * target: arabic — слово, plural — мн. число, variant — вариант диалекта,
 * translation — русский перевод (translation_ru).
 */
final class Recordings
{
    public const MAX_UPLOAD_BYTES = 8 * 1024 * 1024;
    public const TARGETS = ['arabic', 'plural', 'variant', 'translation'];

    /** Колонки без самого звука: списки и проверки не тянут BLOB. */
    private const COLUMNS = 'r.id, r.entry_id, r.variant_id, r.target, r.source, r.note, r.bytes, r.duration_ms, r.created_at';

    public function __construct(
        private readonly PDO $pdo,
        private readonly Ffmpeg $ffmpeg,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function forEntry(int $entryId): array
    {
        $st = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . ', r.audio IS NOT NULL AS has_audio, v.arabic AS variant_arabic, d.name_ru AS dialect_name
               FROM recording r
               LEFT JOIN entry_variant v ON v.id = r.variant_id
               LEFT JOIN dialect d ON d.id = v.dialect_id
              WHERE r.entry_id = ?
              ORDER BY r.target, r.variant_id, r.id'
        );
        $st->execute([$entryId]);

        return $st->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM recording r WHERE r.id = ?');
        $st->execute([$id]);
        $row = $st->fetch();

        return $row === false ? null : $row;
    }

    /** Звук записи (mp3) или null — записи нет или старый файл ещё не перенесён в базу. */
    public function audio(int $id): ?string
    {
        $st = $this->pdo->prepare('SELECT audio FROM recording WHERE id = ? AND audio IS NOT NULL');
        $st->execute([$id]);
        $audio = $st->fetchColumn();

        return is_string($audio) ? $audio : null;
    }

    /**
     * Первая запись слова ('arabic') или его русского перевода
     * ('translation') — для кнопки 🔊 в списке и в упражнениях.
     *
     * @param list<int> $entryIds
     * @param 'arabic'|'translation' $target
     * @return array<int, int> entry_id => recording id
     */
    public function firstForEntries(array $entryIds, string $target = 'arabic'): array
    {
        if ($entryIds === []) {
            return [];
        }

        $marks = implode(',', array_fill(0, count($entryIds), '?'));
        $st = $this->pdo->prepare(
            "SELECT entry_id, MIN(id) FROM recording
              WHERE target = ? AND audio IS NOT NULL AND entry_id IN ({$marks}) GROUP BY entry_id"
        );
        $st->execute([$target, ...$entryIds]);

        return array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * Источники, которые уже вводились, — подсказки для поля «кто говорит».
     *
     * @return list<string>
     */
    public function sources(): array
    {
        return $this->pdo->query(
            'SELECT source FROM recording WHERE source IS NOT NULL
              GROUP BY source ORDER BY MAX(id) DESC LIMIT 20'
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * @throws AudioException с текстом для пользователя
     */
    public function add(
        int $entryId,
        string $target,
        ?int $variantId,
        string $uploadedFile,
        ?string $source,
        ?string $note,
        int $now,
    ): int {
        if (!in_array($target, self::TARGETS, true)) {
            throw new AudioException('Неизвестно, к чему относится запись.');
        }

        $st = $this->pdo->prepare('SELECT plural FROM entry WHERE id = ?');
        $st->execute([$entryId]);
        $entry = $st->fetch();

        if ($entry === false) {
            throw new AudioException('Такого слова нет.');
        }

        if ($target === 'variant') {
            $st = $this->pdo->prepare('SELECT 1 FROM entry_variant WHERE id = ? AND entry_id = ?');
            $st->execute([$variantId, $entryId]);

            if ($st->fetchColumn() === false) {
                throw new AudioException('Такого варианта у слова нет.');
            }
        } else {
            $variantId = null;
        }

        if ($target === 'plural' && $entry['plural'] === null) {
            throw new AudioException('У слова не указано множественное число.');
        }

        if (!is_file($uploadedFile) || filesize($uploadedFile) === 0) {
            throw new AudioException('Файл не дошёл до сервера.');
        }

        if (filesize($uploadedFile) > self::MAX_UPLOAD_BYTES) {
            throw new AudioException(I18n::t('Файл больше {mb} МБ.', ['mb' => self::MAX_UPLOAD_BYTES >> 20]));
        }

        $mp3File = tempnam(sys_get_temp_dir(), 'arab-rec-');

        try {
            $duration = $this->ffmpeg->toMp3($uploadedFile, $mp3File . '.mp3');
            $audio = (string) file_get_contents($mp3File . '.mp3');
        } finally {
            @unlink($mp3File);
            @unlink($mp3File . '.mp3');
        }

        $st = $this->pdo->prepare(
            'INSERT INTO recording (entry_id, variant_id, target, source, note, audio, bytes, duration_ms, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $st->bindValue(1, $entryId, PDO::PARAM_INT);
        $st->bindValue(2, $variantId, $variantId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $st->bindValue(3, $target);
        $st->bindValue(4, $source === null ? null : mb_substr($source, 0, 200));
        $st->bindValue(5, $note === null ? null : mb_substr($note, 0, 1000));
        $st->bindValue(6, $audio, PDO::PARAM_LOB);
        $st->bindValue(7, strlen($audio), PDO::PARAM_INT);
        $st->bindValue(8, $duration, PDO::PARAM_INT);
        $st->bindValue(9, $now, PDO::PARAM_INT);
        $st->execute();

        return (int) $this->pdo->lastInsertId();
    }

    /** @return int|null id записи словаря или null, если записи нет */
    public function delete(int $id): ?int
    {
        $recording = $this->find($id);

        if ($recording === null) {
            return null;
        }

        $this->pdo->prepare('DELETE FROM recording WHERE id = ?')->execute([$id]);

        return (int) $recording['entry_id'];
    }
}
