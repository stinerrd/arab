<?php

declare(strict_types=1);

namespace Arab\Tests\Dictionary;

use Arab\Dictionary\Categories;
use Arab\Dictionary\Entries;
use Arab\Dictionary\EntryForm;
use Arab\Dictionary\EntryLimit;
use Arab\Progress\Day;
use Arab\Tests\Support\Database;
use Arab\UserSettings;
use PDO;
use PHPUnit\Framework\TestCase;

final class EntryLimitTest extends TestCase
{
    // 2026-12-16 10:00 по Берлину (UTC+1).
    private const NOW = 1797411600;

    private PDO $pdo;
    private Entries $entries;
    private EntryLimit $limit;
    private int $douna;
    private int $stiner;

    protected function setUp(): void
    {
        $this->pdo = Database::migrated();
        $this->entries = new Entries($this->pdo, new Categories($this->pdo));
        $this->limit = new EntryLimit($this->pdo);
        $this->douna = $this->userId('douna');
        $this->stiner = $this->userId('stiner');
    }

    public function testMigrationLimitsDounaToThreeAndNobodyElse(): void
    {
        self::assertSame(3, $this->limit->limit($this->douna));
        self::assertNull($this->limit->limit($this->stiner));
        self::assertNull($this->left($this->stiner, 'stiner'));
    }

    public function testCountsOwnEntriesOfTheBerlinDay(): void
    {
        self::assertSame(3, $this->left($this->douna, 'douna'));

        // Вчера по Берлину: 23:30 15.12 — это уже 22:30 UTC, но день прошлый.
        $this->add('douna', 'بَيْت', 'дом', Day::start(self::NOW, Day::zone()) - 1800);
        // Чужая запись сегодня.
        $this->add('stiner', 'قَلَم', 'ручка', self::NOW);
        self::assertSame(3, $this->left($this->douna, 'douna'));

        $this->add('douna', 'كِتَاب', 'книга', Day::start(self::NOW, Day::zone()));
        $this->add('douna', 'بَاب', 'дверь', self::NOW - 60);
        self::assertSame(1, $this->left($this->douna, 'douna'));

        $last = $this->add('douna', 'شَمْس', 'солнце', self::NOW);
        self::assertSame(0, $this->left($this->douna, 'douna'));

        // Удалённая запись место освобождает.
        $this->entries->delete($last);
        self::assertSame(1, $this->left($this->douna, 'douna'));
    }

    public function testNeverNegativeAndZeroMeansNothing(): void
    {
        (new UserSettings($this->pdo))->set($this->douna, EntryLimit::NAME, 0);
        self::assertSame(0, $this->left($this->douna, 'douna'));

        (new UserSettings($this->pdo))->set($this->douna, EntryLimit::NAME, 1);
        $this->add('douna', 'بَاب', 'дверь', self::NOW);
        $this->add('douna', 'شَمْس', 'солнце', self::NOW);
        self::assertSame(0, $this->left($this->douna, 'douna'));
    }

    public function testBrokenSettingMeansNoLimit(): void
    {
        (new UserSettings($this->pdo))->set($this->douna, EntryLimit::NAME, 'три');
        self::assertNull($this->left($this->douna, 'douna'));

        (new UserSettings($this->pdo))->set($this->douna, EntryLimit::NAME, -1);
        self::assertNull($this->left($this->douna, 'douna'));
    }

    private function left(int $userId, string $author): ?int
    {
        return $this->limit->left($userId, $author, self::NOW, Day::zone());
    }

    private function add(string $author, string $arabic, string $ru, int $at): int
    {
        $form = EntryForm::fromPost(['arabic' => $arabic, 'translation_ru' => $ru, 'kind' => 'word']);
        self::assertTrue($form->isValid(), implode(', ', $form->errors));

        return $this->entries->create($author, $form, $at);
    }

    private function userId(string $name): int
    {
        $st = $this->pdo->prepare('SELECT id FROM user WHERE name = ?');
        $st->execute([$name]);

        return (int) $st->fetchColumn();
    }
}
