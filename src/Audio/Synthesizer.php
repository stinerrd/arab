<?php

declare(strict_types=1);

namespace Arab\Audio;

/** Синтез речи и обратное распознавание — для самопроверки записи. */
interface Synthesizer
{
    public function model(): string;

    /**
     * @param string|null $style код диалекта (dialect.code) или null — литературный
     * @param string $lang ar | ru (TtsCache::AR / RU)
     * @return string WAV
     * @throws AudioException
     */
    public function synthesize(string $text, ?string $style, string $lang = 'ar'): string;

    /**
     * Что слышно в записи — письмом языка $lang (арабским или кириллицей),
     * без транслитерации; чужая речь — латиницей.
     *
     * @throws AudioException
     */
    public function transcribe(string $wav, string $lang = 'ar'): string;
}
