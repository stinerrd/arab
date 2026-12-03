<?php

declare(strict_types=1);

namespace Arab\Audio;

/**
 * Gemini TTS и распознавание обратно через текстовую модель.
 *
 * Проба 2026-12-02: обычная flash-tts иногда подменяет слово (حِلْو → أَهْلًا)
 * и зачитывает вслух инструкции; flash-lite-tts читает по огласовкам и держит
 * префикс «Say it in … Arabic». Отсюда модель по умолчанию и самопроверка.
 */
final class GeminiSpeech implements Synthesizer
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    /** Префиксы для диалектов; литературный читается без префикса. */
    private const STYLES = [
        'egy' => 'Say it in Egyptian Arabic: ',
        'lev' => 'Say it in Levantine Arabic: ',
    ];

    public function __construct(
        private readonly string $apiKey,
        private readonly string $ttsModel,
        private readonly string $sttModel,
    ) {
    }

    public function model(): string
    {
        return $this->ttsModel;
    }

    /**
     * Русский читается без префикса, как литературный арабский: кириллицу
     * модель узнаёт сама, а лишняя инструкция — лишний шанс, что её зачитают.
     */
    public function synthesize(string $text, ?string $style, string $lang = 'ar'): string
    {
        $style = $lang === 'ar' ? $style : null;

        $data = $this->call($this->ttsModel, [
            'contents' => [['role' => 'user', 'parts' => [['text' => (self::STYLES[$style] ?? '') . $text]]]],
            'generationConfig' => ['responseModalities' => ['AUDIO']],
        ]);

        $inline = $data['candidates'][0]['content']['parts'][0]['inlineData'] ?? null;
        $audio = is_array($inline) ? base64_decode((string) ($inline['data'] ?? ''), true) : false;

        if ($audio === false || $audio === '' || !str_starts_with($audio, 'RIFF')) {
            throw new AudioException('Синтез вернул не WAV (' . ($inline['mimeType'] ?? 'пусто') . ').');
        }

        return $audio;
    }

    public function transcribe(string $wav, string $lang = 'ar'): string
    {
        $instruction = $lang === 'ru'
            ? 'Transcribe exactly what is spoken. Russian speech in Cyrillic script; any non-Russian speech as is, in Latin script. No translation, no transliteration.'
            : 'Transcribe exactly what is spoken. Arabic speech in Arabic script; any non-Arabic speech as is, in Latin script. No translation, no transliteration.';

        $data = $this->call($this->sttModel, [
            'contents' => [['role' => 'user', 'parts' => [
                ['inlineData' => ['mimeType' => 'audio/wav', 'data' => base64_encode($wav)]],
                ['text' => $instruction],
            ]]],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'responseSchema' => ['type' => 'OBJECT', 'properties' => ['transcript' => ['type' => 'STRING']], 'required' => ['transcript']],
            ],
        ]);

        $text = '';
        foreach ($data['candidates'][0]['content']['parts'] ?? [] as $part) {
            if (empty($part['thought'])) {
                $text .= $part['text'] ?? '';
            }
        }

        $json = json_decode($text, true);

        return is_array($json) ? trim((string) ($json['transcript'] ?? '')) : '';
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function call(string $model, array $body): array
    {
        $ch = curl_init(sprintf(self::ENDPOINT, rawurlencode($model)));
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $this->apiKey],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);

        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        $data = is_string($response) ? json_decode($response, true) : null;

        if ($status !== 200 || !is_array($data)) {
            $message = is_array($data) ? (string) ($data['error']['message'] ?? '') : '';
            error_log("arab: gemini {$model} HTTP {$status}: " . mb_substr($message, 0, 200));

            throw new AudioException($status === 429 ? 'Лимит запросов Gemini.' : "Gemini {$model}: HTTP {$status}.");
        }

        return $data;
    }
}
