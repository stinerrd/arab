<?php

declare(strict_types=1);

namespace Arab\Audio;

/** Синтез речи и обратное распознавание — для самопроверки записи. */
interface Synthesizer
{
    public function model(): string;

    /**
     * @param string|null $style код диалекта (dialect.code) или null — литературный
     * @return string WAV
     * @throws AudioException
     */
    public function synthesize(string $text, ?string $style): string;

    /**
     * Что слышно в записи — арабским письмом, без транслитерации.
     *
     * @throws AudioException
     */
    public function transcribe(string $wav): string;
}
