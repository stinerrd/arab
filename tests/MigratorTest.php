<?php

declare(strict_types=1);

namespace Arab\Tests;

use Arab\DbDump;
use Arab\Migrator;
use Arab\Tests\Support\Database;
use PDO;
use PHPUnit\Framework\TestCase;

final class MigratorTest extends TestCase
{
    private string $dir;
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/arab-migrator-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->pdo = Database::fresh('arab_test_migrator');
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
        file_put_contents($this->dir . '/001_a.sql', 'CREATE TABLE a (x INT);');
        $migrator = new Migrator($this->pdo, $this->dir);

        self::assertSame(['001_a.sql', '002_b.sql'], $migrator->pending());

        foreach ($migrator->pending() as $name) {
            $migrator->apply($name, 1000);
        }

        self::assertSame([], $migrator->pending());
        self::assertSame(['001_a.sql' => 1000, '002_b.sql' => 1000], $migrator->applied());
        $this->pdo->exec("INSERT INTO a (x, y) VALUES (1, 'ok')");
    }

    public function testFailedMigrationIsNotRecordedAndNamesTheStatement(): void
    {
        file_put_contents($this->dir . '/001_broken.sql', "CREATE TABLE a (x INT);\nCREATE TABLE oops (;\n");
        $migrator = new Migrator($this->pdo, $this->dir);

        try {
            $migrator->apply('001_broken.sql', 1000);
            self::fail('Ожидалась ошибка');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('оператор 2', $e->getMessage());
        }

        self::assertSame(['001_broken.sql'], $migrator->pending());
    }

    public function testErrorInLaterStatementIsNotSwallowed(): void
    {
        file_put_contents($this->dir . '/001_a.sql', "CREATE TABLE a (x INT);\nINSERT INTO a VALUES ('не число');\n");
        $migrator = new Migrator($this->pdo, $this->dir);

        $this->expectException(\RuntimeException::class);
        $migrator->apply('001_a.sql', 1000);
    }

    public function testStatementsSkipCommentsAndKeepSemicolonsInsideLines(): void
    {
        $sql = <<<'SQL'
            -- комментарий; с точкой с запятой;
            CREATE TABLE a (
                -- ещё один;
                x VARCHAR(10) DEFAULT 'a;b'
            );
            INSERT INTO a VALUES ('x');
            SQL;

        self::assertCount(2, Migrator::statements($sql));
        self::assertStringContainsString("'a;b'", Migrator::statements($sql)[0]);
    }

    public function testDumpRestoresTheSameData(): void
    {
        $text = "кавычка ' и косая \\ и سِكِّين";
        $this->pdo->exec('CREATE TABLE t (id INT PRIMARY KEY, v TEXT, f DOUBLE, n INT)');
        $this->pdo->prepare('INSERT INTO t VALUES (1, ?, 2.5, NULL)')->execute([$text]);
        $file = $this->dir . '/dump.sql';

        (new DbDump($this->pdo))->write($file);
        $this->pdo->exec('DROP TABLE t');

        foreach (Migrator::statements((string) file_get_contents($file)) as $statement) {
            $this->pdo->exec($statement);
        }

        $row = $this->pdo->query('SELECT v, f, n FROM t WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        self::assertSame(['v' => $text, 'f' => 2.5, 'n' => null], $row);
        self::assertSame('600', decoct(fileperms($file) & 0777));
    }

    public function testDumpRestoresBinaryAudioByteForByte(): void
    {
        $audio = "\x00\xFF\xFEID3\x00" . random_bytes(2000) . "\xFF\xFE\x00";
        $text = 'سِكِّين — нож';
        $this->pdo->exec('CREATE TABLE b (id INT PRIMARY KEY, audio MEDIUMBLOB, label VARCHAR(50)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin');
        $st = $this->pdo->prepare('INSERT INTO b VALUES (1, ?, ?)');
        $st->bindValue(1, $audio, PDO::PARAM_LOB);
        $st->bindValue(2, $text);
        $st->execute();
        $file = $this->dir . '/dump.sql';

        (new DbDump($this->pdo))->write($file);
        $this->pdo->exec('DROP TABLE b');

        foreach (Migrator::statements((string) file_get_contents($file)) as $statement) {
            $this->pdo->exec($statement);
        }

        $row = $this->pdo->query('SELECT audio, label FROM b WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        self::assertSame(bin2hex($audio), bin2hex((string) $row['audio']));
        self::assertSame($text, $row['label']);
        self::assertSame(1, (int) $this->pdo->query('SELECT 1')->fetchColumn());
    }

    public function testProjectMigrationsApplyToEmptyDatabase(): void
    {
        $migrator = new Migrator($this->pdo, dirname(__DIR__) . '/db/migrations');

        foreach ($migrator->pending() as $name) {
            $migrator->apply($name, 1000);
        }

        self::assertSame([], $migrator->pending());
    }
}
