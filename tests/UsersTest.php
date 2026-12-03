<?php

declare(strict_types=1);

namespace Arab\Tests;

use Arab\Tests\Support\Database;
use Arab\Users;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class UsersTest extends TestCase
{
    private PDO $pdo;
    private Users $users;

    protected function setUp(): void
    {
        $this->pdo = Database::migrated();
        $this->users = new Users($this->pdo);
    }

    public function testMigrationRegistersStinerAndDouna(): void
    {
        $names = $this->pdo->query('SELECT name FROM user ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);

        self::assertSame(['stiner', 'douna'], $names);
    }

    public function testKnownUserIsFoundWithEmptyRole(): void
    {
        $user = $this->users->findByName('douna');

        self::assertNotNull($user);
        self::assertSame('douna', $user['name']);
        self::assertNull($user['role']);
        self::assertGreaterThan(0, $user['id']);
    }

    public function testUnknownUserIsNotFound(): void
    {
        self::assertNull($this->users->findByName('andreas'));
        self::assertNull($this->users->findByName(''));
    }

    public function testNameIsCaseSensitiveLikeAuthelia(): void
    {
        self::assertNull($this->users->findByName('Stiner'));
        self::assertNull($this->users->findByName('STINER'));
    }

    public function testNamesAreUnique(): void
    {
        $this->expectException(PDOException::class);
        $this->pdo->exec("INSERT INTO user (name, created_at) VALUES ('stiner', 1000)");
    }

    public function testEmptyNameIsRejected(): void
    {
        $this->expectException(PDOException::class);
        $this->pdo->exec("INSERT INTO user (name, created_at) VALUES ('', 1000)");
    }
}
