<?php

declare(strict_types=1);

namespace Arab\Tests\Support;

use Arab\Db;
use Arab\Migrator;
use PDO;

final class Database
{
    /** Пустая база в памяти со всеми миграциями проекта. */
    public static function migrated(): PDO
    {
        $pdo = Db::connect(':memory:');
        $migrator = new Migrator($pdo, dirname(__DIR__, 2) . '/db/migrations');

        foreach ($migrator->pending() as $name) {
            $migrator->apply($name, 1000);
        }

        return $pdo;
    }
}
