<?php

declare(strict_types=1);

namespace Arab\Practice;

use Arab\ArabicText;
use Random\Randomizer;

/**
 * Упражнение «напиши по-арабски»: русский перевод, слово набирается на
 * клавиатуре. Чистый PHP без базы.
 *
 * Сравнение — по form(): без огласовок, أ إ آ = ا (ArabicText::plain), без
 * знаков препинания и лишних пробелов. Та марбута и алиф максура — разные
 * буквы, как и везде в проекте: ة вместо ه — ошибка.
 *
 * Верны все записи с тем же переводом: «лук» — и بَصَل, и قَوْس.
 */
final class Typing
{
    /**
     * Загаданное: только слова — фразу набирать на экранной клавиатуре долго,
     * а проверяется она по-другому (порядок слов).
     *
     * @param list<array{id: int, kind: string, arabic_plain: string, translation_ru: string}> $pool
     * @param list<int> $recent
     */
    public static function pick(array $pool, array $recent, Randomizer $random): ?int
    {
        $words = array_values(array_filter($pool, static fn(array $e): bool => $e['kind'] === 'word' && self::form($e['arabic_plain']) !== ''));

        return Queue::order($words, $recent, $random)[0]['id'] ?? null;
    }

    /**
     * Ответы, которые засчитываются за $target: формы всех записей с тем же
     * переводом, без повторов.
     *
     * @param list<array{id: int, arabic_plain: string, translation_ru: string}> $pool
     * @param array{arabic_plain: string, translation_ru: string} $target
     * @return list<string>
     */
    public static function accepted(array $pool, array $target): array
    {
        $key = Choice::translationKey($target['translation_ru']);
        $forms = [self::form($target['arabic_plain'])];

        foreach ($pool as $entry) {
            if (Choice::translationKey($entry['translation_ru']) === $key) {
                $forms[] = self::form($entry['arabic_plain']);
            }
        }

        return array_values(array_unique(array_filter($forms, static fn(string $f): bool => $f !== '')));
    }

    /** Форма для сравнения: только арабские буквы и одиночные пробелы. */
    public static function form(string $text): string
    {
        $letters = preg_replace('/[^\x{0621}-\x{063A}\x{0641}-\x{064A}\s]+/u', '', ArabicText::plain($text)) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $letters) ?? '');
    }

    /**
     * Проверка набранного. При ошибке — разбор по буквам против ближайшего
     * верного ответа: какие набранные буквы верны, какие не те, какие
     * лишние и где буквы не хватает. Пропущенная буква не называется — иначе
     * разбор подсказывал бы ответ.
     *
     * @param list<string> $accepted формы верных ответов (form())
     * @return array{correct: bool, letters: list<array{char: string, state: 'ok'|'wrong'|'extra'|'missing'}>}
     */
    public static function check(string $typed, array $accepted): array
    {
        $typed = self::form($typed);

        if (in_array($typed, $accepted, true)) {
            return ['correct' => true, 'letters' => []];
        }

        $best = null;
        foreach ($accepted as $answer) {
            $diff = self::diff(mb_str_split($typed), mb_str_split($answer));
            if ($best === null || $diff['cost'] < $best['cost']) {
                $best = $diff;
            }
        }

        return ['correct' => false, 'letters' => $best['letters'] ?? []];
    }

    /**
     * Выравнивание по Левенштейну с обратным проходом.
     *
     * @param list<string> $typed
     * @param list<string> $answer
     * @return array{cost: int, letters: list<array{char: string, state: string}>}
     */
    private static function diff(array $typed, array $answer): array
    {
        $n = count($typed);
        $m = count($answer);
        $d = [];
        for ($i = 0; $i <= $n; $i++) {
            $d[$i][0] = $i;
        }
        for ($j = 0; $j <= $m; $j++) {
            $d[0][$j] = $j;
        }
        for ($i = 1; $i <= $n; $i++) {
            for ($j = 1; $j <= $m; $j++) {
                $d[$i][$j] = min(
                    $d[$i - 1][$j - 1] + ($typed[$i - 1] === $answer[$j - 1] ? 0 : 1),
                    $d[$i - 1][$j] + 1,
                    $d[$i][$j - 1] + 1,
                );
            }
        }

        $letters = [];
        $i = $n;
        $j = $m;
        // При равной цене: совпадение, потом пропуск или лишняя, потом замена —
        // иначе «كثب» против «كتاب» разбиралось бы как «ث вместо ا, нет ت».
        while ($i > 0 || $j > 0) {
            if ($i > 0 && $j > 0 && $typed[$i - 1] === $answer[$j - 1] && $d[$i][$j] === $d[$i - 1][$j - 1]) {
                $letters[] = ['char' => $typed[$i - 1], 'state' => 'ok'];
                $i--;
                $j--;
            } elseif ($j > 0 && $d[$i][$j] === $d[$i][$j - 1] + 1) {
                $letters[] = ['char' => '', 'state' => 'missing'];
                $j--;
            } elseif ($i > 0 && $d[$i][$j] === $d[$i - 1][$j] + 1) {
                $letters[] = ['char' => $typed[$i - 1], 'state' => 'extra'];
                $i--;
            } else {
                $letters[] = ['char' => $typed[$i - 1], 'state' => 'wrong'];
                $i--;
                $j--;
            }
        }

        return ['cost' => $d[$n][$m], 'letters' => array_reverse($letters)];
    }
}
