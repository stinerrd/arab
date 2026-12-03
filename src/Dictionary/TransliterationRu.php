<?php

declare(strict_types=1);

namespace Arab\Dictionary;

use Arab\Text;

/**
 * Транскрипция русского латиницей с ударением: «я́блоко» → «yábloko», «всё в
 * порядке?» → «vsyo v poryádke?». Ударение — акут над ударной гласной:
 * готовой буквой (á é í ó ú ý) или комбинируемым U+0301 после гласной.
 */
final class TransliterationRu
{
    public const MAX = 300;

    /** Гласная + U+0301 → готовая буква: так одинаково хранится и ищется. */
    private const COMPOSE = [
        'a' => 0x00E1, 'e' => 0x00E9, 'i' => 0x00ED, 'o' => 0x00F3, 'u' => 0x00FA, 'y' => 0x00FD,
        'A' => 0x00C1, 'E' => 0x00C9, 'I' => 0x00CD, 'O' => 0x00D3, 'U' => 0x00DA, 'Y' => 0x00DD,
    ];

    /**
     * Строка в допустимом виде или null: только латиница (с ударными гласными),
     * пробелы, апостроф, дефис и знаки ?!.,; — не длиннее MAX.
     */
    public static function clean(mixed $value): ?string
    {
        $value = Text::nullable($value);
        if ($value === null) {
            return null;
        }

        $acute = mb_chr(0x0301);
        foreach (self::COMPOSE as $vowel => $code) {
            $value = str_replace($vowel . $acute, mb_chr($code), $value);
        }

        $ok = preg_match("/^[a-zA-Z\\x{00C1}\\x{00C9}\\x{00CD}\\x{00D3}\\x{00DA}\\x{00DD}\\x{00E1}\\x{00E9}\\x{00ED}\\x{00F3}\\x{00FA}\\x{00FD}\\x{0301} '\\-?!.,;]+$/u", $value) === 1
            && preg_match('/[a-zA-Z]/', $value) === 1;

        return $ok && mb_strlen($value) <= self::MAX ? $value : null;
    }

    /** Без ударений — для search_text: «yábloko» находится и по «yabloko». */
    public static function plain(?string $value): string
    {
        return Text::key(str_replace(mb_chr(0x0301), '', (string) $value));
    }

    /** Как объяснить формат модели — одно описание для автозаполнения и дозаполнения. */
    public const FORMAT = <<<'TXT'
        Russian transcription in Latin letters with the stress mark: an acute accent on the stressed vowel
        (á é í ó ú ý), one per word of two or more syllables. Use ya, yo, yu, ye at the start of a word and
        after vowels or soft/hard signs, otherwise a, o, u, e; ё is always written yo (stressed: yó);
        zh, kh, ts, ch, sh, shch, y for й and ы; ' for the soft sign; drop the hard sign.
        Keep the punctuation of the Russian text (?!.,;). Latin letters, spaces, apostrophe, hyphen only.
        Examples: яблоко → yábloko; всё в порядке? → vsyo v poryádke?; дождь → dozhd'; ёлка → yólka.
        TXT;
}
