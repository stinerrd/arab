<?php

declare(strict_types=1);

namespace Arab\Tests;

use Arab\Audio\TtsCache;
use Arab\Migrator;
use Arab\Tests\Support\Database;
use PDO;
use PHPUnit\Framework\TestCase;

/** Миграция 006 (звук в базе, русский) на базе, где звук уже есть. */
final class AudioMigrationTest extends TestCase
{
    private const MIGRATION = '006_audio_blob.sql';

    public function testExistingRowsSurviveAndRussianFits(): void
    {
        $pdo = Database::fresh('arab_test_audio_migration');
        $migrator = new Migrator($pdo, dirname(__DIR__) . '/db/migrations');

        foreach ($migrator->pending() as $name) {
            if ($name >= self::MIGRATION) {
                break;
            }
            $migrator->apply($name, 1000);
        }

        $pdo->exec("INSERT INTO entry (created_by, kind, arabic, arabic_plain, translation_ru, search_text, created_at, updated_at)
                    VALUES ('stiner', 'word', 'كِتَاب', 'كتاب', 'книга', 'книга كتاب', 1, 1)");
        $entryId = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO recording (entry_id, target, source, path, bytes, created_at) VALUES ({$entryId}, 'arabic', 'учитель', 'native/ab/x.mp3', 100, 1)");
        $hash = TtsCache::key('m', 'كِتَاب', null);
        $pdo->exec("INSERT INTO tts_cache (hash, text, model, path, bytes, created_at, last_used_at) VALUES ('{$hash}', 'كِتَاب', 'm', 'tts/ab/x.mp3', 50, 1, 1)");
        $pdo->exec("INSERT INTO tts_failure (hash, text, reason, failed_at) VALUES ('f', 'قَلَم', 'x', 1)");

        $migrator->apply(self::MIGRATION, 2000);

        self::assertSame(
            ['target' => 'arabic', 'source' => 'учитель', 'path' => 'native/ab/x.mp3', 'bytes' => 100, 'audio' => null],
            $pdo->query('SELECT target, source, path, bytes, audio FROM recording')->fetch(PDO::FETCH_ASSOC),
        );
        self::assertSame(
            ['hash' => $hash, 'path' => 'tts/ab/x.mp3', 'lang' => 'ar', 'audio' => null],
            $pdo->query('SELECT hash, path, lang, audio FROM tts_cache')->fetch(PDO::FETCH_ASSOC),
        );
        self::assertSame('ar', $pdo->query('SELECT lang FROM tts_failure')->fetchColumn());

        $pdo->exec("INSERT INTO recording (entry_id, target, audio, bytes, created_at) VALUES ({$entryId}, 'translation', 'mp3', 3, 1)");
        $pdo->exec("INSERT INTO tts_cache (hash, text, lang, model, audio, bytes, created_at, last_used_at) VALUES ('r', 'книга', 'ru', 'm', 'mp3', 3, 1, 1)");
        $pdo->exec("INSERT INTO tts_failure (hash, text, lang, reason, failed_at) VALUES ('g', 'ручка', 'ru', 'x', 1)");

        $this->assertRejected($pdo, "INSERT INTO recording (entry_id, target, audio, bytes, created_at) VALUES ({$entryId}, 'note', 'mp3', 3, 1)");
        $this->assertRejected($pdo, "INSERT INTO tts_cache (hash, text, lang, model, audio, bytes, created_at, last_used_at) VALUES ('d', 'Buch', 'de', 'm', 'mp3', 3, 1, 1)");
        $this->assertRejected($pdo, "INSERT INTO tts_failure (hash, text, lang, reason, failed_at) VALUES ('h', 'Buch', 'de', 'x', 1)");
        $this->assertRejected($pdo, "INSERT INTO recording (entry_id, target, audio, bytes, created_at) VALUES ({$entryId}, 'arabic', 'mp3', 0, 1)");
    }

    private function assertRejected(PDO $pdo, string $sql): void
    {
        try {
            $pdo->exec($sql);
            self::fail('Ожидался отказ CHECK: ' . $sql);
        } catch (\PDOException $e) {
            self::assertStringContainsString('3819', $e->getMessage(), $sql);
        }
    }
}
