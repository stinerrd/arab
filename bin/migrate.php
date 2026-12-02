<?php

declare(strict_types=1);

/**
 *   php bin/migrate.php            применить недостающие (перед этим — копия базы)
 *   php bin/migrate.php --status   что применено, что нет
 *   php bin/migrate.php --dry-run  что будет применено, ничего не меняя
 */

require __DIR__ . '/../src/bootstrap.php';

use Arab\Config;
use Arab\Db;
use Arab\Migrator;

$args = array_slice($argv, 1);
$status = in_array('--status', $args, true);
$dryRun = in_array('--dry-run', $args, true);

$dbPath = Config::dbPath();
$isNew = !file_exists($dbPath);
$migrator = new Migrator(Db::connect($dbPath), dirname(__DIR__) . '/db/migrations');

if ($status) {
    $applied = $migrator->applied();
    foreach ($migrator->all() as $name) {
        printf("%-40s %s\n", $name, isset($applied[$name]) ? date('Y-m-d H:i:s', $applied[$name]) : 'НЕ ПРИМЕНЕНА');
    }
    exit(0);
}

$pending = $migrator->pending();

if ($pending === []) {
    echo "Все миграции применены.\n";
    exit(0);
}

if ($dryRun) {
    foreach ($pending as $name) {
        echo "[DRY] применил бы {$name}\n";
    }
    exit(0);
}

if (!$isNew) {
    $backup = sprintf('%s.before-%s.%s.sqlite', $dbPath, pathinfo($pending[0], PATHINFO_FILENAME), date('Ymd-His'));
    $migrator->backup($backup);
    echo "копия базы: {$backup}\n";
}

foreach ($pending as $name) {
    echo "применяю {$name} ... ";

    try {
        $migrator->apply($name, time());
        echo "готово\n";
    } catch (Throwable $e) {
        echo "ОШИБКА\n";
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(1);
    }
}

echo "Готово.\n";
