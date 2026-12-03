<?php

declare(strict_types=1);

namespace Arab\Tests;

use Arab\Dictionary\Grammar;
use Arab\I18n;
use PHPUnit\Framework\TestCase;

/**
 * Каталог перевода и его полнота: русский текст интерфейса идёт только через
 * t(), у каждой строки есть арабский перевод с теми же подстановками.
 */
final class I18nTest extends TestCase
{
    private const ROOT = __DIR__ . '/..';

    protected function tearDown(): void
    {
        I18n::setLang('ru');
    }

    /** @return list<string> */
    private static function templates(): array
    {
        $files = glob(self::ROOT . '/templates/*.php') ?: [];

        return [...$files, ...(glob(self::ROOT . '/templates/*/*.php') ?: [])];
    }

    /** Строковый литерал в одинарных кавычках (без самих кавычек). */
    private const LITERAL = "'((?:[^'\\\\]|\\\\.)*)'";

    /** Комментарии PHP и JS — в них русский можно. */
    private static function withoutComments(string $code): string
    {
        $code = preg_replace('#/\*.*?\*/#s', '', $code) ?? $code;

        return preg_replace('#(^|\s)//[^\n]*#', '$1', $code) ?? $code;
    }

    /** @return list<string> ключи t('…') и формы plural('…','…','…') в коде */
    private static function keys(string $code, string $call): array
    {
        $l = self::LITERAL;
        preg_match_all('#' . $call . 't\(' . $l . '#u', $code, $t);
        preg_match_all('#' . $call . 'plural\([^,]+,\s*' . $l . ',\s*' . $l . ',\s*' . $l . '\)#u', $code, $p);

        $keys = array_map('stripslashes', $t[1]);
        foreach ($p[1] as $i => $one) {
            $keys[] = $one . '|' . $p[2][$i] . '|' . $p[3][$i];
        }

        return $keys;
    }

    /** Код без комментариев и без аргументов t()/plural() — русского в нём быть не должно. */
    private static function leftovers(string $code, string $call): array
    {
        $l = self::LITERAL;
        $code = self::withoutComments($code);
        $code = preg_replace('#' . $call . 't\(' . $l . '#u', '', $code) ?? $code;
        $code = preg_replace('#' . $call . 'plural\([^,]+,\s*' . $l . ',\s*' . $l . ',\s*' . $l . '\)#u', '', $code) ?? $code;

        $found = [];
        foreach (explode("\n", $code) as $line) {
            if (preg_match('/\p{Cyrillic}/u', $line) === 1) {
                $found[] = trim($line);
            }
        }

        return $found;
    }

    public function testTemplatesHaveNoRussianOutsideT(): void
    {
        $found = [];
        foreach (self::templates() as $file) {
            foreach (self::leftovers((string) file_get_contents($file), '(?:View|I18n)::') as $line) {
                $found[] = basename(dirname($file)) . '/' . basename($file) . ': ' . $line;
            }
        }

        self::assertSame([], $found);
    }

    public function testAppJsHasNoRussianOutsideT(): void
    {
        $js = (string) file_get_contents(self::ROOT . '/public/assets/app.js');

        self::assertSame([], self::leftovers($js, '\b'));
    }

    public function testJsKeysAreExactlyWhatAppJsUses(): void
    {
        $js = self::withoutComments((string) file_get_contents(self::ROOT . '/public/assets/app.js'));
        $used = array_values(array_unique(self::keys($js, '\b')));
        sort($used);
        $listed = I18n::JS;
        sort($listed);

        self::assertSame($used, $listed);
    }

    /** @return list<string> все ключи, которые должны быть в каталоге */
    private static function requiredKeys(): array
    {
        $keys = [];
        foreach (self::templates() as $file) {
            $keys = [...$keys, ...self::keys(self::withoutComments((string) file_get_contents($file)), '(?:View|I18n)::')];
        }
        // Без GLOB_BRACE: в musl (Alpine) его нет.
        foreach ([...(glob(self::ROOT . '/src/*.php') ?: []), ...(glob(self::ROOT . '/src/*/*.php') ?: [])] as $file) {
            $keys = [...$keys, ...self::keys(self::withoutComments((string) file_get_contents($file)), 'I18n::')];
            $keys = [...$keys, ...self::messages((string) file_get_contents($file))];
        }
        $keys = [...$keys, ...I18n::JS, ...I18n::DATA, ...array_values(Grammar::KINDS), ...array_values(Grammar::PARTS_OF_SPEECH), ...array_values(Grammar::GENDERS)];

        return array_values(array_unique($keys));
    }

