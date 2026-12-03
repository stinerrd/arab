<?php

declare(strict_types=1);

namespace Arab\Dictionary;

use Arab\Progress\Answers;
use Arab\Progress\Day;
use Arab\Progress\Tally;
use PDO;

/**
 * Записи общего словаря: список с фильтрами, карточка слова, сохранение
 * вместе с категориями. Видят и правят все пользователи; created_by — кто
 * добавил, для справки.
 */
final class Entries
{
    private const FIELDS = [
        'kind', 'arabic', 'arabic_plain', 'transliteration', 'transliteration_ru', 'translation_ru',
        'translation_de', 'note', 'root', 'plural', 'part_of_speech', 'gender',
    ];

    /**
     * @param string|null $ttsModel модель синтеза для фильтра «без звука»:
     *     синтез другой модели кнопка 🔊 не играет. null — любая модель.
     * @param string $audioLang чей звук ищет фильтр «без звука»: ar —
     *     арабского слова, ru — русского перевода (изучаемый язык смотрящего)
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly Categories $categories,
        private readonly ?string $ttsModel = null,
        private readonly string $audioLang = 'ar',
    ) {
    }

    /**
     * Условие «у записи e нет звукового файла» на языке $lang: ни записи
     * носителя, ни синтеза в кэше — для ar арабского слова, для ru русского
     * перевода. Тогда 🔊 читает голосом браузера.
     *
     * @return array{string, list<string>} SQL и параметры
     */
    public static function withoutAudioSql(?string $ttsModel, string $lang = 'ar'): array
    {
        [$target, $column] = $lang === 'ru' ? ['translation', 'e.translation_ru'] : ['arabic', 'e.arabic'];
        $sql = "NOT EXISTS (SELECT 1 FROM recording r WHERE r.entry_id = e.id AND r.target = ? AND r.audio IS NOT NULL)
            AND NOT EXISTS (SELECT 1 FROM tts_cache t WHERE t.text = {$column} AND t.lang = ? AND t.style IS NULL"
            . ($ttsModel !== null ? ' AND t.model = ?' : '') . ')';

        return [$sql, [$target, $lang === 'ru' ? 'ru' : 'ar', ...($ttsModel !== null ? [$ttsModel] : [])]];
    }

    /**
     * @param array{string, list<mixed>}|null $extra ещё одно условие на e —
     *     фильтр по прогрессу смотрящего (Progress\Answers::statusSql)
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function search(EntryFilter $filter, ?array $extra = null): array
    {
        [$where, $params] = $this->where($filter);

        if ($extra !== null) {
            $where .= " AND {$extra[0]}";
            array_push($params, ...$extra[1]);
        }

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
    public function practicePool(): array
    {
        return $this->pdo->query('SELECT id, kind, arabic_plain, translation_ru, part_of_speech FROM entry ORDER BY id')->fetchAll();
    }

    /**
     * Записи по id, в порядке $ids; несуществующие пропускаются.
     *
     * @param list<int> $ids
     * @return list<array<string, mixed>>
     */
    public function findMany(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $marks = implode(',', array_fill(0, count($ids), '?'));
        $st = $this->pdo->prepare("SELECT * FROM entry WHERE id IN ({$marks})");
        $st->execute($ids);

        $byId = [];
        foreach ($st->fetchAll() as $row) {
            $byId[(int) $row['id']] = $row;
        }

        return array_values(array_filter(array_map(static fn(int $id): ?array => $byId[$id] ?? null, $ids)));
    }

    /** @return array<string, mixed>|null с полями categories и variants */
    public function find(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM entry WHERE id = ?');
        $st->execute([$id]);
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
    public function duplicates(string $arabicPlain, string $kind, ?int $exceptId): array
    {
        $st = $this->pdo->prepare(
            'SELECT id, arabic, translation_ru FROM entry
              WHERE arabic_plain = ? AND kind = ? AND NOT (id <=> ?)
              ORDER BY id LIMIT 10'
        );
        $st->execute([$arabicPlain, $kind, $exceptId]);

        return $st->fetchAll();
    }

    public function create(string $author, EntryForm $form, int $now): int
    {
        return $this->transaction(function () use ($author, $form, $now): int {
            $values = $this->values($form);
            $columns = implode(', ', array_keys($values));
            $marks = implode(', ', array_fill(0, count($values), '?'));

            $st = $this->pdo->prepare(
                "INSERT INTO entry (created_by, {$columns}, search_text, created_at, updated_at)
                 VALUES (?, {$marks}, '', ?, ?)"
            );
            $st->execute([$author, ...array_values($values), $now, $now]);
            $id = (int) $this->pdo->lastInsertId();

            $this->replaceCategories($author, $id, $form, $now);
            $this->refreshSearch($id);

            return $id;
        });
    }

    /**
     * $author — кто правит: он станет автором новых категорий из формы.
     * Изменилась форма без огласовок или перевод — прогресс слова у всех
     * пользователей с нуля (Progress\Tally::resetsOnEdit), журнал остаётся.
     */
    public function update(string $author, int $id, EntryForm $form, int $now): bool
    {
        return $this->transaction(function () use ($author, $id, $form, $now): bool {
            $values = $this->values($form);
            $before = $this->pdo->prepare('SELECT arabic_plain, translation_ru FROM entry WHERE id = ? FOR UPDATE');
            $before->execute([$id]);
            $before = $before->fetch();
            $assignments = implode(', ', array_map(static fn(string $c): string => "{$c} = ?", array_keys($values)));

            $st = $this->pdo->prepare("UPDATE entry SET {$assignments}, updated_at = ? WHERE id = ?");
            $st->execute([...array_values($values), $now, $id]);

            if ($before === false) {
                return false;
            }

            if (Tally::resetsOnEdit($before, $values)) {
                (new Answers($this->pdo, Day::zone()))->resetEntry($id, $now);
            }

            $this->replaceCategories($author, $id, $form, $now);
            $this->refreshSearch($id);

            return true;
        });
    }

    /**
     * Записи без транскрипции русского — для дозаполнения моделью.
     *
     * @param list<int>|null $ids только эти; null — все
     * @return list<array{id: int, translation_ru: string}>
     */
    public function missingTransliterationRu(?array $ids = null): array
    {
        if ($ids === []) {
            return [];
        }

        $sql = 'SELECT id, translation_ru FROM entry WHERE transliteration_ru IS NULL';
        if ($ids !== null) {
            $sql .= ' AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
        }
        $st = $this->pdo->prepare($sql . ' ORDER BY id');
        $st->execute($ids ?? []);

        return array_map(static fn(array $r): array => ['id' => (int) $r['id'], 'translation_ru' => (string) $r['translation_ru']], $st->fetchAll());
    }

    /**
     * Транскрипция от модели: пишется, только если её всё ещё нет (человек
     * мог успеть ввести свою), и пересчитывает search_text.
     */
    public function fillTransliterationRu(int $id, string $value): bool
    {
        $st = $this->pdo->prepare('UPDATE entry SET transliteration_ru = ? WHERE id = ? AND transliteration_ru IS NULL');
        $st->execute([$value, $id]);

        if ($st->rowCount() === 0) {
            return false;
        }

        $this->refreshSearch($id);

        return true;
    }

    /** Ответы, прогресс, варианты, звук и связи с категориями уходят каскадом. */
    public function delete(int $id): bool
    {
        $st = $this->pdo->prepare('DELETE FROM entry WHERE id = ?');
        $st->execute([$id]);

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
    private function where(EntryFilter $filter): array
    {
        $where = [];
        $params = [];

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
            [$sql, $sqlParams] = self::withoutAudioSql($this->ttsModel, $this->audioLang);
            $where[] = $sql;
            array_push($params, ...$sqlParams);
        }

        return [$where === [] ? 'TRUE' : implode(' AND ', $where), $params];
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

    private function replaceCategories(string $author, int $entryId, EntryForm $form, int $now): void
    {
        $ids = array_values(array_unique([
            ...$this->categories->existingIds($form->categoryIds),
            ...$this->categories->resolve($author, $form->newCategories, $now),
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
