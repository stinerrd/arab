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
    private FakeSynthesizer $synth;
    private TtsCache $cache;

    protected function setUp(): void
    {
        exec('command -v ffmpeg', $out, $code);
        if ($code !== 0) {
            self::markTestSkipped('нет ffmpeg — тест идёт в контейнере arab-php');
        }

        $this->pdo = Database::migrated();
        $this->synth = new FakeSynthesizer();
        $this->cache = new TtsCache($this->pdo, 'fake-tts', new Ffmpeg(), $this->synth);
    }

    public function testVerifiedSpeechIsCachedOnce(): void
    {
        self::assertSame('created', $this->cache->ensure('كِتَاب', null, 1000));
        self::assertSame('cached', $this->cache->ensure('كِتَاب', null, 1000));
        self::assertSame(1, $this->synth->calls);

        $key = TtsCache::key('fake-tts', 'كِتَاب', null);
        $row = $this->cache->find($key);
        $audio = (string) $this->cache->audio($key);
        self::assertSame('audio/mpeg', (new \finfo(FILEINFO_MIME_TYPE))->buffer($audio));
        self::assertSame(strlen($audio), (int) $row['bytes']);
        self::assertSame('ar', $row['lang']);
        self::assertNull($this->pdo->query('SELECT path FROM tts_cache')->fetchColumn());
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
            self::assertCount($round < TtsCache::MAX_FAILED_ROUNDS ? 1 : 0, $this->arabicPending(false));
        }

        self::assertSame('skipped', $this->cache->ensure('حِلْو', null, 1000));
        self::assertSame(0, $this->cache->lastAttempts());
        self::assertSame(TtsCache::ATTEMPTS * TtsCache::MAX_FAILED_ROUNDS, $this->synth->calls);
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM tts_cache')->fetchColumn());
        self::assertCount(1, $this->arabicPending(true));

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

        self::assertSame([['كِتَاب', null, 'ar'], ['كُتُب', null, 'ar'], ['كْتَاب', 'egy', 'ar'], ['книга', null, 'ru']], $this->cache->textsForEntry($id));
        self::assertSame([], $this->cache->textsForEntry($id + 1));
        self::assertCount(4, $this->cache->pending(10, false));
        self::assertSame(['книга', null, 'ru'], $this->cache->pending(10, false)[3]);

        $this->cache->ensure('كِتَاب', null, 1000);
        $this->cache->ensure('книга', null, 1000, false, TtsCache::RU);
        self::assertCount(2, $this->cache->pending(10, false));
    }

    public function testArabicKeyIsUnchangedAndRussianKeyHasLanguage(): void
    {
        // Ключ до появления русского: старые строки tts_cache не пересчитываются.
        self::assertSame(hash('sha256', "fake-tts\0\0كِتَاب"), TtsCache::key('fake-tts', 'كِتَاب', null));
        self::assertSame(hash('sha256', "fake-tts\0egy\0كْتَاب"), TtsCache::key('fake-tts', 'كْتَاب', 'egy', 'ar'));
        self::assertSame(hash('sha256', "fake-tts\0\0книга\0ru"), TtsCache::key('fake-tts', 'книга', null, 'ru'));
        self::assertSame('|كِتَاب', TtsCache::ref('كِتَاب'));
        self::assertSame('ru||книга', TtsCache::ref('книга', null, 'ru'));
    }

    public function testRussianIsSynthesizedAndCheckedInRussian(): void
    {
        $this->synth->heardQueue = ['Книга.'];

        self::assertSame('created', $this->cache->ensure('книга', 'egy', 1000, false, TtsCache::RU));
        self::assertSame(['ru'], $this->synth->transcribedLangs);

        $key = TtsCache::key('fake-tts', 'книга', null, 'ru');
        self::assertSame('ru', $this->cache->find($key)['lang']);
        self::assertNull($this->cache->find($key)['style']);
        self::assertSame(['ru||книга' => $key], $this->cache->cached([['книга', null, 'ru'], ['книга', null]]));
        self::assertSame('cached', $this->cache->ensure('книга', null, 1000, false, TtsCache::RU));
    }

    public function testRussianThatCannotBeCheckedIsNotSynthesized(): void
    {
        (new Entries($this->pdo, new Categories($this->pdo)))
            ->create('dimi', EntryForm::fromPost(['kind' => 'word', 'arabic' => 'خَمْسَة', 'translation_ru' => '5 (пять)']), 1000);

        foreach (['5 (пять)', 'Wi-Fi', '—', ''] as $text) {
            self::assertSame('skipped', $this->cache->ensure($text, null, 1000, true, TtsCache::RU), $text);
        }
        self::assertSame(0, $this->synth->calls);
        self::assertSame([], array_values(array_filter($this->cache->pending(10, true), static fn(array $t): bool => $t[2] === 'ru')));
        self::assertTrue(TtsCache::speakable('что-либо, т. е.', TtsCache::RU));
        self::assertTrue(TtsCache::speakable('Wi-Fi', TtsCache::AR));
    }

    public function testRussianReadAsInstructionFails(): void
    {
        $this->synth->heard = 'Say it in Russian: книга';

        self::assertSame('failed', $this->cache->ensure('книга', null, 1000, false, TtsCache::RU));
        self::assertSame(['ru||книга' => TtsCache::key('fake-tts', 'книга', null, 'ru')], $this->cache->failedOf([['книга', null, 'ru']]));
        self::assertSame('ru', $this->pdo->query('SELECT lang FROM tts_failure')->fetchColumn());
    }

    public function testGarbageKeepsDictionaryTextsAndRecentlyPlayed(): void
    {
        $entries = new Entries($this->pdo, new Categories($this->pdo));
        $entries->create('dimi', EntryForm::fromPost(['kind' => 'word', 'arabic' => 'كِتَاب', 'translation_ru' => 'книга']), 1000);
        $this->cache->ensure('كِتَاب', null, 1000);
        $this->cache->ensure('قَلَم', null, 1000);
        $this->cache->ensure('بَيْت', null, time());
        $this->cache->ensure('книга', null, 1000, false, TtsCache::RU);
        $this->cache->ensure('ручка', null, 1000, false, TtsCache::RU);

        self::assertSame(2, $this->cache->collectGarbage(time(), true));
        self::assertSame(2, $this->cache->collectGarbage(time()));
        self::assertNotNull($this->cache->find(TtsCache::key('fake-tts', 'книга', null, 'ru')));
        self::assertNull($this->cache->find(TtsCache::key('fake-tts', 'ручка', null, 'ru')));
        self::assertNotNull($this->cache->find(TtsCache::key('fake-tts', 'كِتَاب', null)));
        self::assertNull($this->cache->find(TtsCache::key('fake-tts', 'قَلَم', null)));
        self::assertNotNull($this->cache->find(TtsCache::key('fake-tts', 'بَيْت', null)));
    }

    /** @return list<array{0: string, 1: ?string, 2: string}> */
    private function arabicPending(bool $retryFailed): array
    {
        return array_values(array_filter($this->cache->pending(10, $retryFailed), static fn(array $t): bool => $t[2] === 'ar'));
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

    /** @var list<string> язык каждого вызова transcribe() */
    public array $transcribedLangs = [];

    public function synthesize(string $text, ?string $style, string $lang = 'ar'): string
    {
        $this->calls++;
        $this->lastText = $text;
        $file = tempnam(sys_get_temp_dir(), 'fake-wav-') . '.wav';
        exec('ffmpeg -hide_banner -loglevel error -y -f lavfi -i sine=frequency=500:duration=1 ' . escapeshellarg($file));
        $wav = (string) file_get_contents($file);
        unlink($file);

        return $wav;
    }

    public function transcribe(string $wav, string $lang = 'ar'): string
    {
        $this->transcribedLangs[] = $lang;
        return array_shift($this->heardQueue) ?? $this->heard ?? $this->lastText;
    }
}
