<?php

declare(strict_types=1);

namespace Arab\Http;

use Arab\Dictionary\Categories;
use Arab\Dictionary\Entries;
use Arab\Dictionary\Variants;
use PDO;

abstract class Controller
{
    private ?Categories $categories = null;
    private ?Entries $entries = null;
    private ?Variants $variants = null;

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