    /**
     * Сообщения для человека в src: тексты исключений, flash, ошибок JSON,
     * заголовков страниц — их переводят при показе, ключ — литерал целиком.
     *
     * @return list<string>
     */
    private static function messages(string $code): array
    {
        $l = self::LITERAL;
        // Только литерал целиком (за ним «)», «]» или «,»): склейки — служебные
        // сообщения для журнала, пользователю они не показываются.
        $end = '(?=\s*[),\]])';
        preg_match_all('#(?:DomainException|SuggestException|AudioException|flash|fail|View::error|View::page)\((?:\d+,\s*)?(?:\'[a-z/_]+\',\s*)?' . $l . $end . '#u', $code, $calls);
        preg_match_all("#'error'\\s*=>\\s*" . $l . $end . '#u', $code, $json);

        return array_values(array_filter(
            array_map('stripslashes', [...$calls[1], ...$json[1]]),
            static fn(string $s): bool => preg_match('/\p{Cyrillic}/u', $s) === 1,
        ));
    }

    public function testEveryKeyIsTranslated(): void
    {
        $catalog = I18n::catalog();
        $missing = array_values(array_filter(self::requiredKeys(), static fn(string $k): bool => !isset($catalog[$k])));

        self::assertSame([], $missing);
    }

    public function testCatalogEntriesAreArabicWithSamePlaceholders(): void
    {
        foreach (I18n::catalog() as $ru => $ar) {
            $forms = is_array($ar) ? $ar : [$ar];
            if (is_array($ar)) {
                self::assertCount(4, $ar, "{$ru}: формы 1, 2, 0 и 3–10, 11+");
                self::assertCount(3, explode('|', $ru), "{$ru}: ключ — «одно|несколько|много»");
            }
            preg_match_all('/\{\w+\}/', $ru, $want);
            foreach ($forms as $form) {
                self::assertMatchesRegularExpression('/\p{Arabic}/u', $form, $ru);
                // Русское слово-пример из ключа («оружие / سلاح») остаётся как есть.
                preg_match_all('/\p{Cyrillic}+/u', $ru, $examples);
                self::assertDoesNotMatchRegularExpression('/\p{Cyrillic}/u', str_replace($examples[0], '', $form), $ru);
                preg_match_all('/\{\w+\}/', $form, $got);
                self::assertEqualsCanonicalizing($want[0], $got[0], "{$ru}: подстановки");
            }
        }
    }

    public function testCatalogIsNotOrphaned(): void
    {
        $required = array_flip(self::requiredKeys());
        $orphans = array_values(array_filter(array_keys(I18n::catalog()), static fn(string $k): bool => !isset($required[$k])));

        self::assertSame([], $orphans, 'переводы строк, которых в коде больше нет');
    }

    public function testTranslateWithParamsAndFallback(): void
    {
        self::assertSame('Верно 2 из 5', I18n::t('Верно {right} из {total}', ['right' => 2, 'total' => 5]));
        self::assertSame('нет в каталоге', I18n::t('нет в каталоге'));

        I18n::setLang('ar');
        self::assertSame('нет в каталоге', I18n::t('нет в каталоге'));
        self::assertMatchesRegularExpression('/\p{Arabic}.*2.*5|\p{Arabic}.*5.*2/u', I18n::t('Верно {right} из {total}', ['right' => 2, 'total' => 5]));
    }

    public function testPluralRules(): void
    {
        self::assertSame(['слово', 'слова', 'слов', 'слов', 'слово'], array_map(
            static fn(int $n): string => I18n::plural($n, 'слово', 'слова', 'слов'),
            [1, 2, 5, 11, 21],
        ));

        I18n::setLang('ar');
        $forms = I18n::catalog()['слово|слова|слов'];
        self::assertSame([$forms[2], $forms[0], $forms[1], $forms[2], $forms[2], $forms[3], $forms[3], $forms[2]], array_map(
            static fn(int $n): string => I18n::plural($n, 'слово', 'слова', 'слов'),
            [0, 1, 2, 3, 10, 11, 100, 103],
        ));
    }

    public function testUnknownLanguageFallsBackToRussian(): void
    {
        I18n::setLang('xx');
        self::assertSame('ru', I18n::lang());
        self::assertFalse(I18n::isRtl());
    }
}
