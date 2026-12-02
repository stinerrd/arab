<?php

declare(strict_types=1);

namespace Arab\Suggest;

/**
 * Языковая модель, которая возвращает JSON по схеме. Отдельный интерфейс —
 * чтобы проверять Suggester без сети и чтобы провайдера можно было сменить.
 */
interface Model
{
    /**
     * @param array<string, mixed> $schema схема ответа (подмножество OpenAPI, как у Gemini)
     * @return array<string, mixed> разобранный JSON ответа
     * @throws SuggestException
     */
    public function complete(string $system, string $prompt, array $schema): array;
}
