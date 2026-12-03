<?php

declare(strict_types=1);

namespace Arab;

use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;

/**
 * Соединение с MySQL. Одно на запрос, открывается лениво: страница, которой
 * база не нужна (404, /health), не подключается.
 */
final class Db
{
    /**
     * STRICT_ALL_TABLES — строка в INT-колонке ошибка, а не молчаливый 0 (то,
     * ради чего в SQLite были таблицы STRICT). NO_BACKSLASH_ESCAPES — обратная
     * косая в строке SQL обычный символ, как в SQLite: на этом стоит
     * `LIKE ? ESCAPE '\'`.
     */
    private const SQL_MODE = 'STRICT_ALL_TABLES,NO_BACKSLASH_ESCAPES,ONLY_FULL_GROUP_BY,'
        . 'NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $cfg = Config::database();
            self::$pdo = self::connect($cfg['dsn'], $cfg['user'], $cfg['password']);
        }

        return self::$pdo;
    }

    /** Отдельно от pdo(), чтобы тесты и скрипты получали те же настройки. */
    public static function connect(string $dsn, string $user, string $password): PDO
    {
        try {
            $pdo = new PDO($dsn, $user, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                // Настоящие prepared statements: эмуляция превращает числа в
                // строки и ломает LIMIT ?.
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
        } catch (PDOException $e) {
            // В тексте ошибки PDO есть адрес и имя пользователя: только в лог.
            error_log('arab: нет соединения с базой: ' . $e->getMessage());

            throw new RuntimeException('База недоступна');
        }

        // utf8mb4_bin и для литералов в запросах, а не только для колонок:
        // сравнение побайтно, регистр и огласовки приводит код.
        $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_bin, time_zone = '+00:00', sql_mode = '" . self::SQL_MODE . "'");

        return $pdo;
    }

    /** @param array<string|int, mixed> $params */
    public static function query(string $sql, array $params = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);

        return $st;
    }

    /**
     * @param array<string|int, mixed> $params
     * @return array<string, mixed>|null
     */
    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param array<string|int, mixed> $params
     * @return list<array<string, mixed>>
     */
    public static function all(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    /** @param array<string|int, mixed> $params */
    public static function value(string $sql, array $params = []): mixed
    {
        $value = self::query($sql, $params)->fetchColumn();

        return $value === false ? null : $value;
    }

    public static function transaction(callable $fn): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();

        try {
            $result = $fn($pdo);
            $pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            $pdo->rollBack();

            throw $e;
        }
    }
}
