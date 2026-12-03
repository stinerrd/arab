<?php

declare(strict_types=1);

namespace Arab\Tests;

use Arab\StudyLanguage;
use Arab\Tests\Support\Database;
use Arab\UserSettings;
use PDO;
use PHPUnit\Framework\TestCase;

final class StudyLanguageTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = Database::migrated();
    }

    private function idOf(string $name): int
    {
        $st = $this->pdo->prepare('SELECT id FROM user WHERE name = ?');
        $st->execute([$name]);

        return (int) $st->fetchColumn();
    }

    public function testDounaLearnsRussianWithArabicInterface(): void
    {
        $douna = $this->idOf('douna');

        self::assertSame('ru', StudyLanguage::of($this->pdo, $douna));
        self::assertSame('ar', (new UserSettings($this->pdo))->get($douna, 'ui_lang'));
    }

    public function testDefaultIsArabic(): void
    {
        self::assertSame('ar', StudyLanguage::of($this->pdo, $this->idOf('stiner')));
    }

    public function testSaveKeepsOnlyKnownLanguages(): void
    {
        $stiner = $this->idOf('stiner');

        StudyLanguage::save($this->pdo, $stiner, 'ru');
        self::assertSame('ru', StudyLanguage::of($this->pdo, $stiner));
        self::assertSame('ru', StudyLanguage::current());

        StudyLanguage::save($this->pdo, $stiner, 'de');
        self::assertSame('ar', StudyLanguage::of($this->pdo, $stiner));
    }

    public function testOtherIsTheQuestionLanguage(): void
    {
        self::assertSame('ar', StudyLanguage::other('ru'));
        self::assertSame('ru', StudyLanguage::other('ar'));
    }
}
