<?php

declare(strict_types=1);

namespace Arab\Tests\Dictionary;

use Arab\Dictionary\EntryForm;
use PHPUnit\Framework\TestCase;

final class EntryFormTest extends TestCase
{
    public function testValidMinimalWord(): void
    {
        $form = EntryForm::fromPost(['kind' => 'word', 'arabic' => ' سِكِّين ', 'translation_ru' => ' нож ']);

        self::assertTrue($form->isValid(), implode(', ', $form->errors));
        self::assertSame('سِكِّين', $form->values['arabic']);
        self::assertSame('سكين', $form->values['arabic_plain']);
        self::assertSame('нож', $form->values['translation_ru']);
        self::assertNull($form->values['translation_de']);
        self::assertNull($form->values['root']);
    }

    public function testArabicAndRussianAreRequired(): void
    {
        $form = EntryForm::fromPost(['kind' => 'word', 'arabic' => '  ', 'translation_ru' => '']);

        self::assertArrayHasKey('arabic', $form->errors);
        self::assertArrayHasKey('translation_ru', $form->errors);
    }

    public function testArabicFieldMustContainArabicLetters(): void
    {
        $form = EntryForm::fromPost(['arabic' => 'sikkin', 'translation_ru' => 'нож']);

        self::assertArrayHasKey('arabic', $form->errors);
    }

    public function testWordWithoutHarakatIsAccepted(): void
    {
        self::assertTrue(EntryForm::fromPost(['arabic' => 'سكين', 'translation_ru' => 'нож'])->isValid());
    }

    public function testRootIsNormalizedAndChecked(): void
    {
        $ok = EntryForm::fromPost(['arabic' => 'كِتَاب', 'translation_ru' => 'книга', 'root' => 'ك ت ب']);
        self::assertSame('كتب', $ok->values['root']);

        self::assertArrayHasKey('root', EntryForm::fromPost(['arabic' => 'كتاب', 'translation_ru' => 'книга', 'root' => 'ktb'])->errors);
        self::assertArrayHasKey('root', EntryForm::fromPost(['arabic' => 'كتاب', 'translation_ru' => 'книга', 'root' => 'ك ت ب ت ب ت'])->errors);
    }

    public function testGrammarValuesAreRestricted(): void
    {
        $form = EntryForm::fromPost([
            'arabic' => 'كتاب', 'translation_ru' => 'книга',
            'part_of_speech' => 'interjection', 'gender' => 'n', 'kind' => 'poem',
        ]);

        self::assertArrayHasKey('part_of_speech', $form->errors);
        self::assertArrayHasKey('gender', $form->errors);
        self::assertArrayHasKey('kind', $form->errors);
    }

    public function testPluralMustBeArabic(): void
    {
        $form = EntryForm::fromPost(['arabic' => 'كتاب', 'translation_ru' => 'книга', 'plural' => 'kutub']);

        self::assertArrayHasKey('plural', $form->errors);
    }

    public function testTooLongTranslationIsRejected(): void
    {
        $form = EntryForm::fromPost(['arabic' => 'كتاب', 'translation_ru' => str_repeat('я', 501)]);

        self::assertArrayHasKey('translation_ru', $form->errors);
    }

    public function testCategoryIdsKeepOnlyPositiveIntegers(): void
    {
        $form = EntryForm::fromPost(['arabic' => 'كتاب', 'translation_ru' => 'книга', 'categories' => ['3', '3', '0', '-1', 'x', '7']]);

        self::assertSame([3, 7], $form->categoryIds);
    }

    public function testNewCategoriesAreSplitAndDeduplicated(): void
    {
        self::assertSame(
            ['холодное оружие', 'Столовые приборы', 'سِلَاح'],
            EntryForm::splitNames(['холодное оружие, Столовые приборы', 'Холодное оружие; سِلَاح', 'سلاح'])
        );
        self::assertSame(['еда', 'طعام'], EntryForm::splitNames('еда،طعام'));
        self::assertSame([], EntryForm::splitNames(null));
    }

    public function testDuplicateConfirmation(): void
    {
        self::assertTrue(EntryForm::fromPost(['confirm_duplicate' => '1'])->confirmDuplicate);
        self::assertFalse(EntryForm::fromPost([])->confirmDuplicate);
    }

    public function testFromEntryKeepsCategoryIds(): void
    {
        $form = EntryForm::fromEntry(['arabic' => 'كتاب', 'categories' => [['id' => 4], ['id' => 9]]]);

        self::assertSame([4, 9], $form->categoryIds);
        self::assertSame('كتاب', $form->values['arabic']);
    }
}
