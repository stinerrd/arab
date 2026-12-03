<?php

declare(strict_types=1);

namespace Arab;

use PDO;

/**
 * Язык интерфейса: русский (исходный) или арабский.
 *
 * Ключ перевода — сама русская строка: шаблоны читаются как есть, а чего нет
 * в каталоге, то показывается по-русски, а не пустым местом. Каталог —
 * lang/ar.php. Подстановки — {имя}: «Верно {right} из {total}».
 *
 * Каталог — данные, не код: арабский в нём — обычным текстом, с
 * огласовками (правило «арабское в коде — числовыми кодами» к нему не
 * относится). Целостность сторожит I18nTest: у каждой строки шаблона и
 * app.js есть перевод, подстановки совпадают, огласовки не потерялись.
 *
 * Язык хранится в setting (ui_lang) — один на все устройства.
 */
final class I18n
{
    public const LANGS = ['ru', 'ar'];

    /**
     * Строки, которые нужны app.js; уходят в data-i18n на <body>. I18nTest
     * сверяет список с вызовами t('…') в app.js.
     */
    public const JS = [
        'Найти или создать: оружие / {example}',
        'Найти или создать категорию',
        '{name} (новая)',
        'Создать «{name}»',
        'Заполнено — проверь подсвеченные поля перед сохранением.',
        'Другие значения: {list}',
        'Введи слово по-арабски или перевод на русский.',
        'Спрашиваю Gemini… обычно несколько секунд, иногда до минуты.',
        'Не получилось ({status}).',
        'Нет связи с сервером.',
        '● Записать с микрофона',
        'Сохранить запись',
        'Нет доступа к микрофону.',
        '● Записать заново',
        'Послушай и сохрани.',
        '■ Остановить',
        'Идёт запись…',
        'Сохраняю…',
        'Не сохранилось ({status}).',
        'Верно {right} из {total}',
        'Верно, с подсказкой',
        'Верно!',
        'Неверно',
        'Не проверилось ({status}).',
        'пробел',
        'Показать слово по-арабски (подсказка)',
        'С первой попытки {right} из {total}',
        'Ответ',
    ];

    /** Строки из базы, которые показываются как есть: имена диалектов. */
    public const DATA = ['египетский', 'левантийский'];
    private const SETTING = 'ui_lang';

    private static string $lang = 'ru';

    /** @var array<string, string|list<string>>|null */
    private static ?array $catalog = null;

    public static function lang(): string
    {
        return self::$lang;
    }

    public static function setLang(string $lang): void
    {
        self::$lang = in_array($lang, self::LANGS, true) ? $lang : 'ru';
    }

    /** Имя языка на нём самом — для переключателя. */
    public static function name(string $lang): string
    {
        // «العربية» — числовыми кодами: правило проекта для арабского в коде.
        return $lang === 'ar'
            ? implode('', array_map('mb_chr', [0x0627, 0x0644, 0x0639, 0x0631, 0x0628, 0x064A, 0x0629]))
            : 'Русский';
    }

    public static function isRtl(): bool
    {
        return self::$lang === 'ar';
    }

    public static function load(PDO $pdo, string $owner): void
    {
        $st = $pdo->prepare('SELECT value FROM setting WHERE owner = ? AND name = ?');
        $st->execute([$owner, self::SETTING]);
        $value = json_decode((string) $st->fetchColumn(), true);

        self::setLang(is_string($value) ? $value : 'ru');
    }

    public static function save(PDO $pdo, string $owner, string $lang): void
    {
        self::setLang($lang);
        $pdo->prepare(
            'INSERT INTO setting (owner, name, value) VALUES (?, ?, ?)
             ON CONFLICT (owner, name) DO UPDATE SET value = excluded.value'
        )->execute([$owner, self::SETTING, json_encode(self::$lang)]);
    }

    /**
     * Перевод строки; без перевода — сама строка. Текст, не найденный в
     * каталоге целиком, не трогается — так через t() безопасно пропускать и
     * готовые сообщения с уже подставленными именами.
     *
     * @param array<string, string|int> $params
     */
    public static function t(string $ru, array $params = []): string
    {
        $text = $ru;
        if (self::$lang === 'ar') {
            $found = self::catalog()[$ru] ?? null;
            $text = is_string($found) ? $found : $ru;
        }

        if ($params === []) {
            return $text;
        }

        $replace = [];
        foreach ($params as $name => $value) {
            $replace['{' . $name . '}'] = (string) $value;
        }

        return strtr($text, $replace);
    }

    /**
     * Слово при числе. По-русски — 1 слово, 2 слова, 5 слов; по-арабски —
     * формы из каталога по ключу «одно|несколько|много»: [1, 2, 0 и 3–10, 11+].
     */
    public static function plural(int $n, string $one, string $few, string $many): string
    {
        if (self::$lang === 'ar') {
            $forms = self::catalog()[$one . '|' . $few . '|' . $many] ?? null;
            if (is_array($forms) && count($forms) === 4) {
                $mod100 = $n % 100;

                return match (true) {
                    $n === 1 => $forms[0],
                    $n === 2 => $forms[1],
                    $n === 0, $mod100 >= 3 && $mod100 <= 10 => $forms[2],
                    default => $forms[3],
                };
            }
        }

        $mod10 = $n % 10;
        $mod100 = $n % 100;

        return match (true) {
            $mod10 === 1 && $mod100 !== 11 => $one,
            $mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14) => $few,
            default => $many,
        };
    }

    /**
     * Переводы для app.js: только нужные ему строки.
     *
     * @param list<string> $keys
     * @return array<string, string>
     */
    public static function subset(array $keys): array
    {
        $result = [];
        foreach ($keys as $key) {
            $result[$key] = self::t($key);
        }

        return $result;
    }

    /** @return array<string, string|list<string>> */
    public static function catalog(): array
    {
        return self::$catalog ??= require dirname(__DIR__) . '/lang/ar.php';
    }
}
