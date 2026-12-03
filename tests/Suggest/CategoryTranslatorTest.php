<?php

declare(strict_types=1);

namespace Arab\Tests\Suggest;

use Arab\Dictionary\Categories;
use Arab\Suggest\CategoryTranslator;
use Arab\Suggest\Model;
use Arab\Tests\Support\Database;
use PHPUnit\Framework\TestCase;

final class CategoryTranslatorTest extends TestCase
{
    private static function model(array $answer, ?array &$asked = null): Model
    {
        return new class ($answer, $asked) implements Model {
            public function __construct(private array $answer, private ?array &$asked)
            {
            }

            public function complete(string $system, string $prompt, array $schema): array
            {
                $this->asked = ['prompt' => $prompt, 'schema' => $schema];

                return $this->answer;
            }
        };
    }

    public function testKeepsOnlyArabicShortAnswersForAskedNames(): void
    {
        $raw = ['items' => [
            ['ru' => 'Погода', 'ar' => '  الطَّقْس '],          // регистр в ru не важен, пробелы срезаются
            ['ru' => 'еда', 'ar' => 'al-taʿām'],               // латиница — нет
            ['ru' => 'семья', 'ar' => 'الأسرة (family)'],      // пояснение — нет
            ['ru' => 'чужое', 'ar' => 'شَيْء'],                // не спрашивали — нет
            ['ru' => 'транспорт', 'ar' => str_repeat('ن', 61)], // слишком длинно — нет
            ['ru' => 'погода', 'ar' => 'جَوّ'],                // повтор — первый остаётся
            ['ru' => 'фрукты', 'ar' => 'الفَوَاكِه'],
        ]];

        self::assertSame(
            ['погода' => 'الطَّقْس', 'фрукты' => 'الفَوَاكِه'],
            CategoryTranslator::clean($raw, ['погода', 'еда', 'семья', 'транспорт', 'фрукты']),
        );
    }

    public function testAsksModelOnceWithAllNames(): void
    {
        $translator = new CategoryTranslator(self::model(['items' => [['ru' => 'еда', 'ar' => 'الطَّعَام']]], $asked));

        self::assertSame(['еда' => 'الطَّعَام'], $translator->translate(['еда', ' ', 'погода', 'еда']));
        self::assertStringContainsString('- еда', $asked['prompt']);
        self::assertStringContainsString('- погода', $asked['prompt']);
        self::assertSame(1, substr_count($asked['prompt'], '- еда'));
        self::assertSame([], (new CategoryTranslator(self::model([])))->translate([]));
    }

    public function testFillWritesArabicAndSkipsTakenName(): void
    {
        $pdo = Database::migrated();
        $categories = new Categories($pdo);
        $food = $categories->create('dimi', 'еда', null, 1);
        $meal = $categories->create('dimi', 'пища', null, 1);
        $weather = $categories->create('dimi', 'погода', null, 1);

        $translator = new CategoryTranslator(self::model(['items' => [
            ['ru' => 'еда', 'ar' => 'الطَّعَام'],
            ['ru' => 'пища', 'ar' => 'الطعام'],   // то же без огласовок — занято «едой»
        ]]));

        self::assertSame(1, $translator->fill($categories, 'dimi'));
        self::assertSame('الطَّعَام', $categories->find('dimi', $food)['name_ar']);
        self::assertNull($categories->find('dimi', $meal)['name_ar']);
        self::assertNull($categories->find('dimi', $weather)['name_ar']);
    }

    public function testMissingArabicOnlyOwnersRussianOnly(): void
    {
        $pdo = Database::migrated();
        $categories = new Categories($pdo);
        $food = $categories->create('dimi', 'еда', null, 1);
        $categories->create('dimi', 'погода', 'الطَّقْس', 1);
        $categories->create('dimi', null, 'الأُسْرَة', 1);
        $categories->create('other', 'еда', null, 1);
        $fruit = $categories->create('dimi', 'фрукты', null, 1);

        self::assertSame([$food, $fruit], array_column($categories->missingArabic('dimi'), 'id'));
        self::assertSame([$fruit], array_column($categories->missingArabic('dimi', [$fruit]), 'id'));
        self::assertSame([], $categories->missingArabic('dimi', []));
    }
}
