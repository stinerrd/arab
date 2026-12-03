<?php

declare(strict_types=1);

namespace Arab\Tests\Support;

use Arab\Db;
use Arab\Migrator;
use PDO;
use RuntimeException;

/**
 * Тестовые базы MySQL: ARAB_TEST_DB_DSN без dbname, учётка с правами на
 * базы arab_test* (локально — docker/mysql-init, в CI — root сервиса mysql).
 */
final class Database
{
    private static ?PDO $migrated = null;

    /** @var array<string, list<array<string, mixed>>> строки после миграций (справочник диалектов) */
    private static array $seed = [];

    /**
     * База со всеми миграциями проекта, как после первого деплоя. Схема
     * создаётся один раз на прогон; перед каждым тестом таблицы очищаются
     * (TRUNCATE — заодно с AUTO_INCREMENT) и в них возвращается то, что
     * положили миграции.
     */
    public static function migrated(): PDO
    {
        if (self::$migrated === null) {
            $pdo = self::fresh('arab_test');
            $migrator = new Migrator($pdo, dirname(__DIR__, 2) . '/db/migrations');

            foreach ($migrator->pending() as $name) {
                $migrator->apply($name, 1000);
            }

            foreach (self::tables($pdo) as $table) {
                self::$seed[$table] = $pdo->query("SELECT * FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
            }

            return self::$migrated = $pdo;
        }

        $pdo = self::$migrated;

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

        foreach (self::$seed as $table => $rows) {
            $pdo->exec("TRUNCATE TABLE `{$table}`");

            foreach ($rows as $row) {
                $columns = '`' . implode('`, `', array_keys($row)) . '`';
                $marks = implode(', ', array_fill(0, count($row), '?'));
                $pdo->prepare("INSERT INTO `{$table}` ({$columns}) VALUES ({$marks})")->execute(array_values($row));
            }
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        return $pdo;
    }

    /** Пустая база с именем arab_test_<suffix>: пересоздаётся при каждом вызове. */
    public static function fresh(string $name): PDO
    {
        if (!str_starts_with($name, 'arab_test') || preg_match('/^\w+$/', $name) !== 1) {
            throw new RuntimeException("Тестовая база должна называться arab_test*: {$name}");
        }

        $server = self::connect(self::env('ARAB_TEST_DB_DSN'));
        $server->exec("DROP DATABASE IF EXISTS `{$name}`");
        $server->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_bin");

        return self::connect(self::env('ARAB_TEST_DB_DSN') . ";dbname={$name}");
    }

    /** @return list<string> */
    private static function tables(PDO $pdo): array
    {
        $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);

        return array_values(array_filter($tables, static fn(string $t): bool => $t !== 'migrations'));
    }

    private static function connect(string $dsn): PDO
    {
        return Db::connect($dsn, self::env('ARAB_TEST_DB_USER'), (string) getenv('ARAB_TEST_DB_PASSWORD'));
    }

    private static function env(string $name): string
    {
        $value = getenv($name);

        if ($value === false || $value === '') {
            throw new RuntimeException("Не задана {$name}: тестам нужен MySQL (см. CLAUDE.md, «Тесты»)");
        }

        return $value;
    }
}
