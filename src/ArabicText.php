<?php

declare(strict_types=1);

namespace Arab;

/**
 * Нормализация арабского текста.
 *
 * Символы задаются только числовыми кодами: огласовки и татвиль невидимы, и
 * буквальный символ в исходнике выглядит как пустая строка.
 */
final class ArabicText
{
    /**
     * Огласовки и прочие надстрочные знаки: харакат U+064B–U+065F,
     * надстрочный алиф U+0670, коранические знаки U+0610–U+061A и
     * U+06D6–U+06ED, татвиль U+0640.
     */
    private const MARKS = '/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{0640}]/u';

    /** Собственно харакат — по ним решается, «огласовано» ли слово. */
    private const HARAKAT = '/[\x{064B}-\x{0652}]/u';

    private const LETTER = '/\p{Arabic}/u';

    /**
     * Форма для поиска, дублей и сравнения ответов: без огласовок и
     * татвиля, أ إ آ ٱ приведены к ا. Показывается всегда исходный текст.
     */
    public static function plain(?string $text): string
    {
        $text = (string) preg_replace(self::MARKS, '', (string) $text);
        $text = strtr($text, self::alifMap());

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    public static function hasHarakat(?string $text): bool
    {
        return preg_match(self::HARAKAT, (string) $text) === 1;
    }

    public static function containsArabic(?string $text): bool
    {
        return preg_match(self::LETTER, (string) $text) === 1;
    }

    /**
     * Корень как цепочка букв: «ك ت ب», «ك-ت-ب», «كَتَبَ» → «كتب».
     * Пустой ввод — null.
     */
    public static function root(?string $text): ?string
    {
        $plain = self::plain($text);
        $letters = (string) preg_replace('/[^\p{Arabic}]/u', '', $plain);

        return $letters === '' ? null : $letters;
    }

    /** @return array<string, string> */
    private static function alifMap(): array
    {
        static $map = null;

        if ($map === null) {
            $alif = mb_chr(0x0627, 'UTF-8');
            $map = [];
            foreach ([0x0623, 0x0625, 0x0622, 0x0671] as $code) {
                $map[mb_chr($code, 'UTF-8')] = $alif;
            }
        }

        return $map;
    }
}
