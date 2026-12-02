<?php

declare(strict_types=1);

namespace Arab;

use PDO;
use RuntimeException;

/**
 * Миграции схемы из db/migrations/NNN_*.sql.
 *
 * В SQLite DDL транзакционный, поэтому каждая миграция применяется целиком
 * или не применяется вовсе.
 */
final class Migrator
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $dir,
    ) {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS migrations (
                name       TEXT    NOT NULL PRIMARY KEY,
                applied_at INTEGER NOT NULL
            )'
        );
    }

    /** @return list<string> имена файлов по порядку */
    public function all(): array
    {
        $files = glob($this->dir . '/*.sql') ?: [];
        $names = array_map('basename', $files);
        sort($names, SORT_STRING);

        return $names;
    }

    /** @return array<string, int> имя => время применения */
    public function applied(): array
    {
        $rows = $this->pdo->query('SELECT name, applied_at FROM migrations')->fetchAll(PDO::FETCH_KEY_PAIR);

        return array_map('intval', $rows);
    }

    /** @return list<string> */
    public function pending(): array
    {
        $applied = $this->applied();

        return array_values(array_filter($this->all(), static fn(string $n): bool => !isset($applied[$n])));
    }

    public function apply(string $name, int $now): void
    {
        $sql = file_get_contents($this->dir . '/' . $name);

        if ($sql === false) {
            throw new RuntimeException("Не читается миграция {$name}");
        }

        $this->pdo->beginTransaction();

        try {
            $this->pdo->exec($sql);
            $st = $this->pdo->prepare('INSERT INTO migrations (name, applied_at) VALUES (?, ?)');
            $st->execute([$name, $now]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();

            throw $e;
        }

        // Проверка внешних ключей после миграции: пересоздание таблицы в SQLite
        // может оставить висячие ссылки, и транзакция этого не заметит.
        $violations = $this->pdo->query('PRAGMA foreign_key_check')->fetchAll();

        if ($violations !== []) {
            throw new RuntimeException("После {$name} нарушены внешние ключи: " . count($violations));
        }
    }

    /**
     * Консистентная копия базы. VACUUM INTO, а не copy(): рядом с файлом живут
     * -wal и -shm, и копия одного файла на ходу может оказаться битой.
     */
    public function backup(string $target): void
    {
        if (file_exists($target)) {
            throw new RuntimeException("Копия уже существует: {$target}");
        }

        $st = $this->pdo->prepare('VACUUM INTO ?');
        $st->execute([$target]);
    }
}
