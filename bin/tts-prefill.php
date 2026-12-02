<?php

declare(strict_types=1);

/**
 * Досинтезация звука для всего словаря, чего ещё нет в кэше. Ночью из cron.
 *
 *   php bin/tts-prefill.php                 до 300 текстов
 *   php bin/tts-prefill.php --limit 20
 *   php bin/tts-prefill.php --retry-failed  повторить и не прошедшие самопроверку
 *   php bin/tts-prefill.php --dry-run       только список
 *
 * Темп — не больше 8 текстов в минуту: на каждый текст два запроса (синтез и
 * распознавание), а лимит Tier 1 — 10 запросов в минуту на модель.
 */

require __DIR__ . '/../src/bootstrap.php';

use Arab\Audio\Ffmpeg;
use Arab\Audio\GeminiSpeech;
use Arab\Audio\TtsCache;
use Arab\Config;
use Arab\Db;

$args = array_slice($argv, 1);
$limit = 300;
foreach ($args as $i => $arg) {
    if ($arg === '--limit' && isset($args[$i + 1])) {
        $limit = max(1, (int) $args[$i + 1]);
    }
}
$retry = in_array('--retry-failed', $args, true);
$dryRun = in_array('--dry-run', $args, true);

$key = Config::geminiApiKey();
if ($key === null) {
    fwrite(STDERR, "ARAB_GEMINI_API_KEY не задан — синтез выключен.\n");
    exit(0);
}

$cache = new TtsCache(Db::pdo(), Config::audioDir(), Config::ttsModel(), new Ffmpeg(), new GeminiSpeech($key, Config::ttsModel(), Config::sttModel()));
$pending = $cache->pending($limit, $retry);
$stats = [];

foreach ($pending as $i => [$text, $style]) {
    if ($dryRun) {
        echo ($style ?? 'msa') . "\t{$text}\n";
        continue;
    }
    if ($i > 0) {
        sleep(8);
    }
    $status = $cache->ensure($text, $style, time(), $retry);
    $stats[$status] = ($stats[$status] ?? 0) + 1;
    echo date('H:i:s') . " {$status}\t" . ($style ?? 'msa') . "\t{$text}\n";
}

echo 'Итого: ' . count($pending) . ' ' . json_encode($stats, JSON_UNESCAPED_UNICODE) . "\n";
