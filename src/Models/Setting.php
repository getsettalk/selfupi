<?php

declare(strict_types=1);

namespace SelfUpi\Models;

use SelfUpi\Core\Db;

final class Setting
{
    /** @var array<string, string|null> */
    private static array $cache = [];

    public static function get(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, self::$cache)) {
            return self::$cache[$key] ?? $default;
        }

        $row = Db::selectOne('SELECT value FROM settings WHERE key_name = ?', [$key]);
        $value = $row === null ? null : ($row['value'] === null ? null : (string) $row['value']);

        self::$cache[$key] = $value;

        return $value ?? $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::get($key);

        return $value === null ? $default : in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
    }

    public static function int(string $key, int $default = 0): int
    {
        $value = self::get($key);

        return $value === null || !is_numeric($value) ? $default : (int) $value;
    }

    public static function put(string $key, ?string $value): void
    {
        $exists = Db::selectOne('SELECT id FROM settings WHERE key_name = ?', [$key]);

        if ($exists === null) {
            Db::insert('settings', ['key_name' => $key, 'value' => $value, 'updated_at' => Db::now()]);
        } else {
            Db::update('settings', ['value' => $value, 'updated_at' => Db::now()], ['id' => (int) $exists['id']]);
        }

        self::$cache[$key] = $value;
    }

    /** @return array<string, string|null> */
    public static function all(): array
    {
        $out = [];

        foreach (Db::select('SELECT key_name, value FROM settings') as $row) {
            $out[(string) $row['key_name']] = $row['value'] === null ? null : (string) $row['value'];
        }

        return $out;
    }

    public static function flushCache(): void
    {
        self::$cache = [];
    }
}
