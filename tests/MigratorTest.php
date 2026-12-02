<?php

declare(strict_types=1);

namespace Arab\Tests;

use Arab\Db;
use Arab\Migrator;
use PDO;
use PHPUnit\Framework\TestCase;

final class MigratorTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/arab-migrator-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    public function testAppliesInOrderAndRemembers(): void
    {
        file_put_contents($this->dir . '/002_b.sql', 'ALTER TABLE a ADD COLUMN y TEXT;');
        file_put_contents($this->dir . '/001_a.sql', 'CREATE TABLE a (x INTEGER);');
        $pdo = Db::connect(':memory:');
        $migrator = new Migrator($pdo, $this->dir);

        self::assertSame(['001_a.sql', '002_b.sql'], $migrator->pending());

        foreach ($migrator->pending() as $name) {
            $migrator->apply($name, 1000);
        }

        self::assertSame([], $migrator->pending());
        self::assertSame(['001_a.sql' => 1000, '002_b.sql' => 1000], $migrator->applied());
        $pdo->exec("INSERT INTO a (x, y) VALUES (1, 'ok')");
    }

    public function testFailedMigrationLeavesNoTrace(): void
    {
        file_put_contents($this->dir . '/001_broken.sql', 'CREATE TABLE a (x INTEGER); CREATE TABLE oops (;');
        $pdo = Db::connect(':memory:');
        $migrator = new Migrator($pdo, $this->dir);

        try {
            $migrator->apply('001_broken.sql', 1000);
            self::fail('Ожидалась ошибка');
        } catch (\PDOException) {
        }

        self::assertSame(['001_broken.sql'], $migrator->pending());
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE name = 'a'")->fetchAll();
        self::assertSame([], $tables);
    }

    public function testForeignKeysAreEnforced(): void
    {
        $pdo = Db::connect(':memory:');
        $pdo->exec('CREATE TABLE p (id INTEGER PRIMARY KEY); CREATE TABLE c (p_id INTEGER REFERENCES p(id))');

        $this->expectException(\PDOException::class);
        $pdo->exec('INSERT INTO c (p_id) VALUES (42)');
    }

    public function testBackupIsReadableCopy(): void
    {
        $file = $this->dir . '/live.sqlite';
        $pdo = Db::connect($file);
        $pdo->exec("CREATE TABLE t (v TEXT); INSERT INTO t VALUES ('слово')");

        (new Migrator($pdo, $this->dir))->backup($this->dir . '/copy.sqlite');

        $copy = new PDO('sqlite:' . $this->dir . '/copy.sqlite');
        self::assertSame('слово', $copy->query('SELECT v FROM t')->fetchColumn());
    }

    public function testProjectMigrationsApplyToEmptyDatabase(): void
    {
        $migrator = new Migrator(Db::connect(':memory:'), dirname(__DIR__) . '/db/migrations');

        foreach ($migrator->pending() as $name) {
            $migrator->apply($name, 1000);
        }

        self::assertSame([], $migrator->pending());
    }
}
