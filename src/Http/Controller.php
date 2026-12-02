<?php

declare(strict_types=1);

namespace Arab\Http;

use Arab\Audio\Ffmpeg;
use Arab\Audio\Recordings;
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
        return $this->entries ??= new Entries($this->pdo, $this->categories());
    }

    protected function variants(): Variants
    {
        return $this->variants ??= new Variants($this->pdo, $this->entries());
    }

    protected function recordings(): Recordings
    {
        return $this->recordings ??= new Recordings($this->pdo, Config::audioDir(), new Ffmpeg());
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
