<?php

declare(strict_types=1);

/**
 * Арабские имена категориям, у которых есть только русское (Gemini).
 *
 *   php bin/categories-translate.php            записать
 *   php bin/categories-translate.php --dry-run  только показать
 */

require __DIR__ . '/../src/bootstrap.php';

use Arab\Config;
use Arab\Db;
use Arab\Dictionary\Categories;
use Arab\Suggest\CategoryTranslator;
use Arab\Suggest\Gemini;

$dryRun = in_array('--dry-run', $argv, true);
$key = Config::geminiApiKey();
if ($key === null) {
    fwrite(STDERR, "ARAB_GEMINI_API_KEY не задан.\n");
    exit(1);
}

$categories = new Categories(Db::pdo());
$translator = new CategoryTranslator(new Gemini($key, Config::geminiModels()));
$owners = Db::pdo()->query('SELECT DISTINCT owner FROM category WHERE name_ar IS NULL AND name_ru IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN);

foreach ($owners as $owner) {
    $missing = $categories->missingArabic($owner);
    $names = $translator->translate(array_column($missing, 'name_ru'));
    foreach ($missing as $category) {
        echo ($dryRun ? '[DRY] ' : '') . $category['name_ru'] . ' → ' . ($names[$category['name_ru']] ?? '—') . "\n";
    }
    if (!$dryRun) {
        // Перевод уже есть — второй запрос к модели не нужен.
        $done = 0;
        foreach ($missing as $category) {
            if (isset($names[$category['name_ru']])) {
                try {
                    $categories->update($owner, (int) $category['id'], $category['name_ru'], $names[$category['name_ru']]);
                    $done++;
                } catch (DomainException $e) {
                    echo "  пропуск «{$category['name_ru']}»: {$e->getMessage()}\n";
                }
            }
        }
        echo "Записано: {$done} из " . count($missing) . "\n";
    }
}
