<?php

declare(strict_types=1);

namespace Arab\Tests\Suggest;

use Arab\Suggest\Model;
use Arab\Suggest\Quota;
use Arab\Suggest\SuggestException;
use Arab\Suggest\Suggester;
use Arab\Tests\Support\Database;
use PHPUnit\Framework\TestCase;

final class SuggesterTest extends TestCase
{
    private const CATEGORIES = [
        ['id' => 3, 'name_ru' => 'Холодное оружие', 'name_ar' => null],
        ['id' => 5, 'name_ru' => 'кухня', 'name_ar' => 'مَطْبَخ'],
    ];

    private const DIALECTS = [
        ['id' => 1, 'code' => 'egy', 'name_ru' => 'египетский'],
        ['id' => 2, 'code' => 'lev', 'name_ru' => 'левантийский'],
    ];

    public function testRussianOnlyFillsWholeCard(): void
    {
        $model = $this->model([
            'arabic' => 'سِكِّين',
            'transliteration' => 'sikkīn',
            'translation_ru' => 'нож',
            'translation_de' => 'Messer',
            'kind' => 'word',
            'root' => 'س ك ن',
            'plural' => 'سَكَاكِين',
            'part_of_speech' => 'noun',
            'gender' => 'm',
            'categories' => ['холодное оружие', 'مطبخ'],
            'new_categories' => [],
            'variants' => [['dialect' => 'egy', 'arabic' => 'سِكِّينَة', 'transliteration' => 'sikkīna']],
        ]);

        $s = $this->suggest($model, null, 'нож');

        self::assertSame('سِكِّين', $s['arabic']);
        self::assertSame('нож', $s['translation_ru']);
        self::assertSame('س ك ن', $s['root']);
        self::assertSame([3, 5], $s['categories']);
        self::assertSame([], $s['new_categories']);
        self::assertSame(1, $s['variants'][0]['dialect_id']);
        self::assertSame([], $s['warnings']);
        self::assertStringContainsString('"russian": "нож"', $model->prompt);
        self::assertStringContainsString('Холодное оружие', $model->prompt);
    }

    public function testRussianTransliterationIsKeptOnlyInLatinWithStress(): void
    {
        $ok = $this->suggest($this->model(['arabic' => 'تُفَّاحَة', 'translation_ru' => 'яблоко', 'transliteration_ru' => 'ya' . mb_chr(0x0301) . 'bloko']), null, 'яблоко');
        $cyrillic = $this->suggest($this->model(['arabic' => 'تُفَّاحَة', 'translation_ru' => 'яблоко', 'transliteration_ru' => 'я́блоко']), null, 'яблоко');
        $missing = $this->suggest($this->model(['arabic' => 'تُفَّاحَة', 'translation_ru' => 'яблоко']), null, 'яблоко');

        self::assertSame('yábloko', $ok['transliteration_ru']);
        self::assertNull($cyrillic['transliteration_ru']);
        self::assertNull($missing['transliteration_ru']);
        self::assertArrayHasKey('transliteration_ru', Suggester::schema([])['properties']);
    }

    public function testHarakatAreAddedToSameLetters(): void
    {
        $s = $this->suggest($this->model(['arabic' => 'كِتَاب', 'translation_ru' => 'книга']), 'كتاب', null);

        self::assertSame('كِتَاب', $s['arabic']);
        self::assertSame([], $s['warnings']);
    }

    public function testChangedLettersAreRejected(): void
    {
        $s = $this->suggest($this->model(['arabic' => 'كُتُب', 'translation_ru' => 'книги']), 'كتاب', null);

        self::assertSame('كتاب', $s['arabic']);
        self::assertCount(1, $s['warnings']);
    }

    public function testAlifFormsDoNotCountAsChange(): void
    {
        $s = $this->suggest($this->model(['arabic' => 'أَكَلَ', 'translation_ru' => 'ел']), 'اكل', null);

        self::assertSame('أَكَلَ', $s['arabic']);
    }

    public function testVowelledInputIsKept(): void
    {
        $s = $this->suggest($this->model(['arabic' => 'كَتَبَ', 'translation_ru' => 'писал']), 'كُتُب', null);

        self::assertSame('كُتُب', $s['arabic']);
    }

