<?php

declare(strict_types=1);

namespace Arab\Tests\Dictionary;

use Arab\Dictionary\Categories;
use Arab\Dictionary\Entries;
use Arab\Dictionary\EntryFilter;
use Arab\Dictionary\EntryForm;
use Arab\Dictionary\Stats;
use Arab\Tests\Support\Database;
use PDO;
use PHPUnit\Framework\TestCase;

final class StatsTest extends TestCase
{
    private PDO $pdo;
    private Entries $entries;

    protected function setUp(): void
    {
        $this->pdo = Database::migrated();
        $this->entries = new Entries($this->pdo, new Categories($this->pdo), 'tts-a');
    }

    private function add(string $arabic, string $ru, array $extra = [], int $at = 1000, string $author = 'dimi'): int
    {
        return $this->entries->create($author, EntryForm::fromPost(['kind' => 'word', 'arabic' => $arabic, 'translation_ru' => $ru] + $extra), $at);
    }

    private function cacheTts(string $text, string $model, ?string $style = null): void
    {
        $this->pdo->prepare("INSERT INTO tts_cache (hash, text, style, model, path, bytes, created_at, last_used_at) VALUES (?, ?, ?, ?, ?, 1, 1, 1)")
            ->execute([hash('sha256', $model . $text . $style), $text, $style, $model, 'tts/' . bin2hex(random_bytes(4))]);
    }

    private function record(int $entryId, string $target = 'arabic'): void
    {
        $this->pdo->prepare("INSERT INTO recording (entry_id, target, path, bytes, created_at) VALUES (?, ?, ?, 1, 1)")
            ->execute([$entryId, $target, 'native/' . bin2hex(random_bytes(4))]);
    }

    public function testSummaryCountsKindsPartsOfSpeechAndAudio(): void
    {
        $book = $this->add('كِتَاب', 'книга', ['part_of_speech' => 'noun', 'plural' => 'كُتُب']);
        $pen = $this->add('قَلَم', 'ручка', ['part_of_speech' => 'noun']);
        $wrote = $this->add('كتب', 'писал', ['part_of_speech' => 'verb'], 1000 + 20 * 86400);
        $this->entries->create('dimi', EntryForm::fromPost(['kind' => 'phrase', 'arabic' => 'مَرْحَبًا بِكَ', 'translation_ru' => 'добро пожаловать']), 1000);
        $this->add('بَيْت', 'дом', ['part_of_speech' => 'noun'], 1000, 'douna'); // словарь общий — считается

        $this->record($book);
        $this->record($wrote, 'plural');             // запись мн. числа — не звук слова
        $this->cacheTts('قَلَم', 'tts-a');
        $this->cacheTts('كتب', 'tts-b');              // другая модель — кнопка её не играет
        $this->cacheTts('مَرْحَبًا بِكَ', 'tts-a', 'egy'); // диалектный стиль — не звук слова
        $this->pdo->exec("INSERT INTO tts_failure (hash, text, reason, failed_at) VALUES ('k', 'كتب', 'x', 1)");

        $s = (new Stats($this->pdo, 'tts-a'))->summary(1000 + 21 * 86400);

        self::assertSame(5, $s['total']);
        self::assertSame(4, $s['words']);
        self::assertSame(1, $s['phrases']);
        self::assertSame(['noun' => 3, 'verb' => 1, EntryFilter::POS_NONE => 1], $s['partsOfSpeech']);
        self::assertSame(1, $s['withoutHarakat']);
        self::assertSame(1, $s['lastWeek']);
        self::assertSame(['native' => 1, 'synthesized' => 1, 'missing' => 3, 'failed' => 1], $s['audio']);
    }

    public function testFilterByPartOfSpeechAndWithoutAudio(): void
    {
        $book = $this->add('كِتَاب', 'книга', ['part_of_speech' => 'noun']);
        $this->add('قَلَم', 'ручка', ['part_of_speech' => 'noun']);
        $this->add('كتب', 'писал');
        $this->cacheTts('قَلَم', 'tts-a');
        $this->cacheTts('كتب', 'tts-b');

        $ids = fn(array $get): array => array_column($this->entries->search(EntryFilter::fromQuery($get))['items'], 'arabic');

        self::assertEqualsCanonicalizing(['كِتَاب', 'قَلَم'], $ids(['pos' => 'noun']));
        self::assertSame(['كتب'], $ids(['pos' => 'none']));
        self::assertEqualsCanonicalizing(['كِتَاب', 'كتب'], $ids(['audio' => 'none']));
        self::assertSame(['كِتَاب'], $ids(['audio' => 'none', 'pos' => 'noun']));

        $this->record($book);
        self::assertSame(['كتب'], $ids(['audio' => 'none']));

        self::assertNull(EntryFilter::fromQuery(['pos' => 'drop table'])->partOfSpeech);
        self::assertSame(['pos' => 'noun', 'audio' => 'none'], EntryFilter::fromQuery(['pos' => 'noun', 'audio' => 'none'])->params());
    }
}
