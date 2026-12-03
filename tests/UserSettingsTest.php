<?php

declare(strict_types=1);

namespace Arab\Tests;

use Arab\I18n;
use Arab\Migrator;
use Arab\Tests\Support\Database;
use Arab\UserSettings;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class UserSettingsTest extends TestCase
{
    private PDO $pdo;
    private UserSettings $settings;

    protected function setUp(): void
    {
        $this->pdo = Database::migrated();
        $this->settings = new UserSettings($this->pdo);
    }

    protected function tearDown(): void
    {
        I18n::setLang('ru');
    }

    public function testMissingSettingIsNull(): void
    {
        self::assertNull($this->settings->get(1, 'ui_lang'));
    }

    public function testValueIsStoredAsJsonAndOverwritten(): void
    {
        $this->settings->set(1, 'suggest_quota', ['date' => '2026-12-03', 'count' => 1]);
        $this->settings->set(1, 'suggest_quota', ['date' => '2026-12-03', 'count' => 2]);

        self::assertSame(['date' => '2026-12-03', 'count' => 2], $this->settings->get(1, 'suggest_quota'));
        self::assertSame('{"date":"2026-12-03","count":2}', $this->pdo->query('SELECT value FROM user_setting')->fetchColumn());
    }

    public function testSettingsArePerUser(): void
    {
        I18n::save($this->pdo, 1, 'ar');
        I18n::save($this->pdo, 2, 'ru');

        I18n::load($this->pdo, 1);
        self::assertSame('ar', I18n::lang());
        I18n::load($this->pdo, 2);
        self::assertSame('ru', I18n::lang());
    }

    public function testUnknownLanguageFallsBackToRussian(): void
    {
        $this->settings->set(1, 'ui_lang', 'klingon');

        I18n::load($this->pdo, 1);

        self::assertSame('ru', I18n::lang());
    }

    public function testSettingNeedsExistingUser(): void
    {
        $this->expectException(PDOException::class);
        $this->settings->set(999, 'ui_lang', 'ru');
    }

    public function testDeletingUserRemovesSettings(): void
    {
        $this->settings->set(2, 'ui_lang', 'ar');

        $this->pdo->exec('DELETE FROM user WHERE id = 2');

        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM user_setting')->fetchColumn());
    }

    public function testMigrationMovesSettingsOfKnownUsersByName(): void
    {
        $pdo = Database::fresh('arab_test_settings');
        $dir = dirname(__DIR__) . '/db/migrations';
        $migrator = new Migrator($pdo, $dir);
        $migrator->apply('001_schema.sql', 1000);
        $migrator->apply('002_user.sql', 1000);
        $pdo->exec(<<<'SQL'
            INSERT INTO setting (owner, name, value) VALUES
                ('stiner', 'ui_lang', '"ar"'),
                ('stiner', 'suggest_quota', '{"date":"2026-12-02","count":14}'),
                ('douna', 'ui_lang', '"ru"'),
                ('ghost', 'ui_lang', '"ar"')
            SQL);

        $migrator->apply('003_user_setting.sql', 1000);

        $rows = $pdo->query(
            'SELECT u.name, s.name AS setting, s.value FROM user_setting s JOIN user u ON u.id = s.user_id ORDER BY u.id, s.name'
        )->fetchAll(PDO::FETCH_NUM);
        self::assertSame([
            ['stiner', 'suggest_quota', '{"date":"2026-12-02","count":14}'],
            ['stiner', 'ui_lang', '"ar"'],
            ['douna', 'ui_lang', '"ru"'],
        ], $rows);
        self::assertSame([], $pdo->query("SHOW TABLES LIKE 'setting'")->fetchAll());
    }
}
