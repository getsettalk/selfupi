<?php

declare(strict_types=1);

namespace SelfUpi\Core;

/**
 * Minimal .env reader. No external dependency, no shell escaping surprises.
 *
 * Supports:  KEY=value  |  KEY="value with spaces"  |  KEY='raw value'  |  # comments
 */
final class Env
{
    /** @var array<string, string> */
    private static array $values = [];

    private static bool $loaded = false;

    public static function load(string $path): void
    {
        self::$loaded = true;

        if (!is_file($path) || !is_readable($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $position = strpos($line, '=');
            if ($position === false) {
                continue;
            }

            $key = trim(substr($line, 0, $position));
            $value = trim(substr($line, $position + 1));

            if ($key === '') {
                continue;
            }

            $value = self::unquote($value);
            self::$values[$key] = $value;
        }
    }

    private static function unquote(string $value): string
    {
        $length = strlen($value);

        if ($length >= 2) {
            $first = $value[0];
            $last = $value[$length - 1];

            if ($first === '"' && $last === '"') {
                $inner = substr($value, 1, -1);

                return str_replace(['\\n', '\\r', '\\t', '\\"', '\\\\'], ["\n", "\r", "\t", '"', '\\'], $inner);
            }

            if ($first === "'" && $last === "'") {
                return substr($value, 1, -1);
            }
        }

        // Strip a trailing inline comment on unquoted values only.
        $hash = strpos($value, ' #');
        if ($hash !== false) {
            $value = rtrim(substr($value, 0, $hash));
        }

        return $value;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, self::$values)) {
            return self::$values[$key];
        }

        $fromServer = $_SERVER[$key] ?? $_ENV[$key] ?? getenv($key);

        if ($fromServer === false || $fromServer === null) {
            return $default;
        }

        return (string) $fromServer;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::get($key);

        if ($value === null || $value === '') {
            return $default;
        }

        return in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
    }

    public static function int(string $key, int $default = 0): int
    {
        $value = self::get($key);

        return $value === null || $value === '' ? $default : (int) $value;
    }

    public static function isLoaded(): bool
    {
        return self::$loaded;
    }

    /** @return array<string, string> */
    public static function all(): array
    {
        return self::$values;
    }
}
