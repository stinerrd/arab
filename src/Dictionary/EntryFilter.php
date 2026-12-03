<?php

declare(strict_types=1);

namespace Arab\Dictionary;

use Arab\ArabicText;
use Arab\Progress\Score;
use Arab\Text;

/**
 * Фильтр списка из адресной строки: ?q=…&category=…&root=…&kind=…&pos=…&audio=…&progress=…&page=…
 *
 * pos — часть речи или POS_NONE (не указана); audio=AUDIO_NONE — слова без
 * звукового файла (ни записи носителя, ни синтеза): у них 🔊 — голос браузера.
 * progress — learned / learning / new по прогрессу смотрящего (Progress\Score).
 */
final class EntryFilter
{
    public const PAGE_SIZE = 50;
    public const POS_NONE = 'none';
    public const AUDIO_NONE = 'none';

    public function __construct(
        public readonly string $query = '',
        public readonly ?int $categoryId = null,
        public readonly ?string $root = null,
        public readonly ?string $kind = null,
        public readonly int $page = 1,
        public readonly ?string $partOfSpeech = null,
        public readonly bool $withoutAudio = false,
        public readonly ?string $progress = null,
    ) {
    }

    /** @param array<string, mixed> $get */
    public static function fromQuery(array $get): self
    {
        $query = Text::nullable($get['q'] ?? null) ?? '';
        $category = is_string($get['category'] ?? null) && ctype_digit($get['category']) ? (int) $get['category'] : null;
        $root = is_string($get['root'] ?? null) ? ArabicText::root($get['root']) : null;
        $kind = is_string($get['kind'] ?? null) && isset(Grammar::KINDS[$get['kind']]) ? $get['kind'] : null;
        $page = is_string($get['page'] ?? null) && ctype_digit($get['page']) ? max(1, (int) $get['page']) : 1;
        $pos = $get['pos'] ?? null;
        $pos = is_string($pos) && ($pos === self::POS_NONE || isset(Grammar::PARTS_OF_SPEECH[$pos])) ? $pos : null;

        $progress = $get['progress'] ?? null;
        $progress = is_string($progress) && in_array($progress, Score::STATUSES, true) ? $progress : null;

        return new self(mb_substr($query, 0, 200), $category ?: null, $root, $kind, $page, $pos, ($get['audio'] ?? null) === self::AUDIO_NONE, $progress);
    }

    public function isEmpty(): bool
    {
        return $this->query === '' && $this->categoryId === null && $this->root === null && $this->kind === null
            && $this->partOfSpeech === null && !$this->withoutAudio && $this->progress === null;
    }

    public function offset(): int
    {
        return ($this->page - 1) * self::PAGE_SIZE;
    }

    /**
     * Параметры адреса с заменами: ссылки на соседние страницы, снятие одного
     * фильтра.
     *
     * @param array<string, string|int|null> $override
     * @return array<string, string|int>
     */
    public function params(array $override = []): array
    {
        $params = [
            'q' => $this->query,
            'category' => $this->categoryId,
            'root' => $this->root,
            'kind' => $this->kind,
            'pos' => $this->partOfSpeech,
            'audio' => $this->withoutAudio ? self::AUDIO_NONE : null,
            'progress' => $this->progress,
            'page' => $this->page > 1 ? $this->page : null,
        ];

        $params = array_merge($params, $override);

        return array_filter($params, static fn($v): bool => $v !== null && $v !== '');
    }
}
