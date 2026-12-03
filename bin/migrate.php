<?php

declare(strict_types=1);

/**
 *   php bin/migrate.php            применить недостающие (перед этим — копия базы)
 *   php bin/migrate.php --status   что применено, что нет
 *   php bin/migrate.php --dry-run  что будет применено, ничего не меняя
 *
 * Копия — ARAB_DATA_DIR/backup/before-<миграция>.<время>.sql. Восстановить:
 *   mysql -u … arab < файл
 */

require __DIR__ . '/../src/bootstrap.php';

use Arab\Config;
use Arab\Db;
use Arab\DbDump;
use Arab\Migrator;

$args = array_slice($argv, 1);
$status = in_array('--status', $args, true);
$dryRun = in_array('--dry-run', $args, true);

$pdo = Db::pdo();
$isNew = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn() === 0;
$migrator = new Migrator($pdo, dirname(__DIR__) . '/db/migrations');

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
    $dir = Config::dataDir() . '/backup';

    if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
        fwrite(STDERR, "Не создаётся каталог копий {$dir}\n");
        exit(1);
    }

    $backup = sprintf('%s/before-%s.%s.sql', $dir, pathinfo($pending[0], PATHINFO_FILENAME), date('Ymd-His'));
    (new DbDump($pdo))->write($backup);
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
