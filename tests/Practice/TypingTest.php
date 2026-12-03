<?php

declare(strict_types=1);

namespace Arab\Tests\Practice;

use Arab\ArabicText;
use Arab\Practice\Typing;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class TypingTest extends TestCase
{
    private static function entry(int $id, string $arabic, string $ru, string $kind = 'word'): array
    {
        return ['id' => $id, 'kind' => $kind, 'arabic_plain' => ArabicText::plain($arabic), 'translation_ru' => $ru];
    }

    /** @param list<array{char: string, state: string}> $letters */
    private static function states(array $letters): string
    {
        return implode(' ', array_map(static fn(array $l): string => $l['state'] . ($l['char'] !== '' ? ':' . $l['char'] : ''), $letters));
    }

    public function testVowelsHamzaSeatsPunctuationAndSpacesDoNotMatter(): void
    {
        self::assertSame(Typing::form('أَهْلًا'), Typing::form('اهلا'));
        self::assertSame(Typing::form('إِلَى'), Typing::form('الى'));
        self::assertSame('هل كل شيء بخير', Typing::form('  هَلْ كُلُّ   شَيْءٍ بِخَيْرٍ؟ '));
        self::assertSame('', Typing::form('kitab 123'));
    }

    public function testCorrectWithoutVowels(): void
    {
        $accepted = Typing::accepted([], self::entry(1, 'تُفَّاحَة', 'яблоко'));

        self::assertTrue(Typing::check('تفاحة', $accepted)['correct']);
        self::assertTrue(Typing::check('تُفَّاحَة', $accepted)['correct']);
    }

    public function testTaMarbutaAndAlifMaqsuraAreOwnLetters(): void
    {
        self::assertFalse(Typing::check('تفاحه', ['تفاحة'])['correct']);
        self::assertFalse(Typing::check('الي', [Typing::form('إِلَى')])['correct']);
    }

    public function testAnyEntryWithSameTranslationIsAccepted(): void
    {
        $pool = [self::entry(1, 'بَصَل', 'лук'), self::entry(2, 'قَوْس', 'Лук'), self::entry(3, 'كِتَاب', 'книга')];
        $accepted = Typing::accepted($pool, $pool[0]);

        self::assertSame(['بصل', 'قوس'], $accepted);
        self::assertTrue(Typing::check('قوس', $accepted)['correct']);
        self::assertFalse(Typing::check('كتاب', $accepted)['correct']);
    }

    public function testDiffMarksWrongExtraAndMissingWithoutRevealingMissing(): void
    {
        // كتاب: ت → ث
        self::assertSame('ok:ك wrong:ث ok:ا ok:ب', self::states(Typing::check('كثاب', ['كتاب'])['letters']));
        // лишняя و
        self::assertSame('ok:ك ok:ت ok:ا extra:و ok:ب', self::states(Typing::check('كتاوب', ['كتاب'])['letters']));
        // пропущена ا — клетка без буквы
        self::assertSame('ok:ك ok:ت missing ok:ب', self::states(Typing::check('كتب', ['كتاب'])['letters']));
        // не та буква и пропуск рядом: замена — на своём месте
        self::assertSame('ok:ك wrong:ث missing ok:ب', self::states(Typing::check('كثب', ['كتاب'])['letters']));
        // всё лишнее и всё пропущенное
        self::assertSame('missing missing', self::states(Typing::check('', ['كت'])['letters']));
    }

    public function testDiffIsAgainstTheClosestAnswer(): void
    {
        $result = Typing::check('قوص', ['بصل', 'قوس']);

        self::assertSame('ok:ق ok:و wrong:ص', self::states($result['letters']));
    }

    public function testPickOnlyWordsAndNotRecent(): void
    {
        $pool = [
            self::entry(1, 'كِتَاب', 'книга'),
            self::entry(2, 'قَلَم', 'ручка'),
            self::entry(3, 'بَيْت', 'дом'),
            self::entry(4, 'مَرْحَبًا بِكَ', 'добро пожаловать', 'phrase'),
        ];

        for ($seed = 0; $seed < 50; $seed++) {
            self::assertSame(3, Typing::pick($pool, [1, 2], new Randomizer(new Mt19937($seed))), "seed {$seed}");
        }
        self::assertNull(Typing::pick([$pool[3]], [], new Randomizer(new Mt19937(1))));
    }

    public function testRussianFormIgnoresCaseYoPunctuationAndSpaces(): void
    {
        self::assertSame('теплый', Typing::formRu('Тёплый'));
        self::assertSame('все в порядке', Typing::formRu('  Всё в   порядке? '));
        self::assertSame('кто то', Typing::formRu('кто-то'));
        self::assertSame('', Typing::formRu('kitab 123 كتاب'));
    }

    public function testRussianAnswerIsCheckedAgainstTranslation(): void
    {
        $accepted = Typing::accepted([], self::entry(1, 'دَافِئ', 'тёплый'), 'ru');

        self::assertSame(['теплый'], $accepted);
        self::assertTrue(Typing::check('Теплый', $accepted, 'ru')['correct']);
        self::assertTrue(Typing::check('тёплый!', $accepted, 'ru')['correct']);
        self::assertFalse(Typing::check('тёплая', $accepted, 'ru')['correct']);
    }

    public function testRussianAcceptsTranslationsOfAllHomographs(): void
    {
        $pool = [self::entry(1, 'كَتَبَ', 'писал'), self::entry(2, 'كُتُب', 'книги'), self::entry(3, 'كِتَاب', 'книга')];

        $accepted = Typing::accepted($pool, $pool[0], 'ru');

        self::assertSame(['писал', 'книги'], $accepted);
    }

    public function testRussianDiffIsByLetters(): void
    {
        $result = Typing::check('кнега', ['книга'], 'ru');

        self::assertFalse($result['correct']);
        self::assertSame('ok:к ok:н wrong:е ok:г ok:а', self::states($result['letters']));
    }

    public function testRussianPickNeedsCyrillicTranslation(): void
    {
        $pool = [self::entry(1, 'كِتَاب', '123'), self::entry(2, 'قَلَم', 'ручка')];

        self::assertSame(2, Typing::pick($pool, [], new Randomizer(new Mt19937(1)), 'ru'));
    }
}
