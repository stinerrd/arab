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

        $rows = $this->pdo->query("SELECT * FROM `{$table}`");

        while (($row = $rows->fetch(PDO::FETCH_ASSOC)) !== false) {
            $values = array_map(fn(mixed $v): string => $this->literal($v), array_values($row));
            fwrite($out, "INSERT INTO `{$table}` VALUES (" . implode(', ', $values) . ");\n");
        }

        fwrite($out, "\n");
    }

    private function literal(mixed $value): string
    {
        return match (true) {
            $value === null => 'NULL',
            is_int($value) => (string) $value,
            is_float($value) => var_export($value, true),
            // Hex, а не quote(): копию не ломают ни кавычки, ни обратная
            // косая (её смысл зависит от sql_mode), ни перевод строки внутри
            // значения.
            default => "_utf8mb4 X'" . bin2hex((string) $value) . "'",
        };
    }
}