    public function testRussianInputWinsOverModel(): void
    {
        $s = $this->suggest($this->model(['arabic' => 'سِكِّين', 'translation_ru' => 'нож; ножик']), 'سكين', 'ножик');

        self::assertSame('ножик', $s['translation_ru']);
    }

    public function testInvalidValuesAreDropped(): void
    {
        $s = $this->suggest($this->model([
            'arabic' => 'سِكِّين',
            'translation_ru' => 'нож',
            'kind' => 'poem',
            'part_of_speech' => 'interjection',
            'gender' => 'n',
            'root' => 'skn',
            'plural' => 'sakakin',
        ]), null, 'нож');

        self::assertNull($s['kind']);
        self::assertNull($s['part_of_speech']);
        self::assertNull($s['gender']);
        self::assertNull($s['root']);
        self::assertNull($s['plural']);
    }

    public function testUnknownCategoriesBecomeNewAndAreCapped(): void
    {
        $s = $this->suggest($this->model([
            'arabic' => 'سِكِّين',
            'translation_ru' => 'нож',
            'categories' => ['Инструменты'],
            'new_categories' => ['быт', 'дом', 'ещё одна'],
        ]), null, 'нож');

        self::assertSame([], $s['categories']);
        self::assertSame(['Инструменты', 'быт'], $s['new_categories']);
    }

    public function testVariantsAreFiltered(): void
    {
        $s = $this->suggest($this->model([
            'arabic' => 'سِكِّين',
            'translation_ru' => 'нож',
            'variants' => [
                ['dialect' => 'egy', 'arabic' => 'سكينة'],
                ['dialect' => 'egy', 'arabic' => 'سِكِّينَة'],
                ['dialect' => 'lev', 'arabic' => 'سِكِّين'],
                ['dialect' => 'gulf', 'arabic' => 'سچين'],
                ['dialect' => 'lev', 'arabic' => 'sikkin'],
            ],
        ]), null, 'нож');

        self::assertCount(1, $s['variants']);
        self::assertSame('سكينة', $s['variants'][0]['arabic']);
    }

    public function testEmptyInputIsRejectedWithoutCallingModel(): void
    {
        $model = $this->model([]);

        try {
            $this->suggest($model, '  ', null);
            self::fail('Ожидалась ошибка');
        } catch (SuggestException) {
        }

        self::assertSame('', $model->prompt);
    }

    public function testNoArabicFromModelIsAnError(): void
    {
        $this->expectException(SuggestException::class);
        $this->suggest($this->model(['arabic' => 'sikkin', 'translation_ru' => 'нож']), null, 'нож');
    }

    public function testSchemaListsDialectsAndEnums(): void
    {
        $schema = Suggester::schema(['egy', 'lev']);

        self::assertSame(['egy', 'lev'], $schema['properties']['variants']['items']['properties']['dialect']['enum']);
        self::assertSame(['m', 'f'], $schema['properties']['gender']['enum']);
        self::assertContains('arabic', $schema['required']);
    }

    public function testQuotaResetsDaily(): void
    {
        $quota = new Quota(Database::migrated());

        self::assertTrue($quota->take(1, 2, '2026-12-02'));
        self::assertTrue($quota->take(1, 2, '2026-12-02'));
        self::assertFalse($quota->take(1, 2, '2026-12-02'));
        self::assertTrue($quota->take(2, 2, '2026-12-02'));
        self::assertTrue($quota->take(1, 2, '2026-12-03'));
    }

    /** @return array<string, mixed> */
    private function suggest(Model $model, ?string $arabic, ?string $russian): array
    {
        return (new Suggester($model))->suggest($arabic, $russian, 'word', self::CATEGORIES, self::DIALECTS);
    }

    /** @param array<string, mixed> $response */
    private function model(array $response): FakeModel
    {
        return new FakeModel($response);
    }
}

final class FakeModel implements Model
{
    public string $prompt = '';

    /** @param array<string, mixed> $response */
    public function __construct(private readonly array $response)
    {
    }

    public function complete(string $system, string $prompt, array $schema): array
    {
        $this->prompt = $prompt;

        return $this->response;
    }
}
