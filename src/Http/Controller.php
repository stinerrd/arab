<?php

declare(strict_types=1);

namespace Arab\Http;

use Arab\Audio\Ffmpeg;
use Arab\Audio\GeminiSpeech;
use Arab\Audio\Recordings;
use Arab\Audio\TtsCache;
use Arab\Config;
use Arab\Dictionary\Categories;
use Arab\Dictionary\Entries;
use Arab\Dictionary\Variants;
use PDO;

abstract class Controller
{
    private ?Categories $categories = null;
    private ?Entries $entries = null;
    private ?Variants $variants = null;
    private ?Recordings $recordings = null;
    private ?TtsCache $tts = null;

    public function __construct(
        protected readonly string $owner,
        protected readonly PDO $pdo,
    ) {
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

        $owner = $this->owner;
        $tts = $this->tts();

        register_shutdown_function(static function () use ($tts, $owner, $entryId): void {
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
                foreach ($tts->textsForEntry($owner, $entryId) as [$text, $style]) {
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
