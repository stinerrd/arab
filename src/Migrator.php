<?php

declare(strict_types=1);

namespace Arab;

use PDO;
use RuntimeException;

/**
 * Миграции схемы из db/migrations/NNN_*.sql.
 *
 * В MySQL DDL фиксируется сразу, транзакция вокруг миграции только
 * притворялась бы откатом. Поэтому файл выполняется по одному оператору, а
 * перед применением bin/migrate.php снимает копию базы (DbDump): упавшая на
 * середине миграция восстанавливается из неё.
 */
final class Migrator
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $dir,
    ) {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS migrations (
                name       VARCHAR(190) NOT NULL PRIMARY KEY,
                applied_at BIGINT       NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin'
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

        // По одному оператору: при exec() нескольких сразу PDO сообщает только
        // об ошибке в первом, остальные падали бы молча.
        foreach (self::statements($sql) as $i => $statement) {
            try {
                $this->pdo->exec($statement);
            } catch (\PDOException $e) {
                throw new RuntimeException(
                    "{$name}, оператор " . ($i + 1) . ': ' . $e->getMessage() . '. Схема может быть применена наполовину.',
                    0,
                    $e,
                );
            }
        }

        $st = $this->pdo->prepare('INSERT INTO migrations (name, applied_at) VALUES (?, ?)');
        $st->execute([$name, $now]);
    }

    /**
     * Делит файл на операторы по «;» в конце строки. Строки-комментарии
     * «--» отбрасываются; «;» внутри строкового литерала посреди строки
     * разделителем не считается.
     *
     * @return list<string>
     */
    public static function statements(string $sql): array
    {
        $lines = array_filter(
            explode("\n", str_replace("\r\n", "\n", $sql)),
            static fn(string $line): bool => !str_starts_with(ltrim($line), '--'),
        );
        $parts = preg_split('/;\s*$/m', implode("\n", $lines)) ?: [];

        return array_values(array_filter(array_map('trim', $parts), static fn(string $p): bool => $p !== ''));
    }
}
