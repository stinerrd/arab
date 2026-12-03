<?php

declare(strict_types=1);

/**
 * Одноразовый переезд словаря из SQLite в MySQL (2026-12).
 *
 *   php bin/sqlite-to-mysql.php /data/arab.sqlite --dry-run   перенести, сверить и откатить
 *   php bin/sqlite-to-mysql.php /data/arab.sqlite             перенести и сверить
 *
 * Ожидает: в SQLite применены ровно миграции 001–004 из db/sqlite/, в MySQL —
 * db/migrations, и в таблицах MySQL пусто (кроме справочника диалектов —
 * он заменяется строками из SQLite с теми же id). Всё идёт одной транзакцией:
 * после вставки каждая таблица сверяется построчно с источником, при любом
 * расхождении — откат, в MySQL ничего не остаётся. Файл SQLite не меняется
 * (открыт только на чтение) — он и есть путь назад.
 */

require __DIR__ . '/../src/bootstrap.php';

use Arab\Db;

$args = array_slice($argv, 1);
$dryRun = in_array('--dry-run', $args, true);
$paths = array_values(array_filter($args, static fn(string $a): bool => !str_starts_with($a, '--')));

if (count($paths) !== 1 || !is_file($paths[0])) {
    fwrite(STDERR, "Использование: php bin/sqlite-to-mysql.php <файл.sqlite> [--dry-run]\n");
    exit(2);
}

/**
 * Таблицы в порядке внешних ключей: имя => [колонка MySQL => колонка SQLite, ключ сортировки].
 * В SQLite колонка tts_*.key, в MySQL — hash (KEY зарезервировано).
 *
 * @return array<string, array{0: array<string, string>, 1: string}>
 */
function tables(): array
{
    $same = static fn(string ...$c): array => array_combine($c, $c);

    return [
        'setting' => [$same('owner', 'name', 'value'), 'owner, name'],
        'dialect' => [$same('id', 'code', 'name_ru', 'tts_lang', 'sort_order'), 'id'],
        'entry' => [$same('id', 'owner', 'kind', 'arabic', 'arabic_plain', 'transliteration', 'translation_ru', 'translation_de', 'note', 'root', 'plural', 'part_of_speech', 'gender', 'search_text', 'created_at', 'updated_at'), 'id'],
        'category' => [$same('id', 'owner', 'name_ru', 'name_ru_key', 'name_ar', 'name_ar_plain', 'created_at'), 'id'],
        'entry_category' => [$same('entry_id', 'category_id'), 'entry_id, category_id'],
        'entry_variant' => [$same('id', 'entry_id', 'dialect_id', 'arabic', 'arabic_plain', 'transliteration', 'note', 'created_at', 'updated_at'), 'id'],
        'card' => [$same('id', 'entry_id', 'direction', 'ease', 'interval_days', 'due_at', 'reps', 'lapses', 'suspended', 'created_at'), 'id'],
        'review_log' => [$same('id', 'card_id', 'reviewed_at', 'rating', 'mode', 'ease_before', 'ease_after', 'interval_before', 'interval_after', 'duration_ms'), 'id'],
        'recording' => [$same('id', 'entry_id', 'variant_id', 'target', 'source', 'note', 'path', 'bytes', 'duration_ms', 'created_at'), 'id'],
        'tts_cache' => [['hash' => 'key'] + $same('text', 'style', 'model', 'path', 'bytes', 'duration_ms', 'transcript', 'created_at', 'last_used_at'), 'hash'],
        'tts_failure' => [['hash' => 'key'] + $same('text', 'reason', 'attempts', 'failed_at'), 'hash'],
    ];
}

const SQLITE_MIGRATIONS = ['001_setting.sql', '002_dictionary.sql', '003_review.sql', '004_audio.sql'];

$sqlite = new PDO('sqlite:' . $paths[0], null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
]);
$mysql = Db::pdo();

$applied = $sqlite->query('SELECT name FROM migrations ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
if ($applied !== SQLITE_MIGRATIONS) {
    fwrite(STDERR, 'В SQLite не та схема: ' . implode(', ', $applied) . "\n");
    exit(1);
}

$pending = array_diff(
    array_map('basename', glob(dirname(__DIR__) . '/db/migrations/*.sql') ?: []),
    $mysql->query('SELECT name FROM migrations')->fetchAll(PDO::FETCH_COLUMN),
);
if ($pending !== []) {
    fwrite(STDERR, 'В MySQL не применены миграции: ' . implode(', ', $pending) . ". Сначала bin/migrate.php\n");
    exit(1);
}

foreach (array_keys(tables()) as $table) {
    if ($table !== 'dialect' && (int) $mysql->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn() > 0) {
        fwrite(STDERR, "В MySQL таблица {$table} не пуста — переезд уже был? Остановлено.\n");
        exit(1);
    }
}

/** @param array<string, mixed> $row */
function normalized(array $row): array
{
    return array_map(static fn(mixed $v): ?string => match (true) {
        $v === null => null,
        is_float($v) => rtrim(rtrim(sprintf('%.10F', $v), '0'), '.'),
        default => (string) $v,
    }, $row);
}

$mysql->beginTransaction();

try {
    $mysql->exec('DELETE FROM dialect');

    foreach (tables() as $table => [$columns, $order]) {
        $source = $sqlite->query(sprintf(
            'SELECT %s FROM %s ORDER BY %s',
            implode(', ', array_map(static fn(string $my, string $lite): string => "\"{$lite}\" AS \"{$my}\"", array_keys($columns), $columns)),
            $table,
            str_replace('hash', '"key"', $order),
        ))->fetchAll();

        $insert = $mysql->prepare(sprintf(
            'INSERT INTO `%s` (`%s`) VALUES (%s)',
            $table,
            implode('`, `', array_keys($columns)),
            implode(', ', array_fill(0, count($columns), '?')),
        ));

        foreach ($source as $row) {
            $insert->execute(array_values($row));
        }

        $copied = $mysql->query(sprintf('SELECT `%s` FROM `%s` ORDER BY %s', implode('`, `', array_keys($columns)), $table, $order))->fetchAll();

        if (count($copied) !== count($source)) {
            throw new RuntimeException("{$table}: в SQLite " . count($source) . ', в MySQL ' . count($copied));
        }

        foreach ($source as $i => $row) {
            if (normalized($row) !== normalized($copied[$i])) {
                throw new RuntimeException("{$table}: строка {$i} разошлась:\n" . var_export($row, true) . "\n" . var_export($copied[$i], true));
            }
        }

        printf("%-16s %6d строк, сверено\n", $table, count($source));
    }

    if ($dryRun) {
        $mysql->rollBack();
        echo "[DRY] всё сходится, транзакция откачена — в MySQL ничего не записано.\n";
        exit(0);
    }

    $mysql->commit();
    echo "Перенесено и сверено.\n";
} catch (Throwable $e) {
    if ($mysql->inTransaction()) {
        $mysql->rollBack();
    }

    fwrite(STDERR, 'ОШИБКА, откат: ' . $e->getMessage() . "\n");
    exit(1);
}
