<?php

declare(strict_types=1);

namespace SelfUpi\Support;

/**
 * Webhook signatures.
 *
 * Header:  X-SelfUPI-Signature: t=<unix seconds>,v1=<hex hmac>
 * Signed:  "<t>." + raw request body, HMAC-SHA256 with the webhook secret.
 *
 * The timestamp is inside the signed payload, so an attacker cannot replay an
 * old body with a fresh timestamp.
 */
final class Signature
{
    public const HEADER = 'X-SelfUPI-Signature';

    public static function sign(string $body, string $secret, ?int $timestamp = null): string
    {
        $timestamp ??= time();
        $hash = hash_hmac('sha256', $timestamp . '.' . $body, $secret);

        return 't=' . $timestamp . ',v1=' . $hash;
    }

    public static function verify(string $body, string $header, string $secret, int $toleranceSeconds = 300): bool
    {
        $parts = self::parse($header);

        if ($parts === null) {
            return false;
        }

        [$timestamp, $given] = $parts;

        if ($toleranceSeconds > 0 && abs(time() - $timestamp) > $toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $body, $secret);

        return hash_equals($expected, $given);
    }

    /** @return array{0:int, 1:string}|null */
    public static function parse(string $header): ?array
    {
        $timestamp = null;
        $signature = null;

        foreach (explode(',', $header) as $segment) {
            $segment = trim($segment);
            $position = strpos($segment, '=');

            if ($position === false) {
                continue;
            }

            $key = substr($segment, 0, $position);
            $value = substr($segment, $position + 1);

            if ($key === 't' && preg_match('/^\d{1,12}$/', $value) === 1) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && preg_match('/^[0-9a-f]{64}$/i', $value) === 1) {
                $signature = strtolower($value);
            }
        }

        return $timestamp === null || $signature === null ? null : [$timestamp, $signature];
    }
}
