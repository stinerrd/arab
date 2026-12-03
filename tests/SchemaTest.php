<?php

declare(strict_types=1);

namespace Arab\Tests;

use Arab\Tests\Support\Database;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class SchemaTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = Database::migrated();
    }

    public function testRussianTranslationIsRequiredGermanIsOptional(): void
    {
        $this->insertEntry(['translation_de' => 'Messer']);
        $this->insertEntry(['translation_de' => null]);

        $this->expectException(PDOException::class);
        $this->insertEntry(['translation_ru' => null, 'translation_de' => 'Messer']);
    }

    public function testEmptyRussianTranslationIsRejected(): void
    {
        $this->expectException(PDOException::class);
        $this->insertEntry(['translation_ru' => '']);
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

    public function testGrammarFieldsAreOptionalButRestricted(): void
    {
        $this->insertEntry(['root' => 'كتب', 'plural' => 'كُتُب', 'part_of_speech' => 'noun', 'gender' => 'm']);
        $this->insertEntry(['root' => null, 'plural' => null, 'part_of_speech' => null, 'gender' => null]);

        $this->expectException(PDOException::class);
        $this->insertEntry(['gender' => 'n']);
    }

    public function testUnknownPartOfSpeechIsRejected(): void
    {
        $this->expectException(PDOException::class);
        $this->insertEntry(['part_of_speech' => 'interjection']);
    }

    public function testHomographsWithSamePlainFormAreAllowed(): void
    {
        $this->insertEntry(['arabic' => 'كَتَبَ', 'arabic_plain' => 'كتب', 'translation_ru' => 'писал']);
        $this->insertEntry(['arabic' => 'كُتُب', 'arabic_plain' => 'كتب', 'translation_ru' => 'книги']);

        self::assertSame(2, (int) $this->pdo->query('SELECT COUNT(*) FROM entry')->fetchColumn());
    }

    public function testCategoryNeedsAtLeastOneName(): void
    {
        $this->insertCategory('оружие', null);
        $this->insertCategory(null, 'سِلَاح');

        $this->expectException(PDOException::class);
        $this->insertCategory(null, null);
    }

    public function testCategoryKeysMustMatchNames(): void
    {
        $this->expectException(PDOException::class);
        $this->pdo->exec("INSERT INTO category (created_by, name_ru, name_ru_key, created_at) VALUES ('dimi', 'Оружие', NULL, 1000)");
    }

    public function testRussianCategoryNameIsUniqueAcrossAuthors(): void
    {
        $this->insertCategory('Оружие', null, 'dimi');

        $this->expectException(PDOException::class);
        $this->insertCategory('оружие', null, 'douna');
    }

    public function testArabicCategoryNameIsUniqueAcrossAuthors(): void
    {
        $this->insertCategory(null, 'سِلَاح', 'dimi');

        $this->expectException(PDOException::class);
        $this->insertCategory(null, 'سلاح', 'douna');
    }

    public function testArabicCategoryNameIsUniqueWithoutHarakat(): void
    {
        $this->insertCategory(null, 'سِلَاح');

        $this->expectException(PDOException::class);
        $this->insertCategory(null, 'سلاح');
    }

    public function testEntryCanBelongToSeveralCategories(): void
    {
        $knife = $this->insertEntry(['arabic' => 'سِكِّين', 'arabic_plain' => 'سكين', 'translation_ru' => 'нож']);
        $weapons = $this->insertCategory('холодное оружие', null);
        $cutlery = $this->insertCategory('столовые приборы', null);
        $st = $this->pdo->prepare('INSERT INTO entry_category (entry_id, category_id) VALUES (?, ?)');
        $st->execute([$knife, $weapons]);
        $st->execute([$knife, $cutlery]);

        self::assertSame(2, (int) $this->pdo->query("SELECT COUNT(*) FROM entry_category WHERE entry_id = {$knife}")->fetchColumn());
    }

    public function testDialectsAreSeeded(): void
    {
        $codes = $this->pdo->query('SELECT code FROM dialect ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN);

        self::assertSame(['egy', 'lev'], $codes);
    }

    public function testSeveralVariantsPerDialect(): void
    {
        $entry = $this->insertEntry();
        $this->insertVariant($entry, 'egy', 'كِتَاب');
        $this->insertVariant($entry, 'egy', 'كتاب');

        self::assertSame(2, (int) $this->pdo->query('SELECT COUNT(*) FROM entry_variant')->fetchColumn());
    }

    public function testDialectWithVariantsCannotBeDeleted(): void
    {
        $this->insertVariant($this->insertEntry(), 'lev', 'كتاب');

        $this->expectException(PDOException::class);
        $this->pdo->exec("DELETE FROM dialect WHERE code = 'lev'");
    }

    public function testOldCardTablesAreGone(): void
    {
        $tables = $this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

        self::assertNotContains('card', $tables);
        self::assertNotContains('review_log', $tables);
        self::assertContains('answer', $tables);
        self::assertContains('word_progress', $tables);
    }

    public function testExerciseSeedHasChoiceForAllAndTypingForWords(): void
    {
        $rows = $this->pdo->query('SELECT code, applies_to, weight, counts_to_progress, active, needs_audio FROM exercise ORDER BY sort_order')->fetchAll();

        self::assertSame(
            [
                ['code' => 'choice', 'applies_to' => 'any', 'weight' => 1, 'counts_to_progress' => 1, 'active' => 1, 'needs_audio' => 0],
                ['code' => 'typing', 'applies_to' => 'word', 'weight' => 1, 'counts_to_progress' => 1, 'active' => 1, 'needs_audio' => 0],
            ],
            $rows,
        );
    }

    public function testAnswerResultIsRestricted(): void
    {
        $entry = $this->insertEntry();
        $this->insertAnswer($entry, 'hinted');

        $this->expectException(PDOException::class);
        $this->insertAnswer($entry, 'skipped');
    }

    public function testCountedCannotGoNegative(): void
    {
        $entry = $this->insertEntry();

        $this->expectException(PDOException::class);
        $this->pdo->exec("INSERT INTO word_progress (user_id, entry_id, exercise_id, counted, last_answered_at) VALUES (1, {$entry}, 1, -1, 1000)");
    }

    public function testDeletingEntryRemovesItsDependentsButKeepsCategories(): void
    {
        $entry = $this->insertEntry();
        $this->insertAnswer($entry, 'correct');
        $this->pdo->exec("INSERT INTO word_progress (user_id, entry_id, exercise_id, counted, last_answered_at) VALUES (1, {$entry}, 1, 1, 1000)");
        $this->insertVariant($entry, 'egy', 'كتاب');
        $category = $this->insertCategory('еда', null);
        $this->pdo->exec("INSERT INTO entry_category (entry_id, category_id) VALUES ({$entry}, {$category})");

        $this->pdo->exec("DELETE FROM entry WHERE id = {$entry}");

        foreach (['answer', 'word_progress', 'entry_category', 'entry_variant'] as $table) {
            self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn(), $table);
        }
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM category')->fetchColumn());
    }

    public function testDeletingChosenEntryKeepsTheAnswer(): void
    {
        $target = $this->insertEntry();
        $chosen = $this->insertEntry(['arabic' => 'قَلَم', 'arabic_plain' => 'قلم', 'translation_ru' => 'ручка']);
        $this->insertAnswer($target, 'wrong', $chosen);

        $this->pdo->exec("DELETE FROM entry WHERE id = {$chosen}");

        self::assertSame([null], $this->pdo->query('SELECT chosen_entry_id FROM answer')->fetchAll(PDO::FETCH_COLUMN));
    }

    public function testDeletingUserRemovesAnswersAndProgress(): void
    {
        $entry = $this->insertEntry();
        $this->insertAnswer($entry, 'correct');
        $this->pdo->exec("INSERT INTO word_progress (user_id, entry_id, exercise_id, counted, last_answered_at) VALUES (1, {$entry}, 1, 1, 1000)");

        $this->pdo->exec('DELETE FROM user WHERE id = 1');

        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM answer')->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM word_progress')->fetchColumn());
    }

    public function testForeignKeysAreEnforced(): void
    {
        $this->expectException(PDOException::class);
        $this->insertAnswer(999, 'correct');
    }

    public function testStringsCompareByteWise(): void
    {
        $this->insertCategory('еда', null);
        $this->insertCategory('ЕДА', null, 'dimi', 'ЕДА');

        self::assertSame(2, (int) $this->pdo->query('SELECT COUNT(*) FROM category')->fetchColumn());
        $this->insertEntry(['search_text' => 'книга كتاب']);
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM entry WHERE search_text LIKE '%КНИГА%'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM entry WHERE search_text LIKE '%كِتَاب%'")->fetchColumn());
    }

    /** @param array<string, mixed> $override */
    private function insertEntry(array $override = []): int
    {
        $row = $override + [
            'created_by' => 'dimi',
            'kind' => 'word',
            'arabic' => 'كِتَاب',
            'arabic_plain' => 'كتاب',
            'translation_ru' => 'книга',
            'search_text' => 'книга كتاب',
            'created_at' => 1000,
            'updated_at' => 1000,
        ];
        $cols = implode(', ', array_keys($row));
        $marks = implode(', ', array_fill(0, count($row), '?'));
        $this->pdo->prepare("INSERT INTO entry ({$cols}) VALUES ({$marks})")->execute(array_values($row));

        return (int) $this->pdo->lastInsertId();
    }

    private function insertCategory(?string $ru, ?string $ar, string $author = 'dimi', ?string $ruKey = null): int
    {
        $this->pdo->prepare(
            'INSERT INTO category (created_by, name_ru, name_ru_key, name_ar, name_ar_plain, created_at) VALUES (?, ?, ?, ?, ?, 1000)'
        )->execute([
            $author,
            $ru,
            $ru === null ? null : ($ruKey ?? mb_strtolower($ru)),
            $ar,
            $ar === null ? null : preg_replace('/[\x{064B}-\x{0652}\x{0670}\x{0640}]/u', '', $ar),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    private function insertVariant(int $entry, string $dialect, string $arabic): void
    {
        $this->pdo->prepare(
            'INSERT INTO entry_variant (entry_id, dialect_id, arabic, arabic_plain, created_at, updated_at)
             SELECT ?, id, ?, ?, 1000, 1000 FROM dialect WHERE code = ?'
        )->execute([$entry, $arabic, $arabic, $dialect]);
    }

    private function insertAnswer(int $entry, string $result, ?int $chosen = null): void
    {
        $this->pdo->prepare(
            'INSERT INTO answer (user_id, entry_id, exercise_id, result, chosen_entry_id, answered_at) VALUES (1, ?, 1, ?, ?, 1000)'
        )->execute([$entry, $result, $chosen]);
    }
}
