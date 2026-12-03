<?php

declare(strict_types=1);

namespace Arab\Tests\Audio;

use Arab\Audio\FileImport;
use Arab\Dictionary\Categories;
use Arab\Dictionary\Entries;
use Arab\Dictionary\EntryForm;
use Arab\Tests\Support\Database;
use PDO;
use PHPUnit\Framework\TestCase;

final class FileImportTest extends TestCase
{
    private PDO $pdo;
    private string $dir;
    private int $entryId;

    protected function setUp(): void
    {
        $this->pdo = Database::migrated();
        $this->dir = sys_get_temp_dir() . '/arab-import-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->entryId = (new Entries($this->pdo, new Categories($this->pdo)))
            ->create('dimi', EntryForm::fromPost(['kind' => 'word', 'arabic' => 'كِتَاب', 'translation_ru' => 'книга']), 1000);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testFilesMoveIntoDatabaseOnce(): void
    {
        $recording = $this->recording('native/ab/one.mp3', "ID3\x00\xff\xfbrecording");
        $missing = $this->recording('native/ab/gone.mp3', null, 5);
        $wrongSize = $this->recording('native/ab/short.mp3', 'abc', 10);
        $this->tts('hash-1', 'tts/ha/hash-1.mp3', "\xff\xf3tts-bytes");
        $this->pdo->exec("INSERT INTO tts_cache (hash, text, model, path, bytes, created_at, last_used_at) VALUES ('hash-3', 'قَلَم', 'm', 'tts/ha/gone.mp3', 9, 1, 1)");

        $this->pdo->exec("INSERT INTO tts_cache (hash, text, model, audio, bytes, created_at, last_used_at) VALUES ('hash-2', 'قَلَم', 'm', 'new', 3, 1, 1)");

        $import = new FileImport($this->pdo, $this->dir);

        $dry = $import->run(true);
        self::assertSame(1, $dry['recording']['imported']);
        self::assertSame(1, $dry['tts_cache']['deleted']);
        self::assertSame(3, (int) $this->pdo->query('SELECT COUNT(*) FROM tts_cache')->fetchColumn());
        self::assertNull($this->audio('recording', 'id', $recording));

        $result = $import->run();
        self::assertSame(['imported' => 1, 'missing' => ['native/ab/gone.mp3'], 'mismatched' => ['native/ab/short.mp3 (3 ≠ 10)'], 'deleted' => 0], $result['recording']);
        self::assertSame(['imported' => 1, 'missing' => ['tts/ha/gone.mp3'], 'mismatched' => [], 'deleted' => 1], $result['tts_cache']);
        self::assertNull($this->audio('tts_cache', 'hash', 'hash-3'));
        self::assertSame(2, (int) $this->pdo->query('SELECT COUNT(*) FROM tts_cache')->fetchColumn());
        self::assertSame(3, (int) $this->pdo->query('SELECT COUNT(*) FROM recording')->fetchColumn());
        self::assertSame("ID3\x00\xff\xfbrecording", $this->audio('recording', 'id', $recording));
        self::assertSame("\xff\xf3tts-bytes", $this->audio('tts_cache', 'hash', 'hash-1'));
        self::assertSame('new', $this->audio('tts_cache', 'hash', 'hash-2'));
        self::assertNull($this->audio('recording', 'id', $missing));
        self::assertNull($this->audio('recording', 'id', $wrongSize));
        self::assertFileExists($this->dir . '/native/ab/one.mp3');

        $again = $import->run();
        self::assertSame(0, $again['recording']['imported']);
        self::assertSame(0, $again['tts_cache']['imported']);
        self::assertCount(1, $again['recording']['missing']);
        self::assertSame([], $again['tts_cache']['missing']);
    }

    private function recording(string $path, ?string $content, ?int $bytes = null): int
    {
        if ($content !== null) {
            $this->write($path, $content);
        }
        $this->pdo->prepare("INSERT INTO recording (entry_id, target, path, bytes, created_at) VALUES (?, 'arabic', ?, ?, 1)")
            ->execute([$this->entryId, $path, $bytes ?? strlen((string) $content)]);

        return (int) $this->pdo->lastInsertId();
    }

    private function tts(string $hash, string $path, string $content): void
    {
        $this->write($path, $content);
        $this->pdo->prepare("INSERT INTO tts_cache (hash, text, model, path, bytes, created_at, last_used_at) VALUES (?, 'كِتَاب', 'm', ?, ?, 1, 1)")
            ->execute([$hash, $path, strlen($content)]);
    }

    private function write(string $path, string $content): void
    {
        @mkdir(dirname($this->dir . '/' . $path), 0755, true);
        file_put_contents($this->dir . '/' . $path, $content);
    }

    private function audio(string $table, string $id, int|string $value): ?string
    {
        $st = $this->pdo->prepare("SELECT audio FROM {$table} WHERE {$id} = ?");
        $st->execute([$value]);
        $audio = $st->fetchColumn();

        return is_string($audio) ? $audio : null;
    }
}
