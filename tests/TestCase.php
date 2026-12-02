<?php

declare(strict_types=1);

namespace SelfUpi\Tests;

/**
 * A deliberately small assertion library — the whole point of SelfUPI is that
 * it installs with no Composer step, and that includes running its tests.
 */
final class Suite
{
    public static int $passed = 0;
    public static int $failed = 0;

    /** @var array<int, string> */
    public static array $failures = [];

    public static string $currentGroup = '';

    public static function group(string $name): void
    {
        self::$currentGroup = $name;
        fwrite(STDOUT, "\n\033[1m" . $name . "\033[0m\n");
    }

    public static function test(string $name, callable $body): void
    {
        try {
            $body();
            self::$passed++;
            fwrite(STDOUT, "  \033[32m✓\033[0m " . $name . "\n");
        } catch (\Throwable $e) {
            self::$failed++;
            $label = self::$currentGroup . ' › ' . $name;
            self::$failures[] = $label . "\n      " . $e->getMessage()
                . "\n      at " . basename($e->getFile()) . ':' . $e->getLine();
            fwrite(STDOUT, "  \033[31m✗\033[0m " . $name . "\n      \033[31m" . $e->getMessage() . "\033[0m\n");
        }
    }
}

final class Assert
{
    public static function true(bool $value, string $message = 'Expected true'): void
    {
        if (!$value) {
            throw new \RuntimeException($message);
        }
    }

    public static function false(bool $value, string $message = 'Expected false'): void
    {
        if ($value) {
            throw new \RuntimeException($message);
        }
    }

    public static function same(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new \RuntimeException(
                ($message !== '' ? $message . ' — ' : '')
                . 'expected ' . self::describe($expected) . ', got ' . self::describe($actual)
            );
        }
    }

    public static function equals(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected != $actual) {
            throw new \RuntimeException(
                ($message !== '' ? $message . ' — ' : '')
                . 'expected ' . self::describe($expected) . ', got ' . self::describe($actual)
            );
        }
    }

    public static function notNull(mixed $value, string $message = 'Expected a value, got null'): void
    {
        if ($value === null) {
            throw new \RuntimeException($message);
        }
    }

    public static function null(mixed $value, string $message = 'Expected null'): void
    {
        if ($value !== null) {
            throw new \RuntimeException($message . ' — got ' . self::describe($value));
        }
    }

    public static function contains(string $needle, string $haystack, string $message = ''): void
    {
        if (!str_contains($haystack, $needle)) {
            throw new \RuntimeException(
                ($message !== '' ? $message . ' — ' : '')
                . 'expected to find ' . self::describe($needle) . ' in ' . self::describe(mb_substr($haystack, 0, 300))
            );
        }
    }

    public static function notContains(string $needle, string $haystack, string $message = ''): void
    {
        if (str_contains($haystack, $needle)) {
            throw new \RuntimeException(
                ($message !== '' ? $message . ' — ' : '') . 'did not expect to find ' . self::describe($needle)
            );
        }
    }

    public static function throws(string $expectedClass, callable $body, string $message = ''): \Throwable
    {
        try {
            $body();
        } catch (\Throwable $e) {
            if (!$e instanceof $expectedClass) {
                throw new \RuntimeException(
                    ($message !== '' ? $message . ' — ' : '')
                    . 'expected ' . $expectedClass . ', got ' . $e::class . ' (' . $e->getMessage() . ')'
                );
            }

            return $e;
        }

        throw new \RuntimeException(($message !== '' ? $message . ' — ' : '') . 'expected ' . $expectedClass . ' to be thrown');
    }

    private static function describe(mixed $value): string
    {
        return match (true) {
            is_string($value) => '"' . $value . '"',
            is_bool($value) => $value ? 'true' : 'false',
            $value === null => 'null',
            is_array($value) => 'array(' . count($value) . ') ' . json_encode($value),
            is_object($value) => $value::class,
            default => (string) $value,
        };
    }
}
