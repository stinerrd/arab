<?php

declare(strict_types=1);

namespace Arab;

use PDO;
use RuntimeException;

/**
 * Копия базы в SQL-файл перед миграцией. Своя, а не mysqldump: клиента MySQL
 * в контейнере php нет, а учётка приложения не имеет прав, нужных mysqldump
 * (RELOAD, PROCESS). Ночной бэкап сервера делает mysqldump отдельно.
 *
 * Все таблицы читаются в одной транзакции с CONSISTENT SNAPSHOT: копия
 * согласована, даже если сайт в это время пишет.
 */
final class DbDump
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function write(string $target): void
    {
        if (file_exists($target)) {
            throw new RuntimeException("Копия уже существует: {$target}");
        }

        $out = fopen($target, 'x');

        if ($out === false) {
            throw new RuntimeException("Не создаётся файл копии: {$target}");
        }

        chmod($target, 0600);

        try {
            $this->pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $this->pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
            fwrite($out, "SET NAMES utf8mb4 COLLATE utf8mb4_bin;\nSET FOREIGN_KEY_CHECKS = 0;\n\n");

            foreach ($this->tables() as $table) {
                $this->dumpTable($out, $table);
            }

            fwrite($out, "SET FOREIGN_KEY_CHECKS = 1;\n");
            $this->pdo->exec('COMMIT');
        } catch (\Throwable $e) {
            $this->pdo->exec('ROLLBACK');
            fclose($out);
            @unlink($target);

            throw $e;
        }

        fclose($out);
    }

    /** @return list<string> */
    private function tables(): array
    {
        return $this->pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @param resource $out */
    private function dumpTable($out, string $table): void
    {
        $create = $this->pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM);
        fwrite($out, "DROP TABLE IF EXISTS `{$table}`;\n{$create[1]};\n");

        $binary = $this->binaryColumns($table);

        // Без буфера: таблицы со звуком (BLOB) целиком в память не влезли бы.
        // Пока строки читаются, других запросов на этом соединении нет.
        $this->pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);

        try {
            $rows = $this->pdo->query("SELECT * FROM `{$table}`");

            while (($row = $rows->fetch(PDO::FETCH_ASSOC)) !== false) {
                $values = [];
                foreach ($row as $column => $value) {
                    $values[] = $this->literal($value, isset($binary[$column]));
                }
                fwrite($out, "INSERT INTO `{$table}` VALUES (" . implode(', ', $values) . ");\n");
            }

            $rows->closeCursor();
        } finally {
            $this->pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        }

        fwrite($out, "\n");
    }

    /** @return array<string, true> колонки с байтами, а не текстом */
    private function binaryColumns(string $table): array
    {
        $st = $this->pdo->prepare(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
                AND DATA_TYPE IN ('binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob')"
        );
        $st->execute([$table]);

        return array_fill_keys($st->fetchAll(PDO::FETCH_COLUMN), true);
    }

    private function literal(mixed $value, bool $binary): string
    {
        return match (true) {
            $value === null => 'NULL',
            is_int($value) => (string) $value,
            is_float($value) => var_export($value, true),
            // Hex, а не quote(): копию не ломают ни кавычки, ни обратная
            // косая (её смысл зависит от sql_mode), ни перевод строки внутри
            // значения. BLOB — _binary: как _utf8mb4 байты звука не прошли
            // бы проверку кодировки в строгом режиме.
            $binary => "_binary X'" . bin2hex((string) $value) . "'",
            default => "_utf8mb4 X'" . bin2hex((string) $value) . "'",
        };
    }
}
