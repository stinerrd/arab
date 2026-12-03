<?php

declare(strict_types=1);

namespace Arab\Audio;

use Arab\ArabicText;
use Arab\Practice\Typing;

/**
 * Совпадает ли услышанное с тем, что просили прочитать. Сравниваются только
 * арабские буквы: огласовки распознавание расставляет само, пробелы и знаки
 * не важны. Та марбута/ха и алиф максура/йа сводятся вместе — распознавание
 * пишет их как придётся, а звучат они одинаково в паузе.
 *
 * Латиница в услышанном — почти всегда зачитанная вслух инструкция; такая
 * запись не годится, даже если слово в ней есть.
 *
 * Русский сравнивается по Typing::formRu — как ответ в «напиши по-русски»:
 * без регистра, ё = е, без знаков препинания; пробелы тоже не важны.
 * Совпадать должно точно, как у литературного арабского.
 */
final class SpokenMatch
{
    public static function letters(string $text): string
    {
        $plain = ArabicText::plain($text);
        $plain = strtr($plain, [
            mb_chr(0x0629) => mb_chr(0x0647),
            mb_chr(0x0649) => mb_chr(0x064A),
            mb_chr(0x0624) => mb_chr(0x0621),
            mb_chr(0x0626) => mb_chr(0x0621),
        ]);

        return (string) preg_replace('/[^\x{0621}-\x{064A}]/u', '', $plain);
    }

    /**
     * @param bool $dialect вариант диалекта: произношение законно отличается от
     *                      написания (ق → ء, ث → ت), поэтому допускается
     *                      небольшое расхождение
     */
    public static function matches(string $expected, string $heard, bool $dialect, string $lang = 'ar'): bool
    {
        if (preg_match('/[A-Za-z]{3,}/', $heard) === 1) {
            return false;
        }

        if ($lang === 'ru') {
            $a = self::russian($expected);

            return $a !== '' && $a === self::russian($heard);
        }

        $a = self::letters($expected);
        $b = self::letters($heard);

        if ($a === '' || $b === '') {
            return false;
        }

        if (!$dialect) {
            return $a === $b;
        }

        $distance = self::distance(mb_str_split($a), mb_str_split($b));

        return $distance <= max(1, intdiv(mb_strlen($a), 4));
    }

    public static function russian(string $text): string
    {
        return str_replace(' ', '', Typing::formRu($text));
    }

    /**
     * Левенштейн по символам (levenshtein() в PHP считает байты).
     *
     * @param list<string> $a
     * @param list<string> $b
     */
    private static function distance(array $a, array $b): int
    {
        $previous = range(0, count($b));

        foreach ($a as $i => $charA) {
            $current = [$i + 1];
            foreach ($b as $j => $charB) {
                $current[] = min($previous[$j + 1] + 1, $current[$j] + 1, $previous[$j] + ($charA === $charB ? 0 : 1));
            }
            $previous = $current;
        }

        return $previous[count($b)];
    }
}
