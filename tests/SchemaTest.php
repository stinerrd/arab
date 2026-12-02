<?php

declare(strict_types=1);

namespace Arab\Tests;

use Arab\Db;
use Arab\Migrator;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class SchemaTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = Db::connect(':memory:');
        $migrator = new Migrator($this->pdo, dirname(__DIR__) . '/db/migrations');

        foreach ($migrator->pending() as $name) {
            $migrator->apply($name, 1000);
        }
    }

    public function testEntryNeedsAtLeastOneTranslation(): void
    {
        $this->insertEntry(['translation_ru' => null, 'translation_de' => 'Buch']);
        $this->insertEntry(['translation_ru' => 'книга', 'translation_de' => null]);

        $this->expectException(PDOException::class);
        $this->insertEntry(['translation_ru' => null, 'translation_de' => null]);
    }

    public function testEntryKindIsRestricted(): void
    {
        $this->expectException(PDOException::class);
        $this->insertEntry(['kind' => 'sentence']);
    }

    public function testEmptyArabicIsRejected(): void
    {
        $this->expectException(PDOException::class);
        $this->insertEntry(['arabic' => '']);
    }

    public function testStrictTableRejectsTextInIntegerColumn(): void
    {
        $this->expectException(PDOException::class);
        $this->insertEntry(['created_at' => 'вчера']);
    }

    public function testHomographsWithSamePlainFormAreAllowed(): void
    {
        $this->insertEntry(['arabic' => 'كَتَبَ', 'arabic_plain' => 'كتب', 'translation_ru' => 'писал']);
        $this->insertEntry(['arabic' => 'كُتُب', 'arabic_plain' => 'كتب', 'translation_ru' => 'книги']);

        self::assertSame(2, (int) $this->pdo->query('SELECT COUNT(*) FROM entry')->fetchColumn());
    }

    public function testTagNameIsUniquePerOwnerByKey(): void
    {
        $st = $this->pdo->prepare('INSERT INTO tag (owner, name, name_key) VALUES (?, ?, ?)');
        $st->execute(['dimi', 'Еда', 'еда']);
        $st->execute(['other', 'еда', 'еда']);

        $this->expectException(PDOException::class);
        $st->execute(['dimi', 'еда', 'еда']);
    }

    public function testOneCardPerDirection(): void
    {
        $entry = $this->insertEntry();
        $this->insertCard($entry, 'AR_TO_NATIVE');
        $this->insertCard($entry, 'NATIVE_TO_AR');

        $this->expectException(PDOException::class);
        $this->insertCard($entry, 'AR_TO_NATIVE');
    }

    public function testUnknownDirectionIsRejected(): void
    {
        $this->expectException(PDOException::class);
        $this->insertCard($this->insertEntry(), 'NATIVE_TO_AUDIO');
    }

    public function testRatingRange(): void
    {
        $card = $this->insertCard($this->insertEntry(), 'AR_TO_NATIVE');
        $this->insertReview($card, 4);

        $this->expectException(PDOException::class);
        $this->insertReview($card, 5);
    }

    public function testDeletingEntryRemovesCardsHistoryAndTagLinks(): void
    {
        $entry = $this->insertEntry();
        $card = $this->insertCard($entry, 'AR_TO_NATIVE');
        $this->insertReview($card, 3);
        $this->pdo->exec("INSERT INTO tag (id, owner, name, name_key) VALUES (7, 'dimi', 'еда', 'еда')");
        $this->pdo->exec("INSERT INTO entry_tag (entry_id, tag_id) VALUES ({$entry}, 7)");

        $this->pdo->exec("DELETE FROM entry WHERE id = {$entry}");

        foreach (['card', 'review_log', 'entry_tag'] as $table) {
            self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn(), $table);
        }
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM tag')->fetchColumn());
    }

    public function testForeignKeysAreOnAfterMigrations(): void
    {
        self::assertSame(1, (int) $this->pdo->query('PRAGMA foreign_keys')->fetchColumn());
    }

    /** @param array<string, mixed> $override */
    private function insertEntry(array $override = []): int
    {
        $row = $override + [
            'owner' => 'dimi',
            'kind' => 'word',
            'arabic' => 'كِتَاب',
            'arabic_plain' => 'كتاب',
            'translation_ru' => 'книга',
            'translation_de' => null,
            'search_text' => 'книга كتاب',
            'created_at' => 1000,
            'updated_at' => 1000,
        ];
        $cols = implode(', ', array_keys($row));
        $marks = implode(', ', array_fill(0, count($row), '?'));
        $this->pdo->prepare("INSERT INTO entry ({$cols}) VALUES ({$marks})")->execute(array_values($row));

        return (int) $this->pdo->lastInsertId();
    }

    private function insertCard(int $entry, string $direction): int
    {
        $this->pdo->prepare('INSERT INTO card (entry_id, direction, created_at) VALUES (?, ?, 1000)')
            ->execute([$entry, $direction]);

        return (int) $this->pdo->lastInsertId();
    }

    private function insertReview(int $card, int $rating): void
    {
        $this->pdo->prepare(
            'INSERT INTO review_log (card_id, reviewed_at, rating, ease_before, ease_after, interval_before, interval_after)
             VALUES (?, 1000, ?, 2.5, 2.5, 0, 1)'
        )->execute([$card, $rating]);
    }
}
