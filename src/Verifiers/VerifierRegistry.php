<?php

declare(strict_types=1);

namespace SelfUpi\Verifiers;

final class VerifierRegistry
{
    /** @var array<string, VerifierInterface> */
    private static array $verifiers = [];

    public static function register(VerifierInterface $verifier): void
    {
        self::$verifiers[$verifier->key()] = $verifier;
    }

    public static function bootDefaults(): void
    {
        if (self::$verifiers !== []) {
            return;
        }

        self::register(new ManualVerifier());
        self::register(new PaytmVerifier());
    }

    public static function get(string $key): VerifierInterface
    {
        self::bootDefaults();

        return self::$verifiers[$key] ?? self::$verifiers['manual'];
    }

    public static function has(string $key): bool
    {
        self::bootDefaults();

        return isset(self::$verifiers[$key]);
    }

    /** @return array<string, VerifierInterface> */
    public static function all(): array
    {
        self::bootDefaults();

        return self::$verifiers;
    }

    /** @return array<int, string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /** Test helper. */
    public static function reset(): void
    {
        self::$verifiers = [];
    }
}
