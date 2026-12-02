<?php

declare(strict_types=1);

namespace SelfUpi\Core;

use PDO;
use PDOException;
use PDOStatement;

/**
 * Thin PDO wrapper. Every query in SelfUPI goes through here with bound
 * parameters — there is no string interpolation of user input anywhere.
 */
final class Db
{
    private static ?PDO $pdo = null;

    private static string $driver = 'sqlite';

    public static function connect(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $driver = Config::string('db.driver', 'sqlite');
        self::$driver = $driver;

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ];

        try {
            if ($driver === 'sqlite') {
                $path = Config::string('db.sqlite_path');
                $directory = dirname($path);

                if (!is_dir($directory)) {
                    @mkdir($directory, 0775, true);
                }

                self::$pdo = new PDO('sqlite:' . $path, null, null, $options);
                self::$pdo->exec('PRAGMA journal_mode = WAL');
                self::$pdo->exec('PRAGMA foreign_keys = ON');
                self::$pdo->exec('PRAGMA busy_timeout = 5000');
            } else {
                $dsn = sprintf(
                    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                    Config::string('db.host', '127.0.0.1'),
                    Config::int('db.port', 3306),
                    Config::string('db.database'),
                    Config::string('db.charset', 'utf8mb4')
                );

                self::$pdo = new PDO(
                    $dsn,
                    Config::string('db.username'),
                    Config::string('db.password'),
                    $options
                );
                self::$pdo->exec("SET sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");
            }
        } catch (PDOException $e) {
            throw new \RuntimeException('Database connection failed: ' . $e->getMessage(), 0, $e);
        }

        return self::$pdo;
    }

    public static function driver(): string
    {
        self::connect();

        return self::$driver;
    }

    public static function isSqlite(): bool
    {
        return self::driver() === 'sqlite';
    }

    /** @param array<string|int, mixed> $bindings */
    public static function run(string $sql, array $bindings = []): PDOStatement
    {
        $statement = self::connect()->prepare($sql);

        foreach ($bindings as $key => $value) {
            $parameter = is_int($key) ? $key + 1 : $key;

            $type = match (true) {
                is_int($value) => PDO::PARAM_INT,
                is_bool($value) => PDO::PARAM_INT,
                $value === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            };

            $statement->bindValue($parameter, is_bool($value) ? (int) $value : $value, $type);
        }

        $statement->execute();

        return $statement;
    }

    /**
     * @param array<string|int, mixed> $bindings
     * @return array<int, array<string, mixed>>
     */
    public static function select(string $sql, array $bindings = []): array
    {
        return self::run($sql, $bindings)->fetchAll();
    }

    /**
     * @param array<string|int, mixed> $bindings
     * @return array<string, mixed>|null
     */
    public static function selectOne(string $sql, array $bindings = []): ?array
    {
        $row = self::run($sql, $bindings)->fetch();

        return $row === false ? null : $row;
    }

    /** @param array<string|int, mixed> $bindings */
    public static function scalar(string $sql, array $bindings = []): mixed
    {
        $value = self::run($sql, $bindings)->fetchColumn();

        return $value === false ? null : $value;
    }

    /** @param array<string, mixed> $data */
    public static function insert(string $table, array $data): int
    {
        $columns = array_keys($data);
        $placeholders = array_map(static fn (string $c): string => ':' . $c, $columns);

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            self::quoteIdentifier($table),
            implode(', ', array_map([self::class, 'quoteIdentifier'], $columns)),
            implode(', ', $placeholders)
        );

        $bindings = [];
        foreach ($data as $column => $value) {
            $bindings[':' . $column] = $value;
        }

        self::run($sql, $bindings);

        return (int) self::connect()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $where
     */
    public static function update(string $table, array $data, array $where): int
    {
        if ($data === [] || $where === []) {
            throw new \InvalidArgumentException('update() needs both data and a where clause.');
        }

        $sets = [];
        $bindings = [];

        foreach ($data as $column => $value) {
            $sets[] = self::quoteIdentifier($column) . ' = :set_' . $column;
            $bindings[':set_' . $column] = $value;
        }

        $conditions = [];
        foreach ($where as $column => $value) {
            $conditions[] = self::quoteIdentifier($column) . ' = :where_' . $column;
            $bindings[':where_' . $column] = $value;
        }

        $sql = sprintf(
            'UPDATE %s SET %s WHERE %s',
            self::quoteIdentifier($table),
            implode(', ', $sets),
            implode(' AND ', $conditions)
        );

        return self::run($sql, $bindings)->rowCount();
    }

    /** @param array<string, mixed> $where */
    public static function delete(string $table, array $where): int
    {
        if ($where === []) {
            throw new \InvalidArgumentException('delete() needs a where clause.');
        }

        $conditions = [];
        $bindings = [];

        foreach ($where as $column => $value) {
            $conditions[] = self::quoteIdentifier($column) . ' = :' . $column;
            $bindings[':' . $column] = $value;
        }

        $sql = sprintf(
            'DELETE FROM %s WHERE %s',
            self::quoteIdentifier($table),
            implode(' AND ', $conditions)
        );

        return self::run($sql, $bindings)->rowCount();
    }

    public static function transaction(callable $callback): mixed
    {
        $pdo = self::connect();

        if ($pdo->inTransaction()) {
            return $callback();
        }

        $pdo->beginTransaction();

        try {
            $result = $callback();

            // A statement inside the callback may have committed implicitly
            // (MySQL does this for DDL), in which case there is nothing left
            // to commit and PDO would throw.
            if ($pdo->inTransaction()) {
                $pdo->commit();
            }

            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }
    }

    /** Identifiers come from our own code only; this is belt-and-braces. */
    public static function quoteIdentifier(string $identifier): string
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier) !== 1) {
            throw new \InvalidArgumentException('Unsafe SQL identifier: ' . $identifier);
        }

        return self::driver() === 'mysql' ? '`' . $identifier . '`' : '"' . $identifier . '"';
    }

    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    /** Test helper: drop the live connection so a new config can take effect. */
    public static function disconnect(): void
    {
        self::$pdo = null;
    }
}
