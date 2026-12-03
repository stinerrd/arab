<?php

declare(strict_types=1);

/**
 * Уборка кэша синтеза: звук текстов, которых в словаре больше нет и которые
 * месяц не проигрывались. Записи носителей уходят из базы вместе со словом
 * или вариантом (каскад) — убирать за ними нечего.
 *
 *   php bin/audio-gc.php            удалить
 *   php bin/audio-gc.php --dry-run  только посчитать
 */

require __DIR__ . '/../src/bootstrap.php';

use Arab\Audio\Ffmpeg;
use Arab\Audio\TtsCache;
use Arab\Config;
use Arab\Db;

$dryRun = in_array('--dry-run', $argv, true);

$tts = (new TtsCache(Db::pdo(), Config::ttsModel(), new Ffmpeg()))->collectGarbage(time(), $dryRun);

echo ($dryRun ? '[DRY] ' : '') . "синтез: {$tts}\n";
