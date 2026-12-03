<?php

declare(strict_types=1);

namespace Arab\Tests\Dictionary;

use Arab\Dictionary\Categories;
use Arab\Dictionary\Entries;
use Arab\Dictionary\EntryFilter;
use Arab\Dictionary\EntryForm;
use Arab\Dictionary\Variants;
use Arab\Tests\Support\Database;
use DomainException;
use PDO;
use PHPUnit\Framework\TestCase;

final class DictionaryTest extends TestCase
{
    private PDO $pdo;
    private Categories $categories;
    private Entries $entries;
    private Variants $variants;

    protected function setUp(): void
    {
        $this->pdo = Database::migrated();
        $this->categories = new Categories($this->pdo);
        $this->entries = new Entries($this->pdo, $this->categories);
        $this->variants = new Variants($this->pdo, $this->entries);
    }

    public function testKnifeInTwoCategoriesCreatedFromForm(): void
    {
        $id = $this->add(['arabic' => 'سِكِّين', 'translation_ru' => 'нож', 'new_categories' => 'Холодное оружие, столовые приборы']);

        $entry = $this->entries->find($id);
        $names = array_column($entry['categories'], 'name_ru');
        sort($names);

        self::assertSame(['Холодное оружие', 'столовые приборы'], $names);
    }

    public function testExistingCategoryIsReusedByName(): void
    {
        $weapons = $this->categories->create('dimi', 'Холодное оружие', 'سِلَاح أَبْيَض', 1000);

        $id = $this->add(['arabic' => 'سَيْف', 'translation_ru' => 'меч', 'new_categories' => 'холодное ОРУЖИЕ, سلاح ابيض']);

        self::assertSame([$weapons], array_column($this->entries->find($id)['categories'], 'id'));
        self::assertCount(1, $this->categories->all());
    }

    public function testArabicNameCreatesArabicCategory(): void
    {
        $this->add(['arabic' => 'خُبْز', 'translation_ru' => 'хлеб', 'new_categories' => 'طَعَام']);

        [$category] = $this->categories->all();
        self::assertNull($category['name_ru']);
        self::assertSame('طَعَام', $category['name_ar']);
    }

    public function testSlashCreatesOneBilingualCategory(): void
    {
        $this->add(['arabic' => 'صَبَاحُ الْخَيْر', 'translation_ru' => 'доброе утро', 'kind' => 'phrase', 'new_categories' => 'приветствия / تَحِيَّات']);

        $all = $this->categories->all();
        self::assertCount(1, $all);
        self::assertSame('приветствия', $all[0]['name_ru']);
        self::assertSame('تَحِيَّات', $all[0]['name_ar']);
    }

    public function testSlashFillsMissingNameOfExistingCategory(): void
    {
        $id = $this->categories->create('dimi', 'приветствия', null, 1000);

        $this->add(['arabic' => 'مَرْحَبًا', 'translation_ru' => 'привет', 'new_categories' => 'Приветствия / تحيات']);

        self::assertSame('تحيات', $this->categories->find($id)['name_ar']);
        self::assertCount(1, $this->categories->all());
    }

    public function testParseName(): void
    {
        self::assertSame(['оружие', 'سلاح'], Categories::parseName('оружие / سلاح'));
        self::assertSame(['оружие', 'سلاح'], Categories::parseName('سلاح/оружие'));
        self::assertSame(['нож/вилка', null], Categories::parseName('нож/вилка'));
        self::assertSame([null, 'سلاح'], Categories::parseName('سلاح'));
    }

    public function testCategoryOfAnotherAuthorIsUsedAndUnknownIdIgnored(): void
    {
        $shared = $this->categories->create('douna', 'общая', null, 1000);

        $id = $this->add(['arabic' => 'كتاب', 'translation_ru' => 'книга', 'categories' => [(string) $shared, '999999']]);

        self::assertSame([$shared], array_column($this->entries->find($id)['categories'], 'id'));
    }

    public function testNewCategoryFromFormMatchesOneOfAnotherAuthor(): void
    {
        $shared = $this->categories->create('douna', 'Еда', null, 1000);

        $id = $this->add(['arabic' => 'خبز', 'translation_ru' => 'хлеб', 'new_categories' => 'еда']);

        self::assertSame([$shared], array_column($this->entries->find($id)['categories'], 'id'));
        self::assertCount(1, $this->categories->all());
    }

