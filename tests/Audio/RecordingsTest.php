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
        $this->recordings = new Recordings($this->pdo, new Ffmpeg());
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

        $recording = $this->recordings->find($id);
        $audio = (string) $this->recordings->audio($id);
        $row = $this->pdo->query("SELECT path, bytes FROM recording WHERE id = {$id}")->fetch();

        self::assertArrayNotHasKey('audio', $recording);
        self::assertSame('audio/mpeg', (new \finfo(FILEINFO_MIME_TYPE))->buffer($audio));
        self::assertSame(['path' => null, 'bytes' => strlen($audio)], $row);
        self::assertSame([], glob($this->dir . '/native/*') ?: []);
        self::assertSame('учитель', $recording['source']);
        self::assertGreaterThan(1000, (int) $recording['duration_ms']);
    }

    public function testSilenceAtEdgesIsTrimmed(): void
    {
        $file = $this->dir . '/padded.wav';
        $this->ffmpeg(['-f', 'lavfi', '-i', 'anullsrc=r=44100:cl=mono', '-f', 'lavfi', '-i', 'sine=frequency=440:duration=1',
            '-filter_complex', '[0]atrim=0:1.5[a];[0]atrim=0:1.5[c];[a][1][c]concat=n=3:v=0:a=1', $file]);

        $id = $this->add($file);

        self::assertLessThan(2000, (int) $this->recordings->find($id)['duration_ms']);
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
        self::assertGreaterThan(1000, (int) $this->recordings->find($this->add($file))['duration_ms']);
    }

    public function testMissingEntryIsRejected(): void
    {
        $this->expectException(AudioException::class);
        $this->recordings->add(999999, 'arabic', null, $this->tone(1, 'wav'), null, null, 1000);
    }

    public function testVariantMustBelongToEntry(): void
    {
        $other = $this->entries->create('dimi', EntryForm::fromPost(['kind' => 'word', 'arabic' => 'قلم', 'translation_ru' => 'ручка']), 1000);
        $variants = new Variants($this->pdo, $this->entries);
        $variants->add($other, ['dialect_id' => '1', 'arabic' => 'قلم'], 1000);
        $variantId = (int) $this->pdo->query('SELECT id FROM entry_variant')->fetchColumn();

        $this->expectException(AudioException::class);
        $this->recordings->add($this->entryId, 'variant', $variantId, $this->tone(1, 'wav'), null, null, 1000);
    }

    public function testDeleteRemovesRow(): void
    {
        $id = $this->add($this->tone(1, 'wav'));

        self::assertSame($this->entryId, $this->recordings->delete($id));
        self::assertNull($this->recordings->delete($id));
        self::assertNull($this->recordings->audio($id));
    }

    public function testRowWithoutAudioIsNotPlayed(): void
    {
        $this->pdo->exec("INSERT INTO recording (entry_id, target, path, bytes, created_at) VALUES ({$this->entryId}, 'arabic', 'native/aa/old.mp3', 10, 1)");

        self::assertNull($this->recordings->audio((int) $this->pdo->lastInsertId()));
    }

    public function testRecordingWithoutAudioDoesNotShadowOrCountAsSound(): void
    {
        $this->pdo->exec("INSERT INTO recording (entry_id, target, path, bytes, created_at) VALUES ({$this->entryId}, 'arabic', 'native/aa/old.mp3', 10, 1)");
        $entries = new Entries($this->pdo, new Categories($this->pdo), 'm');
        $withoutAudio = static fn(): array => array_column($entries->search(\Arab\Dictionary\EntryFilter::fromQuery(['audio' => 'none']))['items'], 'id');

        self::assertSame([], $this->recordings->firstForEntries([$this->entryId]));
        self::assertSame([$this->entryId], $withoutAudio());
        self::assertSame(0, (new \Arab\Dictionary\Stats($this->pdo, 'm'))->summary(1000)['audio']['native']);
        self::assertSame(0, (int) $this->recordings->forEntry($this->entryId)[0]['has_audio']);

        $good = $this->add($this->tone(1, 'wav'));
        self::assertSame([$this->entryId => $good], $this->recordings->firstForEntries([$this->entryId]));
        self::assertSame([], $withoutAudio());
        self::assertSame(1, (new \Arab\Dictionary\Stats($this->pdo, 'm'))->summary(1000)['audio']['native']);
    }

    public function testUnknownTargetIsRejected(): void
    {
        $this->expectException(AudioException::class);
        $this->recordings->add($this->entryId, 'transliteration', null, $this->tone(1, 'wav'), null, null, 1000);
    }

    public function testTranslationRecordingIsSeparateFromWord(): void
    {
        $word = $this->add($this->tone(1, 'wav'));
        $translation = $this->recordings->add($this->entryId, 'translation', 5, $this->tone(1, 'wav'), 'Дуна', null, 1000);

        self::assertNull($this->recordings->find($translation)['variant_id']);
        self::assertSame([$this->entryId => $word], $this->recordings->firstForEntries([$this->entryId]));
        self::assertSame([$this->entryId => $translation], $this->recordings->firstForEntries([$this->entryId], 'translation'));
        self::assertNotNull($this->recordings->audio($translation));
    }

    public function testFirstRecordingPerEntryForList(): void
    {
        $first = $this->add($this->tone(1, 'wav'));
        $this->add($this->tone(1, 'wav'));
        $this->recordings->add($this->entryId, 'plural', null, $this->tone(1, 'wav'), null, null, 1000);

        self::assertSame([$this->entryId => $first], $this->recordings->firstForEntries([$this->entryId]));
        self::assertSame(['учитель'], $this->recordings->sources());
    }

    private function add(string $file): int
    {
        return $this->recordings->add($this->entryId, 'arabic', null, $file, 'учитель', null, 1000);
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
