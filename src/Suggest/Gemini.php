<?php

declare(strict_types=1);

namespace Arab\Suggest;

use Arab\I18n;

/**
 * Gemini API (generateContent) с ответом по JSON-схеме.
 *
 * Модели при нагрузке отвечают 503 или по минуте держат запрос в очереди,
 * поэтому моделей несколько: при 429/5xx или таймауте пробуется следующая, а
 * у последней — ещё одна попытка. Все попытки укладываются в общий бюджет
 * времени: nginx ждёт PHP не дольше 60 с.
 */
final class Gemini implements Model
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';
    private const RETRYABLE = [0, 429, 500, 502, 503, 504];
    private const MIN_ATTEMPT_SECONDS = 5;

    /** @param list<string> $models по порядку предпочтения */
    public function __construct(
        private readonly string $apiKey,
        private readonly array $models,
        private readonly int $attemptSeconds = 25,
        private readonly int $totalSeconds = 50,
    ) {
    }

    public function complete(string $system, string $prompt, array $schema): array
    {
        $body = json_encode([
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'responseSchema' => $schema,
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $attempts = [...$this->models, $this->models[array_key_last($this->models)]];
        $deadline = microtime(true) + $this->totalSeconds;
        $lastStatus = 0;

        foreach ($attempts as $model) {
            $left = (int) floor($deadline - microtime(true));

            if ($left < self::MIN_ATTEMPT_SECONDS) {
                break;
            }

            [$status, $response] = $this->post(sprintf(self::ENDPOINT, rawurlencode($model)), $body, min($this->attemptSeconds, $left));
            $lastStatus = $status;

            if ($status === 200) {
                return $this->parse($response, $model);
            }

            error_log("arab: gemini {$model} HTTP {$status}: " . mb_substr($this->errorMessage($response), 0, 200));

            if (!in_array($status, self::RETRYABLE, true)) {
                break;
            }
        }

        throw new SuggestException(match (true) {
            $lastStatus === 429 => I18n::t('Лимит запросов к Gemini исчерпан. Попробуй позже.'),
            $lastStatus >= 500, $lastStatus === 0 => I18n::t('Gemini сейчас перегружен или недоступен. Попробуй через минуту.'),
            $lastStatus === 400, $lastStatus === 403 => I18n::t('Gemini отклонил запрос — проверь ключ и модель (подробности в журнале).'),
            default => I18n::t('Gemini ответил ошибкой {status}.', ['status' => $lastStatus]),
        });
    }

    /** @return array{int, string} */
    private function post(string $url, string $body, int $timeout): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $this->apiKey],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);

        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

        if ($response === false) {
            error_log('arab: gemini curl: ' . curl_error($ch));
            $response = '';
            $status = 0;
        }

        curl_close($ch);

        return [$status, (string) $response];
    }

    /** @return array<string, mixed> */
    private function parse(string $response, string $model): array
    {
        $data = json_decode($response, true);
        $candidate = is_array($data) ? ($data['candidates'][0] ?? null) : null;

        if (!is_array($candidate)) {
            error_log("arab: gemini {$model}: нет кандидатов, blockReason=" . ($data['promptFeedback']['blockReason'] ?? '-'));

            throw new SuggestException('Gemini не дал ответа на этот запрос.');
        }

        $text = '';
        foreach ($candidate['content']['parts'] ?? [] as $part) {
            if (empty($part['thought']) && isset($part['text'])) {
                $text .= $part['text'];
            }
        }

        $json = json_decode($text, true);

        if (!is_array($json)) {
            error_log("arab: gemini {$model}: ответ не JSON, finishReason=" . ($candidate['finishReason'] ?? '-'));

            throw new SuggestException('Gemini вернул ответ в неожиданном виде. Попробуй ещё раз.');
        }

        return $json;
    }

    private function errorMessage(string $response): string
    {
        $data = json_decode($response, true);

        return is_array($data) ? (string) ($data['error']['message'] ?? '') : '';
    }
}