    public function testUpdateReplacesCategories(): void
    {
        $a = $this->categories->create('dimi', 'а', null, 1000);
        $b = $this->categories->create('dimi', 'б', null, 1000);
        $id = $this->add(['arabic' => 'كتاب', 'translation_ru' => 'книга', 'categories' => [(string) $a]]);

        $this->entries->update('dimi', $id, $this->form(['arabic' => 'كتاب', 'translation_ru' => 'книга', 'categories' => [(string) $b]]), 2000);

        self::assertSame([$b], array_column($this->entries->find($id)['categories'], 'id'));
    }

    public function testSearchIgnoresCaseOfCyrillicAndGerman(): void
    {
        $this->add(['arabic' => 'سِكِّين', 'translation_ru' => 'Столовый НОЖ', 'translation_de' => 'Messer']);

        self::assertSame(1, $this->search('нож')['total']);
        self::assertSame(1, $this->search('MESSER')['total']);
        self::assertSame(0, $this->search('вилка')['total']);
    }

    public function testSearchArabicWithAndWithoutHarakat(): void
    {
        $this->add(['arabic' => 'سِكِّين', 'translation_ru' => 'нож']);

        self::assertSame(1, $this->search('سكين')['total']);
        self::assertSame(1, $this->search('سِكِّين')['total']);
    }

    public function testSearchFindsTransliterationWithoutDiacritics(): void
    {
        $this->add(['arabic' => 'كِتَاب', 'translation_ru' => 'книга', 'transliteration' => 'kitāb']);

        self::assertSame(1, $this->search('kitab')['total']);
    }

    public function testRussianTransliterationIsSavedAndSearchableWithoutStress(): void
    {
        $id = $this->add(['arabic' => 'تُفَّاحَة', 'translation_ru' => 'яблоко', 'transliteration_ru' => 'yábloko']);

        self::assertSame('yábloko', $this->entries->find($id)['transliteration_ru']);
        self::assertSame(1, $this->search('yabloko')['total']);
        self::assertSame(1, $this->search('YÁBLOKO')['total']);
    }

    public function testFillTransliterationRuOnlyWhereMissingAndRefreshesSearch(): void
    {
        $apple = $this->add(['arabic' => 'تُفَّاحَة', 'translation_ru' => 'яблоко']);
        $knife = $this->add(['arabic' => 'سِكِّين', 'translation_ru' => 'нож', 'transliteration_ru' => 'nozh']);

        self::assertSame([['id' => $apple, 'translation_ru' => 'яблоко']], $this->entries->missingTransliterationRu());
        self::assertSame([], $this->entries->missingTransliterationRu([$knife]));
        self::assertSame([], $this->entries->missingTransliterationRu([]));

        self::assertTrue($this->entries->fillTransliterationRu($apple, 'yábloko'));
        self::assertFalse($this->entries->fillTransliterationRu($knife, 'nózh'));
        self::assertSame('nozh', $this->entries->find($knife)['transliteration_ru']);
        self::assertSame(1, $this->search('yabloko')['total']);
    }

    public function testCategoryChipShowsOneNameInInterfaceLanguage(): void
    {
        $both = ['name_ru' => 'еда', 'name_ar' => 'الطَّعَام'];

        self::assertSame('الطَّعَام', Categories::localLabel($both, 'ar'));
        self::assertSame('еда', Categories::localLabel($both, 'ru'));
        self::assertSame('еда', Categories::localLabel(['name_ru' => 'еда', 'name_ar' => null], 'ar'));
        self::assertSame('الطَّعَام', Categories::localLabel(['name_ru' => null, 'name_ar' => 'الطَّعَام'], 'ru'));
    }

    public function testSearchTreatsPercentLiterally(): void
    {
        $this->add(['arabic' => 'كتاب', 'translation_ru' => 'книга']);

        self::assertSame(0, $this->search('%')['total']);
    }

    public function testSearchFindsPluralAndDialectVariant(): void
    {
        $id = $this->add(['arabic' => 'كِتَاب', 'translation_ru' => 'книга', 'plural' => 'كُتُب']);
        $egy = $this->dialectId('egy');

        self::assertSame(1, $this->search('كتب')['total']);
        self::assertSame(0, $this->search('ktab')['total']);

        $this->variants->add($id, ['dialect_id' => (string) $egy, 'arabic' => 'كْتَاب', 'transliteration' => 'ktāb'], 2000);

        self::assertSame(1, $this->search('ktab')['total']);
    }

    public function testDeletingVariantUpdatesSearch(): void
    {
        $id = $this->add(['arabic' => 'كِتَاب', 'translation_ru' => 'книга']);
        $this->variants->add($id, ['dialect_id' => (string) $this->dialectId('lev'), 'arabic' => 'كتاب', 'transliteration' => 'ktéb'], 2000);
        $variantId = (int) $this->entries->find($id)['variants'][0]['id'];

        self::assertSame($id, $this->variants->delete($variantId));
        self::assertSame(0, $this->search('kteb')['total']);
    }

