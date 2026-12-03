<?php

declare(strict_types=1);

namespace Arab;

use PDO;

/**
 * Какой язык пользователь учит: user_setting study_lang. Словарь общий,
 * упражнения строятся по нему в обе стороны: учит арабский — дано русское,
 * ответ арабский; учит русский — наоборот, с русской клавиатурой.
 */
final class StudyLanguage
{
    public const AR = 'ar';
    public const RU = 'ru';
    public const ALL = [self::AR, self::RU];

    private const SETTING = 'study_lang';

    private static string $current = self::AR;

    /** Язык вошедшего на весь запрос — Router, как I18n::load. */
    public static function load(PDO $pdo, int $userId): void
    {
        self::$current = self::of($pdo, $userId);
    }

    public static function current(): string
    {
        return self::$current;
    }

    public static function of(PDO $pdo, int $userId): string
    {
        $value = (new UserSettings($pdo))->get($userId, self::SETTING);

        return in_array($value, self::ALL, true) ? $value : self::AR;
    }

    public static function save(PDO $pdo, int $userId, string $lang): void
    {
        self::$current = in_array($lang, self::ALL, true) ? $lang : self::AR;
        (new UserSettings($pdo))->set($userId, self::SETTING, self::$current);
    }

    /** Другой язык пары: на нём вопрос, когда учат $lang. */
    public static function other(string $lang): string
    {
        return $lang === self::RU ? self::AR : self::RU;
    }
}
