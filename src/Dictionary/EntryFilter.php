<?php

declare(strict_types=1);

namespace Arab\Dictionary;

use Arab\ArabicText;
use Arab\Text;

/**
 * Фильтр списка из адресной строки: ?q=…&category=…&root=…&kind=…&page=…
 */
final class EntryFilter
{
    public const PAGE_SIZE = 50;

    public function __construct(
        public readonly string $query = '',
        public readonly ?int $categoryId = null,
        public readonly ?string $root = null,
        public readonly ?string $kind = null,
        public readonly int $page = 1,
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

        return new self(mb_substr($query, 0, 200), $category ?: null, $root, $kind, $page);
    }

    public function isEmpty(): bool
    {
        return $this->query === '' && $this->categoryId === null && $this->root === null && $this->kind === null;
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
            'page' => $this->page > 1 ? $this->page : null,
        ];

        $params = array_merge($params, $override);

        return array_filter($params, static fn($v): bool => $v !== null && $v !== '');
    }
}
