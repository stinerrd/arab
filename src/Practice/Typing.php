<?php

declare(strict_types=1);

namespace Arab\Practice;

use Arab\ArabicText;
use Random\Randomizer;

/**
 * Упражнение «напиши слово» в обе стороны, по изучаемому языку
 * (StudyLanguage). Чистый PHP без базы.
 *
 * Учит арабский: дан русский перевод, набирается арабское. Сравнение — по
 * form(): без огласовок, أ إ آ = ا (ArabicText::plain), без знаков
 * препинания и лишних пробелов. Та марбута и алиф максура — разные буквы,
 * как и везде в проекте: ة вместо ه — ошибка. Верны все записи с тем же
 * переводом: «лук» — и بَصَل, и قَوْس.
 *
 * Учит русский: дано арабское слово, набирается перевод. Сравнение — по
 * formRu(): без регистра, ё = е, только кириллица и одиночные пробелы.
 * Верны переводы всех записей с той же формой без огласовок (омографы).
 */
final class Typing implements Exercise
{
    public const CODE = 'typing';

    public static function code(): string
    {
        return self::CODE;
    }

    /** Только слова с непустой формой ответа на изучаемом языке. */
    public static function accepts(array $entry, string $lang): bool
    {
        return $entry['kind'] === 'word' && self::answerForm($entry, $lang) !== '';
    }

    public static function question(array $order, array $pool, string $lang, Randomizer $random, array $confused = []): ?array
    {
        $byId = array_column($pool, null, 'id');
        foreach ($order as $id) {
            if (isset($byId[$id]) && self::accepts($byId[$id], $lang)) {
                return ['target' => $id];
            }
        }

        return null;
    }

    public static function correct(array $question, array $target, array $pool, string $response, string $lang): bool
    {
        return self::check($response, self::accepted($pool, $target, $lang), $lang)['correct'];
    }

    /**
     * Загаданное: только слова — фразу набирать на экранной клавиатуре долго,
     * а проверяется она по-другому (порядок слов).
     *
     * @param list<array{id: int, kind: string, arabic_plain: string, translation_ru: string}> $pool
     * @param list<int> $recent
     */
    public static function pick(array $pool, array $recent, Randomizer $random, string $lang = 'ar'): ?int
    {
        $words = array_values(array_filter($pool, static fn(array $e): bool => self::accepts($e, $lang)));

        return Queue::order($words, $recent, $random)[0]['id'] ?? null;
    }

    /**
     * Ответы, которые засчитываются за $target, без повторов. Учит арабский —
     * арабские формы всех записей с тем же переводом; учит русский — переводы
     * всех записей с той же арабской формой.
     *
     * @param list<array{id: int, arabic_plain: string, translation_ru: string}> $pool
     * @param array{arabic_plain: string, translation_ru: string} $target
     * @return list<string>
     */
    public static function accepted(array $pool, array $target, string $lang = 'ar'): array
    {
        $forms = [self::answerForm($target, $lang)];

        foreach ($pool as $entry) {
            $same = $lang === 'ru'
                ? $entry['arabic_plain'] === $target['arabic_plain']
                : Choice::translationKey($entry['translation_ru']) === Choice::translationKey($target['translation_ru']);
            if ($same) {
                $forms[] = self::answerForm($entry, $lang);
            }
        }

        return array_values(array_unique(array_filter($forms, static fn(string $f): bool => $f !== '')));
    }

    /** Форма ответа записи на изучаемом языке. */
    private static function answerForm(array $entry, string $lang): string
    {
        return $lang === 'ru' ? self::formRu($entry['translation_ru']) : self::form($entry['arabic_plain']);
    }

    /** Русская форма для сравнения: строчные, ё = е, только кириллица и одиночные пробелы. */
    public static function formRu(string $text): string
    {
        $text = str_replace(mb_chr(0x0451), mb_chr(0x0435), mb_strtolower($text));
        $letters = preg_replace('/[^\x{0430}-\x{044F}\s]+/u', ' ', $text) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $letters) ?? '');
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
     * @param list<string> $accepted формы верных ответов (form() или formRu())
     * @return array{correct: bool, letters: list<array{char: string, state: 'ok'|'wrong'|'extra'|'missing'}>}
     */
    public static function check(string $typed, array $accepted, string $lang = 'ar'): array
    {
        $typed = $lang === 'ru' ? self::formRu($typed) : self::form($typed);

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
