<?php

declare(strict_types=1);

namespace Arab\Dictionary;

use Arab\ArabicText;
use Arab\Text;
use DomainException;
use PDO;

/**
 * Варианты слова в диалектах. Владелец — через запись, своей колонки owner
 * у варианта нет.
 */
final class Variants
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Entries $entries,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function dialects(): array
    {
        return $this->pdo->query('SELECT id, code, name_ru, tts_lang FROM dialect ORDER BY sort_order, id')->fetchAll();
    }

    /** @return array<string, mixed>|null с полем dialect_name */
    public function find(string $owner, int $id): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT v.*, d.name_ru AS dialect_name, e.arabic AS entry_arabic
               FROM entry_variant v
               JOIN entry e ON e.id = v.entry_id
               JOIN dialect d ON d.id = v.dialect_id
              WHERE e.owner = ? AND v.id = ?'
        );
        $st->execute([$owner, $id]);
        $row = $st->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $post
     * @throws DomainException с текстом для пользователя
     */
    public function add(string $owner, int $entryId, array $post, int $now): void
    {
        $this->assertEntry($owner, $entryId);
        $v = $this->checked($post);

        $this->pdo->prepare(
            'INSERT INTO entry_variant (entry_id, dialect_id, arabic, arabic_plain, transliteration, note, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$entryId, $v['dialect_id'], $v['arabic'], $v['arabic_plain'], $v['transliteration'], $v['note'], $now, $now]);

        $this->entries->refreshSearch($entryId);
    }

    /**
     * @param array<string, mixed> $post
     * @return int id записи
     * @throws DomainException
     */
    public function update(string $owner, int $id, array $post, int $now): int
    {
        $variant = $this->find($owner, $id) ?? throw new DomainException('Такого варианта нет.');
        $v = $this->checked($post);

        $this->pdo->prepare(
            'UPDATE entry_variant SET dialect_id = ?, arabic = ?, arabic_plain = ?, transliteration = ?, note = ?, updated_at = ?
              WHERE id = ?'
        )->execute([$v['dialect_id'], $v['arabic'], $v['arabic_plain'], $v['transliteration'], $v['note'], $now, $id]);

        $this->entries->refreshSearch((int) $variant['entry_id']);

        return (int) $variant['entry_id'];
    }

    /** @return int|null id записи или null, если варианта нет */
    public function delete(string $owner, int $id): ?int
    {
        $variant = $this->find($owner, $id);

        if ($variant === null) {
            return null;
        }

        $this->pdo->prepare('DELETE FROM entry_variant WHERE id = ?')->execute([$id]);
        $this->entries->refreshSearch((int) $variant['entry_id']);

        return (int) $variant['entry_id'];
    }

    /**
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function checked(array $post): array
    {
        $dialectId = is_string($post['dialect_id'] ?? null) && ctype_digit($post['dialect_id']) ? (int) $post['dialect_id'] : 0;
        $st = $this->pdo->prepare('SELECT 1 FROM dialect WHERE id = ?');
        $st->execute([$dialectId]);

        if ($st->fetchColumn() === false) {
            throw new DomainException('Выбери диалект.');
        }

        $arabic = Text::nullable($post['arabic'] ?? null);

        if ($arabic === null || !ArabicText::containsArabic($arabic)) {
            throw new DomainException('Вариант пишется арабскими буквами.');
        }

        if (mb_strlen($arabic) > 300) {
            throw new DomainException('Слишком длинно: не больше 300 символов.');
        }

        $note = Text::multiline($post['note'] ?? null);

        return [
            'dialect_id' => $dialectId,
            'arabic' => $arabic,
            'arabic_plain' => ArabicText::plain($arabic),
            'transliteration' => Text::nullable($post['transliteration'] ?? null),
            'note' => $note === null ? null : mb_substr($note, 0, 2000),
        ];
    }

    private function assertEntry(string $owner, int $entryId): void
    {
        $st = $this->pdo->prepare('SELECT 1 FROM entry WHERE owner = ? AND id = ?');
        $st->execute([$owner, $entryId]);

        if ($st->fetchColumn() === false) {
            throw new DomainException('Такого слова нет.');
        }
    }
}
