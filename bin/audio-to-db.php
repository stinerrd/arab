<?php

declare(strict_types=1);

/**
 * Перенос звука из файлов ARAB_DATA_DIR/audio в базу (миграция 006). Один
 * раз на сервере, руками, сразу после деплоя; повторный запуск ничего не
 * делает.
 *
 *   php bin/audio-to-db.php --dry-run  что перенеслось бы
 *   php bin/audio-to-db.php
 *
 * Файлы и path остаются. Код выхода 1 — есть пропавшие файлы или файлы не
 * того размера. Такая запись носителя остаётся без звука и не играется: 🔊
 * берёт другую запись, синтез или голос браузера. Такая строка синтеза
 * удаляется — ночной tts-prefill озвучит текст заново.
 */

require __DIR__ . '/../src/bootstrap.php';

use Arab\Audio\FileImport;
use Arab\Config;
use Arab\Db;

$dryRun = in_array('--dry-run', $argv, true);
$result = (new FileImport(Db::pdo(), Config::audioDir()))->run($dryRun);
$problems = 0;

foreach ($result as $table => $stats) {
    echo ($dryRun ? '[DRY] ' : '') . "{$table}: перенесено {$stats['imported']}, нет файла "
        . count($stats['missing']) . ', размер не совпал ' . count($stats['mismatched'])
        . ($table === 'tts_cache' ? ', строк удалено ' . $stats['deleted'] : '') . "\n";

    foreach ($stats['missing'] as $path) {
        echo "  нет файла: {$path}\n";
    }
    foreach ($stats['mismatched'] as $path) {
        echo "  размер не совпал: {$path}\n";
    }
    $problems += count($stats['missing']) + count($stats['mismatched']);
}

exit($problems > 0 ? 1 : 0);
