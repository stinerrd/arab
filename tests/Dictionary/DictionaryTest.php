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

        $entry = $this->entries->find('dimi', $id);
        $names = array_column($entry['categories'], 'name_ru');
        sort($names);

        self::assertSame(['Холодное оружие', 'столовые приборы'], $names);
    }

    public function testExistingCategoryIsReusedByName(): void
    {
        $weapons = $this->categories->create('dimi', 'Холодное оружие', 'سِلَاح أَبْيَض', 1000);

        $id = $this->add(['arabic' => 'سَيْف', 'translation_ru' => 'меч', 'new_categories' => 'холодное ОРУЖИЕ, سلاح ابيض']);

        self::assertSame([$weapons], array_column($this->entries->find('dimi', $id)['categories'], 'id'));
        self::assertCount(1, $this->categories->all('dimi'));
    }

    public function testArabicNameCreatesArabicCategory(): void
    {
        $this->add(['arabic' => 'خُبْز', 'translation_ru' => 'хлеб', 'new_categories' => 'طَعَام']);

        [$category] = $this->categories->all('dimi');
        self::assertNull($category['name_ru']);
        self::assertSame('طَعَام', $category['name_ar']);
    }

    public function testSlashCreatesOneBilingualCategory(): void
    {
        $this->add(['arabic' => 'صَبَاحُ الْخَيْر', 'translation_ru' => 'доброе утро', 'kind' => 'phrase', 'new_categories' => 'приветствия / تَحِيَّات']);

        $all = $this->categories->all('dimi');
        self::assertCount(1, $all);
        self::assertSame('приветствия', $all[0]['name_ru']);
        self::assertSame('تَحِيَّات', $all[0]['name_ar']);
    }

    public function testSlashFillsMissingNameOfExistingCategory(): void
    {
        $id = $this->categories->create('dimi', 'приветствия', null, 1000);

        $this->add(['arabic' => 'مَرْحَبًا', 'translation_ru' => 'привет', 'new_categories' => 'Приветствия / تحيات']);

        self::assertSame('تحيات', $this->categories->find('dimi', $id)['name_ar']);
        self::assertCount(1, $this->categories->all('dimi'));
    }

    public function testParseName(): void
    {
        self::assertSame(['оружие', 'سلاح'], Categories::parseName('оружие / سلاح'));
        self::assertSame(['оружие', 'سلاح'], Categories::parseName('سلاح/оружие'));
        self::assertSame(['нож/вилка', null], Categories::parseName('нож/вилка'));
        self::assertSame([null, 'سلاح'], Categories::parseName('سلاح'));
    }

    public function testForeignCategoryIdIsIgnored(): void
    {
        $foreign = $this->categories->create('other', 'чужая', null, 1000);

        $id = $this->add(['arabic' => 'كتاب', 'translation_ru' => 'книга', 'categories' => [(string) $foreign]]);

        self::assertSame([], $this->entries->find('dimi', $id)['categories']);
    }

    public function testUpdateReplacesCategories(): void
    {
        $a = $this->categories->create('dimi', 'а', null, 1000);
        $b = $this->categories->create('dimi', 'б', null, 1000);
        $id = $this->add(['arabic' => 'كتاب', 'translation_ru' => 'книга', 'categories' => [(string) $a]]);

        $this->entries->update('dimi', $id, $this->form(['arabic' => 'كتاب', 'translation_ru' => 'книга', 'categories' => [(string) $b]]), 2000);

        self::assertSame([$b], array_column($this->entries->find('dimi', $id)['categories'], 'id'));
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

        $this->variants->add('dimi', $id, ['dialect_id' => (string) $egy, 'arabic' => 'كْتَاب', 'transliteration' => 'ktāb'], 2000);

        self::assertSame(1, $this->search('ktab')['total']);
    }

    public function testDeletingVariantUpdatesSearch(): void
    {
        $id = $this->add(['arabic' => 'كِتَاب', 'translation_ru' => 'книга']);
        $this->variants->add('dimi', $id, ['dialect_id' => (string) $this->dialectId('lev'), 'arabic' => 'كتاب', 'transliteration' => 'ktéb'], 2000);
        $variantId = (int) $this->entries->find('dimi', $id)['variants'][0]['id'];

        self::assertSame($id, $this->variants->delete('dimi', $variantId));
        self::assertSame(0, $this->search('kteb')['total']);
    }

    public function testFilterByCategoryRootAndKind(): void
    {
        $this->add(['arabic' => 'كِتَاب', 'translation_ru' => 'книга', 'root' => 'ك ت ب', 'new_categories' => 'учёба']);
        $this->add(['arabic' => 'مَكْتَب', 'translation_ru' => 'стол', 'root' => 'كتب']);
        $this->add(['arabic' => 'صَبَاحُ الْخَيْر', 'translation_ru' => 'доброе утро', 'kind' => 'phrase']);
        [$study] = $this->categories->all('dimi');

        self::assertSame(1, $this->entries->search('dimi', new EntryFilter(categoryId: (int) $study['id']))['total']);
        self::assertSame(2, $this->entries->search('dimi', new EntryFilter(root: 'كتب'))['total']);
        self::assertSame(1, $this->entries->search('dimi', new EntryFilter(kind: 'phrase'))['total']);
    }

    public function testOwnersDoNotSeeEachOther(): void
    {
        $id = $this->add(['arabic' => 'كتاب', 'translation_ru' => 'книга']);

        self::assertNull($this->entries->find('other', $id));
        self::assertSame(0, $this->entries->search('other', new EntryFilter())['total']);
        self::assertFalse($this->entries->delete('other', $id));
        self::assertFalse($this->entries->update('other', $id, $this->form(['arabic' => 'قلم', 'translation_ru' => 'ручка']), 2000));
        self::assertSame('книга', $this->entries->find('dimi', $id)['translation_ru']);
    }

    public function testVariantOfForeignEntryIsRejected(): void
    {
        $id = $this->add(['arabic' => 'كتاب', 'translation_ru' => 'книга']);

        $this->expectException(DomainException::class);
        $this->variants->add('other', $id, ['dialect_id' => (string) $this->dialectId('egy'), 'arabic' => 'كتاب'], 2000);
    }

    public function testDuplicatesAreFoundWithoutHarakat(): void
    {
        $id = $this->add(['arabic' => 'كَتَبَ', 'translation_ru' => 'писал']);

        self::assertCount(1, $this->entries->duplicates('dimi', 'كتب', 'word', null));
        self::assertCount(0, $this->entries->duplicates('dimi', 'كتب', 'word', $id));
        self::assertCount(0, $this->entries->duplicates('dimi', 'كتب', 'phrase', null));
    }

    public function testDeletingCategoryKeepsEntries(): void
    {
        $id = $this->add(['arabic' => 'كتاب', 'translation_ru' => 'книга', 'new_categories' => 'учёба']);
        [$category] = $this->categories->all('dimi');

        self::assertSame(1, (int) $category['entry_count']);
        self::assertTrue($this->categories->delete('dimi', (int) $category['id']));
        self::assertSame([], $this->entries->find('dimi', $id)['categories']);
    }

    public function testCategoryRenameToExistingNameIsRejected(): void
    {
        $this->categories->create('dimi', 'еда', null, 1000);
        $drinks = $this->categories->create('dimi', 'напитки', null, 1000);

        $this->expectException(DomainException::class);
        $this->categories->update('dimi', $drinks, 'Еда', null);
    }

    public function testCategoryKeepsItsOwnNameOnUpdate(): void
    {
        $food = $this->categories->create('dimi', 'еда', null, 1000);

        $this->categories->update('dimi', $food, 'Еда', 'طَعَام');

        self::assertSame('Еда · طَعَام', Categories::label($this->categories->find('dimi', $food)));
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
        return $this->entries->search('dimi', new EntryFilter(query: $query));
    }

    private function dialectId(string $code): int
    {
        $st = $this->pdo->prepare('SELECT id FROM dialect WHERE code = ?');
        $st->execute([$code]);

        return (int) $st->fetchColumn();
    }
}
