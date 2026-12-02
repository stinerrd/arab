<?php

declare(strict_types=1);

/**
 * Уборка звука: файлы записей без строк (после каскадного удаления слова или
 * варианта) и синтез текстов, которых в словаре больше нет.
 *
 *   php bin/audio-gc.php            удалить
 *   php bin/audio-gc.php --dry-run  только посчитать
 */

require __DIR__ . '/../src/bootstrap.php';

use Arab\Audio\Ffmpeg;
use Arab\Audio\Recordings;
use Arab\Audio\TtsCache;
use Arab\Config;
use Arab\Db;

$dryRun = in_array('--dry-run', $argv, true);
$now = time();

$recordings = (new Recordings(Db::pdo(), Config::audioDir(), new Ffmpeg()))->collectGarbage($now, $dryRun);
$tts = (new TtsCache(Db::pdo(), Config::audioDir(), Config::ttsModel(), new Ffmpeg()))->collectGarbage($now, $dryRun);

echo ($dryRun ? '[DRY] ' : '') . "записи носителей: {$recordings}, синтез: {$tts}\n";
