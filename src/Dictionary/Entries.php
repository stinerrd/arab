<?php

declare(strict_types=1);

namespace Arab\Dictionary;

use PDO;

/**
 * Записи словаря владельца: список с фильтрами, карточка слова, сохранение
 * вместе с категориями.
 */
final class Entries
{
    private const FIELDS = [
        'kind', 'arabic', 'arabic_plain', 'transliteration', 'translation_ru',
        'translation_de', 'note', 'root', 'plural', 'part_of_speech', 'gender',
    ];

    /**
     * @param string|null $ttsModel модель синтеза для фильтра «без звука»:
     *     синтез другой модели кнопка 🔊 не играет. null — любая модель.
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly Categories $categories,
        private readonly ?string $ttsModel = null,
    ) {
    }

    /**
     * Условие «у записи e нет звукового файла»: ни записи носителя, ни
     * синтеза её арабского в кэше. Тогда 🔊 читает голосом браузера.
     *
     * @return array{string, list<string>} SQL и параметры
     */
    public static function withoutAudioSql(?string $ttsModel): array
    {
        $sql = "NOT EXISTS (SELECT 1 FROM recording r WHERE r.entry_id = e.id AND r.target = 'arabic')
            AND NOT EXISTS (SELECT 1 FROM tts_cache t WHERE t.text = e.arabic AND t.style IS NULL"
            . ($ttsModel !== null ? ' AND t.model = ?' : '') . ')';

        return [$sql, $ttsModel !== null ? [$ttsModel] : []];
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function search(string $owner, EntryFilter $filter): array
    {
        [$where, $params] = $this->where($owner, $filter);

        $count = $this->pdo->prepare("SELECT COUNT(*) FROM entry e WHERE {$where}");
        $count->execute($params);

        $st = $this->pdo->prepare(
            "SELECT e.* FROM entry e WHERE {$where}
              ORDER BY e.created_at DESC, e.id DESC
              LIMIT ? OFFSET ?"
        );
        $st->execute([...$params, EntryFilter::PAGE_SIZE, $filter->offset()]);
        $items = $st->fetchAll();

        return ['items' => $this->withCategories($items), 'total' => (int) $count->fetchColumn()];
    }

    /**
     * Всё, что нужно упражнениям для выбора вопросов, — без тяжёлых полей.
     *
     * @return list<array{id: int, kind: string, arabic_plain: string, translation_ru: string, part_of_speech: ?string}>
     */
    public function practicePool(string $owner): array
    {
        $st = $this->pdo->prepare('SELECT id, kind, arabic_plain, translation_ru, part_of_speech FROM entry WHERE owner = ? ORDER BY id');
        $st->execute([$owner]);

        return $st->fetchAll();
    }

    /**
     * Записи по id, в порядке $ids; чужие и несуществующие пропускаются.
     *
     * @param list<int> $ids
     * @return list<array<string, mixed>>
     */
    public function findMany(string $owner, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $marks = implode(',', array_fill(0, count($ids), '?'));
        $st = $this->pdo->prepare("SELECT * FROM entry WHERE owner = ? AND id IN ({$marks})");
        $st->execute([$owner, ...$ids]);

        $byId = [];
        foreach ($st->fetchAll() as $row) {
            $byId[(int) $row['id']] = $row;
        }

        return array_values(array_filter(array_map(static fn(int $id): ?array => $byId[$id] ?? null, $ids)));
    }

    /** @return array<string, mixed>|null с полями categories и variants */
    public function find(string $owner, int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM entry WHERE owner = ? AND id = ?');
        $st->execute([$owner, $id]);
        $entry = $st->fetch();

        if ($entry === false) {
            return null;
        }

        [$entry] = $this->withCategories([$entry]);
        $entry['variants'] = $this->variants($id);

        return $entry;
    }

    /**
     * Записи с той же формой без огласовок и того же типа — для
     * предупреждения в форме. Омографы законны, поэтому это не ошибка.
     *
     * @return list<array<string, mixed>>
     */
    public function duplicates(string $owner, string $arabicPlain, string $kind, ?int $exceptId): array
    {
        $st = $this->pdo->prepare(
            'SELECT id, arabic, translation_ru FROM entry
              WHERE owner = ? AND arabic_plain = ? AND kind = ? AND NOT (id <=> ?)
              ORDER BY id LIMIT 10'
        );
        $st->execute([$owner, $arabicPlain, $kind, $exceptId]);

        return $st->fetchAll();
    }

    public function create(string $owner, EntryForm $form, int $now): int
    {
        return $this->transaction(function () use ($owner, $form, $now): int {
            $values = $this->values($form);
            $columns = implode(', ', array_keys($values));
            $marks = implode(', ', array_fill(0, count($values), '?'));

            $st = $this->pdo->prepare(
                "INSERT INTO entry (owner, {$columns}, search_text, created_at, updated_at)
                 VALUES (?, {$marks}, '', ?, ?)"
            );
            $st->execute([$owner, ...array_values($values), $now, $now]);
            $id = (int) $this->pdo->lastInsertId();

            $this->replaceCategories($owner, $id, $form, $now);
            $this->refreshSearch($id);

            return $id;
        });
    }

    public function update(string $owner, int $id, EntryForm $form, int $now): bool
    {
        return $this->transaction(function () use ($owner, $id, $form, $now): bool {
            $values = $this->values($form);
            $assignments = implode(', ', array_map(static fn(string $c): string => "{$c} = ?", array_keys($values)));

            $st = $this->pdo->prepare("UPDATE entry SET {$assignments}, updated_at = ? WHERE owner = ? AND id = ?");
            $st->execute([...array_values($values), $now, $owner, $id]);

            if ($st->rowCount() === 0) {
                return false;
            }

            $this->replaceCategories($owner, $id, $form, $now);
            $this->refreshSearch($id);

            return true;
        });
    }

    /** Карточки, история, варианты и связи с категориями уходят каскадом. */
    public function delete(string $owner, int $id): bool
    {
        $st = $this->pdo->prepare('DELETE FROM entry WHERE owner = ? AND id = ?');
        $st->execute([$owner, $id]);

        return $st->rowCount() > 0;
    }

    /** Пересчёт search_text: после правки записи и после правки её вариантов. */
    public function refreshSearch(int $id): void
    {
        $st = $this->pdo->prepare('SELECT * FROM entry WHERE id = ?');
        $st->execute([$id]);
        $entry = $st->fetch();

        if ($entry === false) {
            return;
        }

        $this->pdo->prepare('UPDATE entry SET search_text = ? WHERE id = ?')
            ->execute([SearchText::build($entry, $this->variants($id)), $id]);
    }

    /** @return array{string, list<mixed>} */
    private function where(string $owner, EntryFilter $filter): array
    {
        $where = ['e.owner = ?'];
        $params = [$owner];

        if ($filter->query !== '') {
            $where[] = "e.search_text LIKE ? ESCAPE '\\'";
            $params[] = SearchText::likePattern(SearchText::query($filter->query));
        }

        if ($filter->categoryId !== null) {
            $where[] = 'EXISTS (SELECT 1 FROM entry_category ec WHERE ec.entry_id = e.id AND ec.category_id = ?)';
            $params[] = $filter->categoryId;
        }

        if ($filter->root !== null) {
            $where[] = 'e.root = ?';
            $params[] = $filter->root;
        }

        if ($filter->kind !== null) {
            $where[] = 'e.kind = ?';
            $params[] = $filter->kind;
        }

        if ($filter->partOfSpeech === EntryFilter::POS_NONE) {
            $where[] = 'e.part_of_speech IS NULL';
        } elseif ($filter->partOfSpeech !== null) {
            $where[] = 'e.part_of_speech = ?';
            $params[] = $filter->partOfSpeech;
        }

        if ($filter->withoutAudio) {
            [$sql, $sqlParams] = self::withoutAudioSql($this->ttsModel);
            $where[] = $sql;
            array_push($params, ...$sqlParams);
        }

        return [implode(' AND ', $where), $params];
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @return list<array<string, mixed>>
     */
    private function withCategories(array $entries): array
    {
        if ($entries === []) {
            return [];
        }

        $ids = array_map(static fn(array $e): int => (int) $e['id'], $entries);
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $st = $this->pdo->prepare(
            "SELECT ec.entry_id, c.id, c.name_ru, c.name_ar
               FROM entry_category ec JOIN category c ON c.id = ec.category_id
              WHERE ec.entry_id IN ({$marks})
              ORDER BY COALESCE(c.name_ru_key, c.name_ar_plain)"
        );
        $st->execute($ids);

        $byEntry = [];
        foreach ($st->fetchAll() as $row) {
            $byEntry[(int) $row['entry_id']][] = ['id' => (int) $row['id'], 'name_ru' => $row['name_ru'], 'name_ar' => $row['name_ar']];
        }

        foreach ($entries as &$entry) {
            $entry['categories'] = $byEntry[(int) $entry['id']] ?? [];
        }

        return $entries;
    }

    /** @return list<array<string, mixed>> */
    private function variants(int $entryId): array
    {
        $st = $this->pdo->prepare(
            'SELECT v.*, d.code AS dialect_code, d.name_ru AS dialect_name, d.tts_lang
               FROM entry_variant v JOIN dialect d ON d.id = v.dialect_id
              WHERE v.entry_id = ?
              ORDER BY d.sort_order, v.id'
        );
        $st->execute([$entryId]);

        return $st->fetchAll();
    }

    private function replaceCategories(string $owner, int $entryId, EntryForm $form, int $now): void
    {
        $ids = array_values(array_unique([
            ...$this->categories->ownedIds($owner, $form->categoryIds),
            ...$this->categories->resolve($owner, $form->newCategories, $now),
        ]));

        $this->pdo->prepare('DELETE FROM entry_category WHERE entry_id = ?')->execute([$entryId]);
        $insert = $this->pdo->prepare('INSERT INTO entry_category (entry_id, category_id) VALUES (?, ?)');

        foreach ($ids as $categoryId) {
            $insert->execute([$entryId, $categoryId]);
        }
    }

    /** @return array<string, mixed> */
    private function values(EntryForm $form): array
    {
        if (!$form->isValid()) {
            throw new \LogicException('Сохранение непроверенной формы');
        }

        return array_intersect_key($form->values, array_flip(self::FIELDS));
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function transaction(callable $fn): mixed
    {
        $this->pdo->beginTransaction();

        try {
            $result = $fn();
            $this->pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();

            throw $e;
        }
    }
}
