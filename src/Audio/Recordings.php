<?php

declare(strict_types=1);

namespace Arab\Audio;

use Arab\I18n;
use PDO;

/**
 * Записи носителей. Файл приводится к mp3 и кладётся под случайным именем в
 * audio/native/; строка в recording ссылается на него относительным путём.
 * Владелец — через запись словаря.
 */
final class Recordings
{
    public const MAX_UPLOAD_BYTES = 8 * 1024 * 1024;
    private const TARGETS = ['arabic', 'plural', 'variant'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $audioDir,
        private readonly Ffmpeg $ffmpeg,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function forEntry(string $owner, int $entryId): array
    {
        $st = $this->pdo->prepare(
            'SELECT r.*, v.arabic AS variant_arabic, d.name_ru AS dialect_name
               FROM recording r
               JOIN entry e ON e.id = r.entry_id
               LEFT JOIN entry_variant v ON v.id = r.variant_id
               LEFT JOIN dialect d ON d.id = v.dialect_id
              WHERE e.owner = ? AND r.entry_id = ?
              ORDER BY r.target, r.variant_id, r.id'
        );
        $st->execute([$owner, $entryId]);

        return $st->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function find(string $owner, int $id): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT r.* FROM recording r JOIN entry e ON e.id = r.entry_id WHERE e.owner = ? AND r.id = ?'
        );
        $st->execute([$owner, $id]);
        $row = $st->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Первая запись произношения самого слова — для кнопки 🔊 в списке.
     *
     * @param list<int> $entryIds
     * @return array<int, int> entry_id => recording id
     */
    public function firstForEntries(array $entryIds): array
    {
        if ($entryIds === []) {
            return [];
        }

        $marks = implode(',', array_fill(0, count($entryIds), '?'));
        $st = $this->pdo->prepare(
            "SELECT entry_id, MIN(id) FROM recording WHERE target = 'arabic' AND entry_id IN ({$marks}) GROUP BY entry_id"
        );
        $st->execute($entryIds);

        return array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * Источники, которые уже вводились, — подсказки для поля «кто говорит».
     *
     * @return list<string>
     */
    public function sources(string $owner): array
    {
        $st = $this->pdo->prepare(
            'SELECT r.source FROM recording r JOIN entry e ON e.id = r.entry_id
              WHERE e.owner = ? AND r.source IS NOT NULL
              GROUP BY r.source ORDER BY MAX(r.id) DESC LIMIT 20'
        );
        $st->execute([$owner]);

        return $st->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * @throws AudioException с текстом для пользователя
     */
    public function add(
        string $owner,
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

        $st = $this->pdo->prepare('SELECT plural FROM entry WHERE owner = ? AND id = ?');
        $st->execute([$owner, $entryId]);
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

        $name = bin2hex(random_bytes(16));
        $relative = 'native/' . substr($name, 0, 2) . '/' . $name . '.mp3';
        $absolute = $this->audioDir . '/' . $relative;

        if (!is_dir(dirname($absolute)) && !mkdir(dirname($absolute), 0755, true) && !is_dir(dirname($absolute))) {
            throw new \RuntimeException('Не создаётся каталог ' . dirname($absolute));
        }

        $duration = $this->ffmpeg->toMp3($uploadedFile, $absolute);

        try {
            $this->pdo->prepare(
                'INSERT INTO recording (entry_id, variant_id, target, source, note, path, bytes, duration_ms, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $entryId, $variantId, $target,
                $source === null ? null : mb_substr($source, 0, 200),
                $note === null ? null : mb_substr($note, 0, 1000),
                $relative, (int) filesize($absolute), $duration, $now,
            ]);
        } catch (\Throwable $e) {
            @unlink($absolute);

            throw $e;
        }

        return (int) $this->pdo->lastInsertId();
    }

    /** @return int|null id записи словаря или null, если записи нет */
    public function delete(string $owner, int $id): ?int
    {
        $recording = $this->find($owner, $id);

        if ($recording === null) {
            return null;
        }

        $this->pdo->prepare('DELETE FROM recording WHERE id = ?')->execute([$id]);
        @unlink($this->audioDir . '/' . $recording['path']);

        return (int) $recording['entry_id'];
    }

    public function absolutePath(array $recording): string
    {
        return $this->audioDir . '/' . $recording['path'];
    }

    /**
     * Файлы в native/, на которые нет ссылок: остаются после каскадного
     * удаления слова или варианта. Удаляются только старше часа — чтобы не
     * задеть файл, строка которого ещё не записана.
     *
     * @return int сколько удалено
     */
    public function collectGarbage(int $now, bool $dryRun = false): int
    {
        $known = array_flip($this->pdo->query('SELECT path FROM recording')->fetchAll(PDO::FETCH_COLUMN));
        $removed = 0;

        foreach (glob($this->audioDir . '/native/*/*.mp3') ?: [] as $file) {
            $relative = substr($file, strlen($this->audioDir) + 1);

            if (isset($known[$relative]) || filemtime($file) > $now - 3600) {
                continue;
            }

            if (!$dryRun) {
                unlink($file);
            }
            $removed++;
        }

        return $removed;
    }
}
