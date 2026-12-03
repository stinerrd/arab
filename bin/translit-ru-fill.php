<?php

declare(strict_types=1);

/**
 * Транскрипция русского (transliteration_ru) для записей, где её нет (Gemini).
 * Разовое дозаполнение старых записей; новые получают её после сохранения.
 *
 *   php bin/translit-ru-fill.php            записать
 *   php bin/translit-ru-fill.php --dry-run  только показать
 */

require __DIR__ . '/../src/bootstrap.php';

use Arab\Config;
use Arab\Db;
use Arab\Dictionary\Categories;
use Arab\Dictionary\Entries;
use Arab\Suggest\Gemini;
use Arab\Suggest\RussianTransliterator;
use Arab\Suggest\SuggestException;

$dryRun = in_array('--dry-run', $argv, true);
$key = Config::geminiApiKey();
if ($key === null) {
    fwrite(STDERR, "ARAB_GEMINI_API_KEY не задан.\n");
    exit(1);
}

$pdo = Db::pdo();
$entries = new Entries($pdo, new Categories($pdo));
$transliterator = new RussianTransliterator(new Gemini($key, Config::geminiModels()));

try {
    $proposals = $transliterator->propose($entries);
} catch (SuggestException $e) {
    fwrite(STDERR, 'Модель не ответила: ' . $e->getMessage() . "\n");
    exit(1);
}

foreach ($proposals as $p) {
    echo ($dryRun ? '[DRY] ' : '') . "#{$p['id']} {$p['translation_ru']} → " . ($p['transliteration_ru'] ?? '—') . "\n";
}

if (!$dryRun) {
    // Ответ модели уже есть — второй запрос не нужен.
    echo 'Записано: ' . RussianTransliterator::save($entries, $proposals) . ' из ' . count($proposals) . "\n";
}
