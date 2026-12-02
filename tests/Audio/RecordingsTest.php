<?php

declare(strict_types=1);

namespace Arab\Tests\Audio;

use Arab\Audio\AudioException;
use Arab\Audio\Ffmpeg;
use Arab\Audio\Recordings;
use Arab\Dictionary\Categories;
use Arab\Dictionary\Entries;
use Arab\Dictionary\EntryForm;
use Arab\Dictionary\Variants;
use Arab\Tests\Support\Database;
use PDO;
use PHPUnit\Framework\TestCase;

final class RecordingsTest extends TestCase
{
    private PDO $pdo;
    private string $dir;
    private Recordings $recordings;
    private Entries $entries;
    private int $entryId;

    protected function setUp(): void
    {
        exec('command -v ffmpeg', $out, $code);
        if ($code !== 0) {
            self::markTestSkipped('нет ffmpeg — тест идёт в контейнере arab-php');
        }

        $this->pdo = Database::migrated();
        $this->dir = sys_get_temp_dir() . '/arab-audio-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->recordings = new Recordings($this->pdo, $this->dir, new Ffmpeg());
        $this->entries = new Entries($this->pdo, new Categories($this->pdo));
        $this->entryId = $this->entries->create('dimi', EntryForm::fromPost([
            'kind' => 'word', 'arabic' => 'كِتَاب', 'translation_ru' => 'книга', 'plural' => 'كُتُب',
        ]), 1000);
    }

    protected function tearDown(): void
    {
        if (isset($this->dir)) {
            exec('rm -rf ' . escapeshellarg($this->dir));
        }
    }

    public function testUploadIsConvertedToMp3(): void
    {
        $id = $this->add($this->tone(2, 'm4a'));

        $recording = $this->recordings->find('dimi', $id);
        $file = $this->recordings->absolutePath($recording);

        self::assertMatchesRegularExpression('#^native/[0-9a-f]{2}/[0-9a-f]{32}\.mp3$#', $recording['path']);
        self::assertFileExists($file);
        self::assertStringStartsWith('audio/mpeg', (string) mime_content_type($file));
        self::assertSame('учитель', $recording['source']);
        self::assertGreaterThan(1000, (int) $recording['duration_ms']);
    }

    public function testSilenceAtEdgesIsTrimmed(): void
    {
        $file = $this->dir . '/padded.wav';
        $this->ffmpeg(['-f', 'lavfi', '-i', 'anullsrc=r=44100:cl=mono', '-f', 'lavfi', '-i', 'sine=frequency=440:duration=1',
            '-filter_complex', '[0]atrim=0:1.5[a];[0]atrim=0:1.5[c];[a][1][c]concat=n=3:v=0:a=1', $file]);

        $id = $this->add($file);

        self::assertLessThan(2000, (int) $this->recordings->find('dimi', $id)['duration_ms']);
    }

    public function testTextFileIsRejected(): void
    {
        $file = $this->dir . '/fake.mp3';
        file_put_contents($file, 'это не звук');

        $this->expectException(AudioException::class);
        $this->add($file);
    }

    public function testTooLongRecordingIsRejected(): void
    {
        $this->expectException(AudioException::class);
        $this->add($this->tone(Ffmpeg::MAX_SECONDS + 2, 'mp3'));
    }

    public function testWebmWithoutDurationHeaderIsAccepted(): void
    {
        $file = $this->dir . '/live.webm';
        $this->ffmpeg(['-f', 'lavfi', '-i', 'sine=frequency=440:duration=2', '-c:a', 'libopus', '-f', 'webm', 'pipe:1', '>', $file]);

        self::assertNull((new Ffmpeg())->probeDurationMs($file));
        self::assertGreaterThan(1000, (int) $this->recordings->find('dimi', $this->add($file))['duration_ms']);
    }

    public function testForeignEntryIsRejected(): void
    {
        $this->expectException(AudioException::class);
        $this->recordings->add('other', $this->entryId, 'arabic', null, $this->tone(1, 'wav'), null, null, 1000);
    }

    public function testVariantMustBelongToEntry(): void
    {
        $other = $this->entries->create('dimi', EntryForm::fromPost(['kind' => 'word', 'arabic' => 'قلم', 'translation_ru' => 'ручка']), 1000);
        $variants = new Variants($this->pdo, $this->entries);
        $variants->add('dimi', $other, ['dialect_id' => '1', 'arabic' => 'قلم'], 1000);
        $variantId = (int) $this->pdo->query('SELECT id FROM entry_variant')->fetchColumn();

        $this->expectException(AudioException::class);
        $this->recordings->add('dimi', $this->entryId, 'variant', $variantId, $this->tone(1, 'wav'), null, null, 1000);
    }

    public function testDeleteRemovesFile(): void
    {
        $id = $this->add($this->tone(1, 'wav'));
        $file = $this->recordings->absolutePath($this->recordings->find('dimi', $id));

        self::assertNull($this->recordings->delete('other', $id));
        self::assertSame($this->entryId, $this->recordings->delete('dimi', $id));
        self::assertFileDoesNotExist($file);
    }

    public function testGarbageAfterEntryDeleteIsCollected(): void
    {
        $id = $this->add($this->tone(1, 'wav'));
        $file = $this->recordings->absolutePath($this->recordings->find('dimi', $id));
        $this->entries->delete('dimi', $this->entryId);
        touch($file, 1000);

        self::assertSame(1, $this->recordings->collectGarbage(time(), true));
        self::assertFileExists($file);
        self::assertSame(1, $this->recordings->collectGarbage(time()));
        self::assertFileDoesNotExist($file);
    }

    public function testFreshUnknownFileIsKept(): void
    {
        $this->add($this->tone(1, 'wav'));
        mkdir($this->dir . '/native/zz', 0755, true);
        file_put_contents($this->dir . '/native/zz/' . str_repeat('a', 32) . '.mp3', 'x');

        self::assertSame(0, $this->recordings->collectGarbage(time()));
    }

    public function testFirstRecordingPerEntryForList(): void
    {
        $first = $this->add($this->tone(1, 'wav'));
        $this->add($this->tone(1, 'wav'));
        $this->recordings->add('dimi', $this->entryId, 'plural', null, $this->tone(1, 'wav'), null, null, 1000);

        self::assertSame([$this->entryId => $first], $this->recordings->firstForEntries([$this->entryId]));
        self::assertSame(['учитель'], $this->recordings->sources('dimi'));
    }

    private function add(string $file): int
    {
        return $this->recordings->add('dimi', $this->entryId, 'arabic', null, $file, 'учитель', null, 1000);
    }

    private function tone(int $seconds, string $ext): string
    {
        $file = $this->dir . '/tone-' . bin2hex(random_bytes(3)) . '.' . $ext;
        $this->ffmpeg(['-f', 'lavfi', '-i', "sine=frequency=440:duration={$seconds}", $file]);

        return $file;
    }

    /** @param list<string> $args */
    private function ffmpeg(array $args): void
    {
        $command = implode(' ', array_map(static fn(string $a): string => $a === '>' ? '>' : escapeshellarg($a), ['ffmpeg', '-hide_banner', '-loglevel', 'error', '-y', ...$args]));
        exec($command, $out, $code);
        self::assertSame(0, $code, 'ffmpeg не сгенерировал тестовый звук');
    }
}
