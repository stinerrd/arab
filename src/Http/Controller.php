<?php

declare(strict_types=1);

namespace Arab\Http;

use Arab\Audio\Ffmpeg;
use Arab\Audio\GeminiSpeech;
use Arab\Audio\Recordings;
use Arab\Audio\TtsCache;
use Arab\Config;
use Arab\Dictionary\Categories;
use Arab\StudyLanguage;
use Arab\Dictionary\Entries;
use Arab\Dictionary\Variants;
use Arab\Suggest\CategoryTranslator;
use Arab\Suggest\Gemini;
use Arab\Suggest\Quota;
use Arab\Suggest\RussianTransliterator;
use Arab\Suggest\SuggestException;
use Arab\Practice\Exercises;
use Arab\Practice\Queue;
use Arab\Progress\Answers;
use Arab\Progress\Day;
use Arab\Progress\Picker;
use Arab\Progress\Score;
use Arab\Progress\Settings;
use PDO;
use Random\Randomizer;

abstract class Controller
{
    private ?Categories $categories = null;
    private ?Entries $entries = null;
    private ?Variants $variants = null;
    private ?Recordings $recordings = null;
    private ?TtsCache $tts = null;
    private ?Answers $answers = null;
    /** @var list<array<string, mixed>>|null */
    private ?array $catalog = null;

    /**
     * $userName — имя (Remote-User), пишется в created_by новых записей и
     * категорий; словарь общий, по нему ничего не фильтруется. $userId —
     * user.id того же пользователя, по нему настройки.
     */
    public function __construct(
        protected readonly string $userName,
        protected readonly PDO $pdo,
        protected readonly int $userId,
    ) {
    }

    /** Какой язык учит вошедший: ar — ответы арабские, ru — русские (StudyLanguage). */
    protected function studyLang(): string
    {
        return StudyLanguage::current();
    }

    protected function categories(): Categories
    {
        return $this->categories ??= new Categories($this->pdo);
    }

    protected function entries(): Entries
    {
        return $this->entries ??= new Entries($this->pdo, $this->categories(), Config::ttsModel(), $this->studyLang());
    }

    protected function variants(): Variants
    {
        return $this->variants ??= new Variants($this->pdo, $this->entries());
    }

    protected function answers(): Answers
    {
        return $this->answers ??= new Answers($this->pdo, Day::zone());
    }

    /** @return list<array<string, mixed>> Exercises::catalog */
    protected function exerciseCatalog(): array
    {
        return $this->catalog ??= Exercises::catalog($this->pdo);
    }

    /**
     * Порядок загадывания упражнения $code по прогрессу вошедшего
     * (Progress\Picker) и кого он путал с кем.
     *
     * @param list<array<string, mixed>> $pool practicePool
     * @param list<int> $recent
     * @return array{order: list<int>, confused: array<int, list<int>>}
     */
    protected function practiceOrder(string $code, array $pool, array $recent, Randomizer $random): array
    {
        $exercise = Exercises::find($this->exerciseCatalog(), $code);
        $class = Exercises::CLASSES[$code];
        $candidates = [];

        foreach ($pool as $entry) {
            if (($exercise === null || Score::appliesTo($exercise, (string) $entry['kind'])) && $class::accepts($entry, $this->studyLang())) {
                $candidates[] = (int) $entry['id'];
            }
        }

        if ($exercise === null) {
            return ['order' => Queue::demote($random->shuffleArray($candidates), $recent), 'confused' => []];
        }

        $order = Picker::order(
            $candidates,
            $this->answers()->forExercise($this->userId, (int) $exercise['id']),
            $this->answers()->firstAnswered($this->userId),
            $recent,
            time(),
            Day::zone(),
            Settings::required($this->pdo, $this->userId),
            Settings::newPerDay($this->pdo, $this->userId),
            $random,
        );

        return ['order' => $order, 'confused' => $this->answers()->confusions($this->userId, (int) $exercise['id'])];
    }

    /**
     * Ответ в журнал и прогресс — один раз на вопрос, в первый решающий
     * момент. $askedAtMs — когда вопрос показан (в состоянии сессии).
     */
    protected function recordAnswer(string $code, int $entryId, string $result, ?int $chosenEntryId, ?int $askedAtMs): void
    {
        $exercise = Exercises::find($this->exerciseCatalog(), $code);
        if ($exercise === null) {
            return;
        }

        $this->answers()->record(
            $this->userId,
            $entryId,
            (int) $exercise['id'],
            $result,
            $chosenEntryId,
            $askedAtMs === null ? null : self::nowMs() - $askedAtMs,
            time(),
            Settings::required($this->pdo, $this->userId),
        );
    }

    protected static function nowMs(): int
    {
        return (int) (microtime(true) * 1000);
    }

    protected function recordings(): Recordings
    {
        return $this->recordings ??= new Recordings($this->pdo, new Ffmpeg());
    }

    protected function tts(): TtsCache
    {
        $key = Config::geminiApiKey();

        return $this->tts ??= new TtsCache(
            $this->pdo,
            Config::ttsModel(),
            new Ffmpeg(),
            $key === null ? null : new GeminiSpeech($key, Config::ttsModel(), Config::sttModel()),
        );
    }

