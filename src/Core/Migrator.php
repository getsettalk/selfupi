<?php

declare(strict_types=1);

namespace SelfUpi\Core;

/**
 * File-based migrations that run on both SQLite and MySQL.
 *
 * Each .sql file may use portable tokens ({{ID}}, {{FK}}, {{BOOL}}, …) which are
 * expanded for the active driver, and separates statements with a `;` at the end
 * of a line.
 */
final class Migrator
{
    public function __construct(private readonly string $path)
    {
    }

    /** @return array<int, string> names of migrations that were applied */
    public function run(?callable $logger = null): array
    {
        $this->ensureTable();

        $applied = $this->appliedNames();
        $ran = [];

        foreach ($this->files() as $file) {
            $name = basename($file);

            if (in_array($name, $applied, true)) {
                continue;
            }

            $sql = file_get_contents($file);

            if ($sql === false) {
                throw new \RuntimeException('Could not read migration: ' . $file);
            }

            $statements = $this->statements($sql);

            $apply = static function () use ($statements, $name): void {
                foreach ($statements as $statement) {
                    Db::connect()->exec($statement);
                }

                Db::insert('migrations', [
                    'name' => $name,
                    'applied_at' => Db::now(),
                ]);
            };

            // SQLite can roll back DDL, so a failed migration leaves nothing
            // behind. MySQL commits implicitly on CREATE TABLE, which would
            // destroy the surrounding transaction, so it runs unwrapped.
            if (Db::isSqlite()) {
                Db::transaction($apply);
            } else {
                $apply();
            }

            $ran[] = $name;

            if ($logger !== null) {
                $logger($name);
            }
        }

        return $ran;
    }

    /** @return array<int, string> */
    public function pending(): array
    {
        $this->ensureTable();
        $applied = $this->appliedNames();

        $pending = [];
        foreach ($this->files() as $file) {
            $name = basename($file);
            if (!in_array($name, $applied, true)) {
                $pending[] = $name;
            }
        }

        return $pending;
    }

    /** @return array<int, string> */
    private function files(): array
    {
        $files = glob(rtrim($this->path, '/') . '/*.sql') ?: [];
        sort($files, SORT_STRING);

        return $files;
    }

    /** @return array<int, string> */
    private function appliedNames(): array
    {
        $rows = Db::select('SELECT name FROM migrations ORDER BY id ASC');

        return array_map(static fn (array $row): string => (string) $row['name'], $rows);
    }

    private function ensureTable(): void
    {
        $sql = Db::isSqlite()
            ? 'CREATE TABLE IF NOT EXISTS migrations (
                   id INTEGER PRIMARY KEY AUTOINCREMENT,
                   name TEXT NOT NULL UNIQUE,
                   applied_at TEXT NOT NULL
               )'
            : 'CREATE TABLE IF NOT EXISTS migrations (
                   id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                   name VARCHAR(191) NOT NULL UNIQUE,
                   applied_at DATETIME NOT NULL
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        Db::connect()->exec($sql);
    }

    /** @return array<int, string> */
    private function statements(string $sql): array
    {
        $sql = strtr($sql, $this->tokens());

        $parts = preg_split('/;\s*$/m', $sql) ?: [];
        $statements = [];

        foreach ($parts as $part) {
            $part = trim($part);

            if ($part !== '') {
                $statements[] = $part;
            }
        }

        return $statements;
    }

    /** @return array<string, string> */
    private function tokens(): array
    {
        if (Db::isSqlite()) {
            return [
                '{{ID}}' => 'INTEGER PRIMARY KEY AUTOINCREMENT',
                '{{FK}}' => 'INTEGER',
                '{{STR}}' => 'TEXT',
                '{{TEXT}}' => 'TEXT',
                '{{BOOL}}' => 'INTEGER',
                '{{INT}}' => 'INTEGER',
                '{{BIGINT}}' => 'INTEGER',
                '{{DATETIME}}' => 'TEXT',
                '{{JSON}}' => 'TEXT',
                '{{ENGINE}}' => '',
            ];
        }

        return [
            '{{ID}}' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY',
            '{{FK}}' => 'BIGINT UNSIGNED',
            '{{STR}}' => 'VARCHAR(191)',
            '{{TEXT}}' => 'TEXT',
            '{{BOOL}}' => 'TINYINT(1)',
            '{{INT}}' => 'INT',
            '{{BIGINT}}' => 'BIGINT',
            '{{DATETIME}}' => 'DATETIME',
            '{{JSON}}' => 'JSON',
            '{{ENGINE}}' => 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ];
    }
}
