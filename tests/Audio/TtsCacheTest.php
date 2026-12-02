<?php

declare(strict_types=1);

namespace Arab\Tests\Audio;

use Arab\Audio\Ffmpeg;
use Arab\Audio\Synthesizer;
use Arab\Audio\TtsCache;
use Arab\Dictionary\Categories;
use Arab\Dictionary\Entries;
use Arab\Dictionary\EntryForm;
use Arab\Tests\Support\Database;
use PDO;
use PHPUnit\Framework\TestCase;

final class TtsCacheTest extends TestCase
{
    private PDO $pdo;
    private string $dir;
    private FakeSynthesizer $synth;
    private TtsCache $cache;

    protected function setUp(): void
    {
        exec('command -v ffmpeg', $out, $code);
        if ($code !== 0) {
            self::markTestSkipped('нет ffmpeg — тест идёт в контейнере arab-php');
        }

        $this->pdo = Database::migrated();
        $this->dir = sys_get_temp_dir() . '/arab-tts-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->synth = new FakeSynthesizer();
        $this->cache = new TtsCache($this->pdo, $this->dir, 'fake-tts', new Ffmpeg(), $this->synth);
    }

    protected function tearDown(): void
    {
        if (isset($this->dir)) {
            exec('rm -rf ' . escapeshellarg($this->dir));
        }
    }

    public function testVerifiedSpeechIsCachedOnce(): void
    {
        self::assertSame('created', $this->cache->ensure('كِتَاب', null, 1000));
        self::assertSame('cached', $this->cache->ensure('كِتَاب', null, 1000));
        self::assertSame(1, $this->synth->calls);

        $key = TtsCache::key('fake-tts', 'كِتَاب', null);
        $row = $this->cache->find($key);
        self::assertFileExists($this->cache->absolutePath($row));
        self::assertSame(['|كِتَاب' => $key], $this->cache->cached([['كِتَاب', null], ['قلم', null]]));
    }

    public function testDifferentVowelsAreDifferentSound(): void
    {
        $this->cache->ensure('كَتَبَ', null, 1000);
        $this->cache->ensure('كُتُب', null, 1000);

        self::assertSame(2, $this->synth->calls);
    }

    public function testMismatchIsRetriedWithinOneCall(): void
    {
        $this->synth->heardQueue = ['أَهْلًا', 'أَهْلًا'];

        self::assertSame('created', $this->cache->ensure('حِلْو', null, 1000));
        self::assertSame(3, $this->synth->calls);
        self::assertSame(3, $this->cache->lastAttempts());
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM tts_failure')->fetchColumn());
    }

    public function testMismatchIsNotSavedAndGivenUpAfterMaxRounds(): void
    {
        (new Entries($this->pdo, new Categories($this->pdo)))
            ->create('dimi', EntryForm::fromPost(['kind' => 'word', 'arabic' => 'حِلْو', 'translation_ru' => 'сладкий']), 1000);
        $this->synth->heard = 'أَهْلًا';

        for ($round = 1; $round <= TtsCache::MAX_FAILED_ROUNDS; $round++) {
            self::assertSame('failed', $this->cache->ensure('حِلْو', null, 1000));
            self::assertSame(TtsCache::ATTEMPTS, $this->cache->lastAttempts());
            self::assertSame(['|حِلْو' => TtsCache::key('fake-tts', 'حِلْو', null)], $this->cache->failedOf([['حِلْو', null]]));
            self::assertCount($round < TtsCache::MAX_FAILED_ROUNDS ? 1 : 0, $this->cache->pending(10, false));
        }

        self::assertSame('skipped', $this->cache->ensure('حِلْو', null, 1000));
        self::assertSame(0, $this->cache->lastAttempts());
        self::assertSame(TtsCache::ATTEMPTS * TtsCache::MAX_FAILED_ROUNDS, $this->synth->calls);
        self::assertSame([], glob($this->dir . '/tts/*/*.mp3') ?: []);
        self::assertCount(1, $this->cache->pending(10, true));

        $this->synth->heard = null;
        self::assertSame('created', $this->cache->ensure('حِلْو', null, 1000, true));
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM tts_failure')->fetchColumn());
        self::assertSame([], $this->cache->failedOf([['حِلْو', null]]));
    }

    public function testTextsOfEntryAndPending(): void
    {
        $entries = new Entries($this->pdo, new Categories($this->pdo));
        $id = $entries->create('dimi', EntryForm::fromPost(['kind' => 'word', 'arabic' => 'كِتَاب', 'translation_ru' => 'книга', 'plural' => 'كُتُب']), 1000);
        $this->pdo->exec("INSERT INTO entry_variant (entry_id, dialect_id, arabic, arabic_plain, created_at, updated_at)
                          SELECT {$id}, id, 'كْتَاب', 'كتاب', 1, 1 FROM dialect WHERE code = 'egy'");

        self::assertSame([['كِتَاب', null], ['كُتُب', null], ['كْتَاب', 'egy']], $this->cache->textsForEntry('dimi', $id));
        self::assertSame([], $this->cache->textsForEntry('other', $id));
        self::assertCount(3, $this->cache->pending(10, false));

        $this->cache->ensure('كِتَاب', null, 1000);
        self::assertCount(2, $this->cache->pending(10, false));
    }

    public function testGarbageKeepsDictionaryTextsAndRecentlyPlayed(): void
    {
        $entries = new Entries($this->pdo, new Categories($this->pdo));
        $entries->create('dimi', EntryForm::fromPost(['kind' => 'word', 'arabic' => 'كِتَاب', 'translation_ru' => 'книга']), 1000);
        $this->cache->ensure('كِتَاب', null, 1000);
        $this->cache->ensure('قَلَم', null, 1000);
        $this->cache->ensure('بَيْت', null, time());

        self::assertSame(1, $this->cache->collectGarbage(time()));
        self::assertNotNull($this->cache->find(TtsCache::key('fake-tts', 'كِتَاب', null)));
        self::assertNull($this->cache->find(TtsCache::key('fake-tts', 'قَلَم', null)));
        self::assertNotNull($this->cache->find(TtsCache::key('fake-tts', 'بَيْت', null)));
    }
}

final class FakeSynthesizer implements Synthesizer
{
    public int $calls = 0;
    public ?string $heard = null;
    /** @var list<string> что «услышать» на ближайших вызовах, потом — $heard */
    public array $heardQueue = [];
    private string $lastText = '';

    public function model(): string
    {
        return 'fake-tts';
    }

    public function synthesize(string $text, ?string $style): string
    {
        $this->calls++;
        $this->lastText = $text;
        $file = tempnam(sys_get_temp_dir(), 'fake-wav-') . '.wav';
        exec('ffmpeg -hide_banner -loglevel error -y -f lavfi -i sine=frequency=500:duration=1 ' . escapeshellarg($file));
        $wav = (string) file_get_contents($file);
        unlink($file);

        return $wav;
    }

    public function transcribe(string $wav): string
    {
        return array_shift($this->heardQueue) ?? $this->heard ?? $this->lastText;
    }
}