    /**
     * Озвучить тексты слова после того, как ответ ушёл браузеру: сохранение
     * не ждёт синтеза. Сессия закрывается раньше, иначе её блокировка держала
     * бы следующий запрос до конца синтеза. Под `php -S` (нет
     * fastcgi_finish_request) синтез идёт перед отдачей ответа.
     */
    protected function synthesizeAfterResponse(int $entryId): void
    {
        if (Config::geminiApiKey() === null) {
            return;
        }

        $tts = $this->tts();

        register_shutdown_function(static function () use ($tts, $entryId): void {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            ignore_user_abort(true);
            // Текстов у слова несколько, на каждый до TtsCache::ATTEMPTS синтезов.
            set_time_limit(600);

            try {
                foreach ($tts->textsForEntry($entryId) as [$text, $style, $lang]) {
                    $tts->ensure($text, $style, time(), false, $lang);
                }
            } catch (\Throwable $e) {
                error_log('arab: синтез после сохранения: ' . $e->getMessage());
            }
        });
    }

    /**
     * Звук слова (ar) или его русского перевода (ru), как у кнопки 🔊:
     * запись носителя, иначе синтез из кэша, иначе null — тогда браузер
     * читает своим голосом.
     *
     * @param array<string, mixed> $entry
     */
    protected function audioUrl(array $entry, string $lang = TtsCache::AR): ?string
    {
        $ru = $lang === TtsCache::RU;
        $recording = $this->recordings()->firstForEntries([(int) $entry['id']], $ru ? 'translation' : 'arabic')[(int) $entry['id']] ?? null;
        if ($recording !== null) {
            return '/audio/recordings/' . $recording;
        }

        $text = (string) ($ru ? $entry['translation_ru'] : $entry['arabic']);
        $tts = $this->tts()->cached([[$text, null, $lang]])[TtsCache::ref($text, null, $lang)] ?? null;

        return $tts !== null ? '/audio/tts/' . $tts : null;
    }

    /**
     * 🔊 после ответа в упражнении — слово на изучаемом языке: учит арабский
     * — арабское, учит русский — русский перевод.
     *
     * @param array<string, mixed> $entry
     * @return array{speak: string, speak_lang: string, audio: ?string}
     */
    protected function resultSound(array $entry): array
    {
        $ru = $this->studyLang() === StudyLanguage::RU;

        return [
            'speak' => (string) ($ru ? $entry['translation_ru'] : $entry['arabic']),
            'speak_lang' => $ru ? 'ru' : 'ar',
            'audio' => $this->audioUrl($entry, $ru ? TtsCache::RU : TtsCache::AR),
        ];
    }

    /**
     * Арабские имена категориям, у которых есть только русское. Нет ключа,
     * исчерпан дневной лимит или модель не ответила — категории остаются как
     * есть. Имя, которое уже занято другой категорией, пропускается.
     *
     * @param list<int>|null $ids только эти; null — все без арабского имени
     * @return int сколько категорий получили арабское имя
     */
    protected function translateCategories(?array $ids = null): int
    {
        $key = Config::geminiApiKey();
        $missing = $this->categories()->missingArabic($ids);

        if ($key === null || $missing === [] || !(new Quota($this->pdo))->take($this->userId, Config::suggestDailyLimit(), date('Y-m-d'))) {
            return 0;
        }

        try {
            return (new CategoryTranslator(new Gemini($key, Config::geminiModels())))->fill($this->categories(), $ids);
        } catch (SuggestException $e) {
            error_log('arab: перевод категорий: ' . $e->getMessage());

            return 0;
        }
    }

    /** То же, но после ответа браузеру: сохранение слова не ждёт модель. */
    protected function translateCategoriesAfterResponse(): void
    {
        if (Config::geminiApiKey() === null || $this->categories()->missingArabic() === []) {
            return;
        }

        register_shutdown_function(function (): void {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            ignore_user_abort(true);

            try {
                $this->translateCategories();
            } catch (\Throwable $e) {
                error_log('arab: перевод категорий после сохранения: ' . $e->getMessage());
            }
        });
    }

    /**
     * Транскрипция русского перевода, если человек её не ввёл, — после
     * ответа браузеру, из того же дневного лимита, что автозаполнение.
     */
    protected function transliterateRussianAfterResponse(int $entryId): void
    {
        $key = Config::geminiApiKey();
        if ($key === null || $this->entries()->missingTransliterationRu([$entryId]) === []) {
            return;
        }

        register_shutdown_function(function () use ($key, $entryId): void {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            ignore_user_abort(true);

            try {
                if ((new Quota($this->pdo))->take($this->userId, Config::suggestDailyLimit(), date('Y-m-d'))) {
                    (new RussianTransliterator(new Gemini($key, Config::geminiModels())))->fill($this->entries(), [$entryId]);
                }
            } catch (\Throwable $e) {
                error_log('arab: транскрипция русского после сохранения: ' . $e->getMessage());
            }
        });
    }

    protected function wantsJson(): bool
    {
        return str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
    }

    /** @return array<string, mixed> */
    protected function post(): array
    {
        return $_POST;
    }

    protected function postString(string $name): ?string
    {
        $value = $_POST[$name] ?? null;

        return is_string($value) ? $value : null;
    }
}
