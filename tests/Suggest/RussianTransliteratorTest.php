<?php

declare(strict_types=1);

namespace Arab\Tests\Suggest;

use Arab\Dictionary\Categories;
use Arab\Dictionary\Entries;
use Arab\Dictionary\EntryForm;
use Arab\Suggest\Model;
use Arab\Suggest\RussianTransliterator;
use Arab\Tests\Support\Database;
use PHPUnit\Framework\TestCase;

final class RussianTransliteratorTest extends TestCase
{
    /** @param list<array<string, mixed>> $answers ответ на каждый запрос по порядку */
    private static function model(array $answers, ?array &$asked = null): Model
    {
        $asked = [];

        return new class ($answers, $asked) implements Model {
            public function __construct(private array $answers, private ?array &$asked)
            {
            }

            public function complete(string $system, string $prompt, array $schema): array
            {
                $this->asked[] = $prompt;

                return array_shift($this->answers) ?? [];
            }
        };
    }

    public function testKeepsOnlyValidAnswersForAskedTexts(): void
    {
        $raw = ['items' => [
            ['ru' => 'Яблоко', 'translit' => ' yábloko '],      // регистр в ru не важен
            ['ru' => 'всё в порядке?', 'translit' => 'vsyo v poryádke?'],
            ['ru' => 'нож', 'translit' => 'нож'],                // кириллица — нет
            ['ru' => 'дом', 'translit' => 'dom (house)'],        // пояснение — нет
            ['ru' => 'чужое', 'translit' => 'chuzhóye'],         // не спрашивали — нет
            ['ru' => 'яблоко', 'translit' => 'yabloko'],         // повтор — первый остаётся
            'мусор',
        ]];

        self::assertSame(
            ['яблоко' => 'yábloko', 'все в порядке?' => 'vsyo v poryádke?'],
            RussianTransliterator::clean($raw, ['яблоко', 'нож', 'дом', 'все в порядке?']),
        );
    }

    public function testFillAsksInBatchesAndWritesOnlyMissing(): void
    {
        $pdo = Database::migrated();
        $entries = new Entries($pdo, new Categories($pdo));
        $apple = self::add($entries, 'تُفَّاحَة', 'яблоко');
        $knife = self::add($entries, 'سِكِّين', 'нож');
        $house = self::add($entries, 'بَيْت', 'дом', 'dom');

        $transliterator = new RussianTransliterator(self::model([['items' => [
            ['ru' => 'яблоко', 'translit' => 'yábloko'],
            ['ru' => 'нож', 'translit' => 'nož'],   // не тот формат — запись остаётся пустой
        ]]], $asked));

        $proposals = $transliterator->propose($entries);
        self::assertSame([
            ['id' => $apple, 'translation_ru' => 'яблоко', 'transliteration_ru' => 'yábloko'],
            ['id' => $knife, 'translation_ru' => 'нож', 'transliteration_ru' => null],
        ], $proposals);
        self::assertCount(1, $asked);
        self::assertStringNotContainsString('дом', $asked[0]);
        self::assertNull($entries->find($apple)['transliteration_ru']); // propose не пишет

        self::assertSame(1, RussianTransliterator::save($entries, $proposals));
        self::assertSame('yábloko', $entries->find($apple)['transliteration_ru']);
        self::assertNull($entries->find($knife)['transliteration_ru']);
        self::assertSame('dom', $entries->find($house)['transliteration_ru']);
    }

    public function testFillOnlyGivenIdsAndSplitsIntoBatches(): void
    {
        $pdo = Database::migrated();
        $entries = new Entries($pdo, new Categories($pdo));
        $ids = [];
        for ($i = 0; $i < RussianTransliterator::BATCH + 1; $i++) {
            $ids[] = self::add($entries, 'بَيْت', 'дом ' . $i);
        }

        $transliterator = new RussianTransliterator(self::model([
            ['items' => [['ru' => 'дом 0', 'translit' => 'dom']]],
            ['items' => [['ru' => 'дом ' . RussianTransliterator::BATCH, 'translit' => 'dom']]],
        ], $asked));

        self::assertSame(2, $transliterator->fill($entries));
        self::assertCount(2, $asked);

        $one = new RussianTransliterator(self::model([['items' => [['ru' => 'дом 1', 'translit' => 'dom']]]], $askedOne));
        self::assertSame(1, $one->fill($entries, [$ids[1]]));
        self::assertCount(1, $askedOne);
        self::assertStringNotContainsString('дом 2', $askedOne[0]);
    }

    private static function add(Entries $entries, string $arabic, string $russian, ?string $translit = null): int
    {
        $form = EntryForm::fromPost(['kind' => 'word', 'arabic' => $arabic, 'translation_ru' => $russian, 'transliteration_ru' => $translit]);

        return $entries->create('dimi', $form, 1000);
    }
}
