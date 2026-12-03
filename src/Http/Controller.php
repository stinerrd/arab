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
use Arab\Suggest\SuggestException;
use PDO;

abstract class Controller
{
    private ?Categories $categories = null;
    private ?Entries $entries = null;
    private ?Variants $variants = null;
    private ?Recordings $recordings = null;
    private ?TtsCache $tts = null;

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
        return $this->entries ??= new Entries($this->pdo, $this->categories(), Config::ttsModel());
    }

    protected function variants(): Variants
    {
        return $this->variants ??= new Variants($this->pdo, $this->entries());
    }

    protected function recordings(): Recordings
    {
        return $this->recordings ??= new Recordings($this->pdo, Config::audioDir(), new Ffmpeg());
    }

    protected function tts(): TtsCache
    {
        $key = Config::geminiApiKey();

        return $this->tts ??= new TtsCache(
            $this->pdo,
            Config::audioDir(),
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
                foreach ($tts->textsForEntry($entryId) as [$text, $style]) {
                    $tts->ensure($text, $style, time());
                }
            } catch (\Throwable $e) {
                error_log('arab: синтез после сохранения: ' . $e->getMessage());
            }
        });
    }

    /**
     * Звук слова, как у кнопки 🔊: запись носителя, иначе синтез из кэша,
     * иначе null — тогда браузер читает своим голосом.
     *
     * @param array<string, mixed> $entry
     */
    protected function audioUrl(array $entry): ?string
    {
        $recording = $this->recordings()->firstForEntries([(int) $entry['id']])[(int) $entry['id']] ?? null;
        if ($recording !== null) {
            return '/audio/recordings/' . $recording;
        }

        $tts = $this->tts()->cached([[(string) $entry['arabic'], null]])['|' . $entry['arabic']] ?? null;

        return $tts !== null ? '/audio/tts/' . $tts : null;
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
