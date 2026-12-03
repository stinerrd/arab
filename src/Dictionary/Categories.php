<?php

declare(strict_types=1);

namespace Arab\Dictionary;

use Arab\I18n;
use Arab\ArabicText;
use Arab\Text;
use DomainException;
use PDO;

/**
 * Категории общего словаря. Плоский список; имя по-русски и/или по-арабски,
 * каждое уникально во всём словаре. created_by — кто завёл, для справки.
 */
final class Categories
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> с полем entry_count */
    public function all(): array
    {
        return $this->pdo->query(
            'SELECT c.id, c.name_ru, c.name_ar, COUNT(ec.entry_id) AS entry_count
               FROM category c
               LEFT JOIN entry_category ec ON ec.category_id = c.id
              GROUP BY c.id
              ORDER BY COALESCE(c.name_ru_key, c.name_ar_plain)'
        )->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT id, name_ru, name_ar FROM category WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Только существующие id. Несуществующий id из подделанной или устаревшей
     * формы молча отбрасывается.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    public function existingIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $marks = implode(',', array_fill(0, count($ids), '?'));
        $st = $this->pdo->prepare("SELECT id FROM category WHERE id IN ({$marks})");
        $st->execute($ids);

        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Имена из формы слова → id. Существующая категория находится по ключу
     * («Оружие» = «оружие», арабское — без огласовок), новая создаётся.
     * «холодное оружие / سلاح أبيض» — одна категория с двумя именами; у
     * найденной категории недостающее второе имя дописывается.
     *
     * @param list<string> $names
     * @return list<int>
     */
    public function resolve(string $author, array $names, int $now): array
    {
        $ids = [];

        foreach ($names as $name) {
            [$nameRu, $nameAr] = self::parseName($name);

            $byRu = $nameRu === null ? null : $this->idBy('name_ru_key', Text::key($nameRu));
            $byAr = $nameAr === null ? null : $this->idBy('name_ar_plain', ArabicText::plain($nameAr));
            $id = $byRu ?? $byAr;

            if ($id === null) {
                $id = $this->create($author, $nameRu, $nameAr, $now);
            } elseif ($byRu === null || $byAr === null) {
                $this->fillMissingName($id, $nameRu, $nameAr);
            }

            $ids[] = $id;
        }

        return array_values(array_unique($ids));
    }

    /**
     * Имя из формы → [русское, арабское]. Через «/» — оба; иначе язык
     * определяется по наличию арабских букв.
     *
     * @return array{?string, ?string}
     */
    public static function parseName(string $name): array
    {
        $parts = array_values(array_filter(array_map([Text::class, 'nullable'], explode('/', $name))));
        $arabic = array_values(array_filter($parts, [ArabicText::class, 'containsArabic']));
        $other = array_values(array_filter($parts, static fn(string $p): bool => !ArabicText::containsArabic($p)));

        if (count($parts) > 1 && $arabic !== [] && $other !== []) {
            return [$other[0], $arabic[0]];
        }

        $whole = Text::nullable($name);

        return ArabicText::containsArabic($whole) ? [null, $whole] : [$whole, null];
    }

    /**
     * Категории с русским именем, но без арабского — их переводит модель.
     *
     * @param list<int>|null $ids только эти; null — все
     * @return list<array{id: int, name_ru: string}>
     */
    public function missingArabic(?array $ids = null): array
    {
        if ($ids === []) {
            return [];
        }

        $sql = 'SELECT id, name_ru FROM category WHERE name_ar IS NULL AND name_ru IS NOT NULL';
        $params = [];
        if ($ids !== null) {
            $sql .= ' AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            array_push($params, ...$ids);
        }
        $st = $this->pdo->prepare($sql . ' ORDER BY id');
        $st->execute($params);

        return $st->fetchAll();
    }

    public function create(string $author, ?string $nameRu, ?string $nameAr, int $now): int
    {
        [$nameRu, $nameAr] = $this->checked($nameRu, $nameAr, null);

        $st = $this->pdo->prepare(
            'INSERT INTO category (created_by, name_ru, name_ru_key, name_ar, name_ar_plain, created_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $st->execute([$author, $nameRu, self::ruKey($nameRu), $nameAr, self::arKey($nameAr), $now]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, ?string $nameRu, ?string $nameAr): void
    {
        [$nameRu, $nameAr] = $this->checked($nameRu, $nameAr, $id);

        $st = $this->pdo->prepare(
            'UPDATE category SET name_ru = ?, name_ru_key = ?, name_ar = ?, name_ar_plain = ?
              WHERE id = ?'
        );
        $st->execute([$nameRu, self::ruKey($nameRu), $nameAr, self::arKey($nameAr), $id]);
    }

    private function fillMissingName(int $id, ?string $nameRu, ?string $nameAr): void
    {
        $current = $this->find($id);

        if ($current === null) {
            return;
        }

        $ru = $current['name_ru'] ?? $nameRu;
        $ar = $current['name_ar'] ?? $nameAr;

        if ($ru === $current['name_ru'] && $ar === $current['name_ar']) {
            return;
        }

        try {
            $this->update($id, $ru, $ar);
        } catch (DomainException) {
            // Второе имя уже занято другой категорией — оставляем как было.
        }
    }

    /** Слова остаются, пропадает только их связь с категорией. */
    public function delete(int $id): bool
    {
        $st = $this->pdo->prepare('DELETE FROM category WHERE id = ?');
        $st->execute([$id]);

        return $st->rowCount() > 0;
    }

    /** @param array<string, mixed> $category */
    public static function label(array $category): string
    {
        $parts = array_filter([$category['name_ru'] ?? null, $category['name_ar'] ?? null]);

        return implode(' · ', $parts);
    }

    /**
     * Одно имя — на языке интерфейса ($lang = I18n::lang()): ar — арабское,
     * иначе русское; нет его — другое. Для чипов в списке и карточке слова;
     * обе формы (label) — там, где имена правят и выбирают.
     *
     * @param array<string, mixed> $category
     */
    public static function localLabel(array $category, string $lang): string
    {
        $ru = $category['name_ru'] ?? null;
        $ar = $category['name_ar'] ?? null;

        return (string) ($lang === 'ar' ? ($ar ?? $ru) : ($ru ?? $ar));
    }

    /**
     * @return array{?string, ?string}
     * @throws DomainException с текстом для пользователя
     */
    private function checked(?string $nameRu, ?string $nameAr, ?int $selfId): array
    {
        $nameRu = Text::nullable($nameRu);
        $nameAr = Text::nullable($nameAr);

        if ($nameRu === null && $nameAr === null) {
            throw new DomainException('У категории должно быть имя — по-русски или по-арабски.');
        }

        foreach ([$nameRu, $nameAr] as $name) {
            if ($name !== null && mb_strlen($name) > EntryForm::MAX_CATEGORY_NAME) {
                throw new DomainException(I18n::t('Имя категории не длиннее {n} символов.', ['n' => EntryForm::MAX_CATEGORY_NAME]));
            }
        }

        if ($nameAr !== null && !ArabicText::containsArabic($nameAr)) {
            throw new DomainException('Арабское имя — арабскими буквами.');
        }

        if ($nameRu !== null && ArabicText::containsArabic($nameRu)) {
            throw new DomainException('Арабские буквы — в поле арабского имени.');
        }

        $clashRu = $nameRu === null ? null : $this->idBy('name_ru_key', (string) self::ruKey($nameRu));
        $clashAr = $nameAr === null ? null : $this->idBy('name_ar_plain', (string) self::arKey($nameAr));

        foreach ([$clashRu, $clashAr] as $clash) {
            if ($clash !== null && $clash !== $selfId) {
                throw new DomainException('Такая категория уже есть.');
            }
        }

        return [$nameRu, $nameAr];
    }

    private function idBy(string $column, string $key): ?int
    {
        $st = $this->pdo->prepare("SELECT id FROM category WHERE {$column} = ?");
        $st->execute([$key]);
        $id = $st->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    private static function ruKey(?string $name): ?string
    {
        return $name === null ? null : Text::key($name);
    }

    private static function arKey(?string $name): ?string
    {
        return $name === null ? null : ArabicText::plain($name);
    }
}