    public function testFilterByCategoryRootAndKind(): void
    {
        $this->add(['arabic' => 'كِتَاب', 'translation_ru' => 'книга', 'root' => 'ك ت ب', 'new_categories' => 'учёба']);
        $this->add(['arabic' => 'مَكْتَب', 'translation_ru' => 'стол', 'root' => 'كتب']);
        $this->add(['arabic' => 'صَبَاحُ الْخَيْر', 'translation_ru' => 'доброе утро', 'kind' => 'phrase']);
        [$study] = $this->categories->all();

        self::assertSame(1, $this->entries->search(new EntryFilter(categoryId: (int) $study['id']))['total']);
        self::assertSame(2, $this->entries->search(new EntryFilter(root: 'كتب'))['total']);
        self::assertSame(1, $this->entries->search(new EntryFilter(kind: 'phrase'))['total']);
    }

    public function testDictionaryIsSharedButKeepsAuthor(): void
    {
        $id = $this->add(['arabic' => 'كتاب', 'translation_ru' => 'книга']);

        self::assertSame('dimi', $this->entries->find($id)['created_by']);
        self::assertSame(1, $this->entries->search(new EntryFilter())['total']);
        self::assertTrue($this->entries->update('douna', $id, $this->form(['arabic' => 'قلم', 'translation_ru' => 'ручка']), 2000));
        self::assertSame('ручка', $this->entries->find($id)['translation_ru']);
        self::assertSame('dimi', $this->entries->find($id)['created_by']);

        $this->variants->add($id, ['dialect_id' => (string) $this->dialectId('egy'), 'arabic' => 'قلم'], 2000);
        self::assertCount(1, $this->entries->find($id)['variants']);

        self::assertTrue($this->entries->delete($id));
        self::assertNull($this->entries->find($id));
    }

    public function testVariantOfMissingEntryIsRejected(): void
    {
        $this->expectException(DomainException::class);
        $this->variants->add(999999, ['dialect_id' => (string) $this->dialectId('egy'), 'arabic' => 'كتاب'], 2000);
    }

    public function testDuplicatesAreFoundWithoutHarakat(): void
    {
        $id = $this->add(['arabic' => 'كَتَبَ', 'translation_ru' => 'писал']);

        self::assertCount(1, $this->entries->duplicates('كتب', 'word', null));
        self::assertCount(0, $this->entries->duplicates('كتب', 'word', $id));
        self::assertCount(0, $this->entries->duplicates('كتب', 'phrase', null));
    }

    public function testDeletingCategoryKeepsEntries(): void
    {
        $id = $this->add(['arabic' => 'كتاب', 'translation_ru' => 'книга', 'new_categories' => 'учёба']);
        [$category] = $this->categories->all();

        self::assertSame(1, (int) $category['entry_count']);
        self::assertTrue($this->categories->delete((int) $category['id']));
        self::assertSame([], $this->entries->find($id)['categories']);
    }

    public function testCategoryRenameToExistingNameIsRejected(): void
    {
        $this->categories->create('dimi', 'еда', null, 1000);
        $drinks = $this->categories->create('dimi', 'напитки', null, 1000);

        $this->expectException(DomainException::class);
        $this->categories->update($drinks, 'Еда', null);
    }

    public function testCategoryKeepsItsOwnNameOnUpdate(): void
    {
        $food = $this->categories->create('dimi', 'еда', null, 1000);

        $this->categories->update($food, 'Еда', 'طَعَام');

        self::assertSame('Еда · طَعَام', Categories::label($this->categories->find($food)));
    }

    public function testCategoryNeedsAName(): void
    {
        $this->expectException(DomainException::class);
        $this->categories->create('dimi', '  ', null, 1000);
    }

    /** @param array<string, mixed> $post */
    private function add(array $post): int
    {
        return $this->entries->create('dimi', $this->form($post), 1000);
    }

    /** @param array<string, mixed> $post */
    private function form(array $post): EntryForm
    {
        $form = EntryForm::fromPost($post + ['kind' => 'word']);
        self::assertTrue($form->isValid(), implode(', ', $form->errors));

        return $form;
    }

    /** @return array{items: list<array<string, mixed>>, total: int} */
    private function search(string $query): array
    {
        return $this->entries->search(new EntryFilter(query: $query));
    }

    private function dialectId(string $code): int
    {
        $st = $this->pdo->prepare('SELECT id FROM dialect WHERE code = ?');
        $st->execute([$code]);

        return (int) $st->fetchColumn();
    }
}
