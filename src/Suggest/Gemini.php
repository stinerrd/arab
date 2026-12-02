<?php

declare(strict_types=1);

namespace Arab\Suggest;

/**
 * Gemini API (generateContent) с ответом по JSON-схеме.
 *
 * Бесплатный уровень при нагрузке отвечает 503 на все модели подряд, поэтому
 * моделей несколько: при 503/429/500 пробуется следующая, а у последней —
 * ещё одна попытка с паузой.
 */
final class Gemini implements Model
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';
    private const RETRYABLE = [429, 500, 502, 503, 504];

    /** @param list<string> $models по порядку предпочтения */
    public function __construct(
        private readonly string $apiKey,
        private readonly array $models,
        private readonly int $timeoutSeconds = 40,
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
        $lastStatus = 0;

        foreach ($attempts as $i => $model) {
            if ($i === count($attempts) - 1) {
                usleep(1_500_000);
            }

            [$status, $response] = $this->post(sprintf(self::ENDPOINT, rawurlencode($model)), $body);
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
            $lastStatus === 429 => 'Лимит запросов к Gemini исчерпан. Попробуй позже.',
            $lastStatus >= 500, $lastStatus === 0 => 'Gemini сейчас перегружен или недоступен. Попробуй через минуту.',
            $lastStatus === 400, $lastStatus === 403 => 'Gemini отклонил запрос — проверь ключ и модель (подробности в журнале).',
            default => 'Gemini ответил ошибкой ' . $lastStatus . '.',
        });
    }

    /** @return array{int, string} */
    private function post(string $url, string $body): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $this->apiKey],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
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
