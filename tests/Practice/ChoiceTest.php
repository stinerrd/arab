<?php

declare(strict_types=1);

namespace Arab\Tests\Practice;

use Arab\Dictionary\Categories;
use Arab\Dictionary\Entries;
use Arab\Dictionary\EntryForm;
use Arab\Practice\Choice;
use Arab\Tests\Support\Database;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class ChoiceTest extends TestCase
{
    private static function entry(int $id, string $plain, string $ru, string $kind = 'word', ?string $pos = null): array
    {
        return ['id' => $id, 'kind' => $kind, 'arabic_plain' => $plain, 'translation_ru' => $ru, 'part_of_speech' => $pos];
    }

    /** @return list<array<string, mixed>> */
    private static function words(int $count, int $from = 1): array
    {
        $pool = [];
        for ($i = $from; $i < $from + $count; $i++) {
            $pool[] = self::entry($i, 'w' . $i, 'слово ' . $i);
        }

        return $pool;
    }

    private static function random(int $seed): Randomizer
    {
        return new Randomizer(new Mt19937($seed));
    }

    public function testFiveDistinctOptionsWithTarget(): void
    {
        for ($seed = 0; $seed < 50; $seed++) {
            $q = Choice::build(self::words(12), [], self::random($seed));

            self::assertNotNull($q);
            self::assertCount(Choice::OPTIONS, $q['options']);
            self::assertCount(Choice::OPTIONS, array_unique($q['options']));
            self::assertContains($q['target'], $q['options']);
        }
    }

    public function testTooSmallDictionaryGivesNothing(): void
    {
        self::assertNull(Choice::build(self::words(4), [], self::random(1)));
        self::assertNull(Choice::build([], [], self::random(1)));
    }

    public function testHomographsAndSynonymsAreNeverWrongOptions(): void
    {
        // كَتَبَ «писал» и كُتُب «книги» — одна форма без огласовок; два «лука» — один перевод.
        $pool = [
            self::entry(1, 'كتب', 'писал'),
            self::entry(2, 'كتب', 'книги'),
            self::entry(3, 'بصل', 'лук'),
            self::entry(4, 'قوس', 'Лук '),
            ...self::words(4, 10),
        ];

        for ($seed = 0; $seed < 200; $seed++) {
            $q = Choice::build($pool, [], self::random($seed));
            self::assertNotNull($q);
            $chosen = array_values(array_filter($pool, static fn(array $e): bool => in_array($e['id'], $q['options'], true)));

            self::assertCount(Choice::OPTIONS, array_unique(array_column($chosen, 'arabic_plain')), "seed {$seed}");
            self::assertCount(Choice::OPTIONS, array_unique(array_map([Choice::class, 'translationKey'], array_column($chosen, 'translation_ru'))), "seed {$seed}");
        }
    }

    public function testOnlyDuplicatesLeftIsNotEnough(): void
    {
        $pool = [
            self::entry(1, 'كتب', 'писал'),
            self::entry(2, 'كتب', 'книги'),
            self::entry(3, 'بصل', 'лук'),
            self::entry(4, 'قوس', 'лук'),
            self::entry(5, 'w5', 'слово'),
            self::entry(6, 'w6', 'другое'),
        ];

        self::assertNull(Choice::build($pool, [], self::random(3)));
    }

    public function testRecentTargetsAreNotRepeated(): void
    {
        $recent = [1, 2, 3, 4, 5];

        for ($seed = 0; $seed < 100; $seed++) {
            $q = Choice::build(self::words(12), $recent, self::random($seed));
            self::assertNotContains($q['target'], $recent, "seed {$seed}");
        }
    }

    public function testSmallDictionaryStillAsksWhenAllAreRecent(): void
    {
        $q = Choice::build(self::words(5), [1, 2, 3, 4, 5], self::random(7));

        self::assertNotNull($q);
        self::assertSame(1, $q['target'], 'самый давний из загаданных');
    }

    public function testSameKindAndPartOfSpeechAreCloserDistractors(): void
    {
        $pool = [];
        for ($i = 1; $i <= 5; $i++) {
            $pool[] = self::entry($i, 'n' . $i, 'сущ ' . $i, 'word', 'noun');
        }
        for ($i = 6; $i <= 10; $i++) {
            $pool[] = self::entry($i, 'v' . $i, 'гл ' . $i, 'word', 'verb');
        }
        for ($i = 11; $i <= 20; $i++) {
            $pool[] = self::entry($i, 'p' . $i, 'фраза ' . $i, 'phrase');
        }

        for ($seed = 0; $seed < 100; $seed++) {
            $q = Choice::build($pool, [], self::random($seed));
            $byId = array_column($pool, null, 'id');
            $target = $byId[$q['target']];
            foreach ($q['options'] as $id) {
                self::assertSame($target['kind'], $byId[$id]['kind'], "seed {$seed}");
                self::assertSame($target['part_of_speech'], $byId[$id]['part_of_speech'], "seed {$seed}");
            }
        }
    }

    public function testPoolAndFindManyCoverAllAuthors(): void
    {
        $pdo = Database::migrated();
        $entries = new Entries($pdo, new Categories($pdo));
        $a = $entries->create('dimi', EntryForm::fromPost(['kind' => 'word', 'arabic' => 'كِتَاب', 'translation_ru' => 'книга']), 1000);
        $b = $entries->create('dimi', EntryForm::fromPost(['kind' => 'word', 'arabic' => 'قَلَم', 'translation_ru' => 'ручка']), 1000);
        $c = $entries->create('douna', EntryForm::fromPost(['kind' => 'word', 'arabic' => 'بَيْت', 'translation_ru' => 'дом']), 1000);

        self::assertSame([$a, $b, $c], array_column($entries->practicePool(), 'id'));
        self::assertSame('كتاب', $entries->practicePool()[0]['arabic_plain']);
        self::assertSame([$b, $c, $a], array_column($entries->findMany([$b, $c, 999999, $a]), 'id'));
        self::assertSame([], $entries->findMany([]));
    }

    public function testTranslationKeyIgnoresCaseSpacesAndYo(): void
    {
        self::assertSame(Choice::translationKey('теплый'), Choice::translationKey(' Тёплый '));
    }
}
