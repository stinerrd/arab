<?php

declare(strict_types=1);

namespace Arab\Audio;

use PDO;

/**
 * Перенос звука из файлов (audio/native, audio/tts в ARAB_DATA_DIR) в базу:
 * строки recording и tts_cache с path и без audio получают содержимое файла.
 * Размер файла должен совпасть с bytes, иначе строка пропускается. Сами
 * файлы и path не трогаются — их убирают отдельно, когда перенос проверен.
 *
 * Строка синтеза без файла или с файлом не того размера удаляется: это кэш,
 * ночной tts-prefill озвучит текст заново, а строка без звука считалась бы
 * «звук есть» навсегда. Запись носителя не восстановить — она только
 * попадает в отчёт.
 * Повторный запуск ничего не делает: перенесённые строки уже с audio.
 */
final class FileImport
{
    private const TABLES = ['recording' => 'id', 'tts_cache' => 'hash'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $audioDir,
    ) {
    }

    /**
     * @return array<string, array{imported: int, missing: list<string>, mismatched: list<string>, deleted: int}>
     *     по таблицам; missing — файла нет, mismatched — размер не совпал с
     *     bytes, deleted — сколько таких строк удалено (только tts_cache)
     */
    public function run(bool $dryRun = false): array
    {
        $result = [];

        foreach (self::TABLES as $table => $id) {
            $result[$table] = ['imported' => 0, 'missing' => [], 'mismatched' => [], 'deleted' => 0];
            $rows = $this->pdo->query(
                "SELECT {$id} AS id, path, bytes FROM {$table} WHERE audio IS NULL AND path IS NOT NULL ORDER BY {$id}"
            )->fetchAll();
            $update = $this->pdo->prepare("UPDATE {$table} SET audio = ? WHERE {$id} = ? AND audio IS NULL");
            $delete = $this->pdo->prepare("DELETE FROM {$table} WHERE {$id} = ? AND audio IS NULL");

            foreach ($rows as $row) {
                $file = $this->audioDir . '/' . $row['path'];

                $problem = match (true) {
                    !is_file($file) => 'missing',
                    filesize($file) !== (int) $row['bytes'] => 'mismatched',
                    default => null,
                };

                if ($problem !== null) {
                    $result[$table][$problem][] = $problem === 'missing'
                        ? (string) $row['path']
                        : $row['path'] . ' (' . filesize($file) . ' ≠ ' . $row['bytes'] . ')';

                    if ($table === 'tts_cache') {
                        if (!$dryRun) {
                            $delete->execute([$row['id']]);
                        }
                        $result[$table]['deleted']++;
                    }
                    continue;
                }

                if (!$dryRun) {
                    $update->bindValue(1, (string) file_get_contents($file), PDO::PARAM_LOB);
                    $update->bindValue(2, $row['id']);
                    $update->execute();
                }
                $result[$table]['imported']++;
            }
        }

        return $result;
    }
}
