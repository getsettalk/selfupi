<?php

declare(strict_types=1);

namespace SelfUpi\Core;

final class Str
{
    public const ORDER_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';

    /** Crockford-ish alphabet: no I, L, O, U to avoid read-aloud mistakes. */
    public const SAFE_ALPHABET = 'ABCDEFGHJKMNPQRSTVWXYZ0123456789';

    public static function random(int $length, string $alphabet = self::SAFE_ALPHABET): string
    {
        if ($length < 1) {
            throw new \InvalidArgumentException('Length must be at least 1.');
        }

        $max = strlen($alphabet) - 1;
        $out = '';

        for ($i = 0; $i < $length; $i++) {
            $out .= $alphabet[random_int(0, $max)];
        }

        return $out;
    }

    /**
     * Order identifiers are exactly 15 characters: "ORD" + 12 random A-Z0-9.
     * Kept wire-compatible with the format most UPI reconciliation tools expect.
     */
    public static function orderId(): string
    {
        return 'ORD' . self::random(12, self::ORDER_ALPHABET);
    }

    public static function token(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }

    public static function slug(string $value, int $maxLength = 60): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
        $value = trim($value, '-');

        return $value === '' ? 'item' : substr($value, 0, $maxLength);
    }

    public static function mask(string $value, int $visible = 4): string
    {
        $length = strlen($value);

        if ($length <= $visible) {
            return str_repeat('•', max(0, $length));
        }

        return substr($value, 0, $visible) . str_repeat('•', min(24, $length - $visible));
    }

    public static function limit(string $value, int $length, string $end = '…'): string
    {
        if (mb_strlen($value) <= $length) {
            return $value;
        }

        return mb_substr($value, 0, $length) . $end;
    }

    /** Timing-safe comparison that never short-circuits on length. */
    public static function secureEquals(string $known, string $given): bool
    {
        return hash_equals($known, $given);
    }
}
