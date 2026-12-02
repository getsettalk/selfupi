<?php

declare(strict_types=1);

namespace SelfUpi\Core;

/**
 * Authenticated symmetric encryption for secrets that must be readable again
 * (webhook signing secrets, Paytm merchant keys).
 *
 * Format: base64( iv(16) || hmac-sha256(32) || ciphertext )  with AES-256-CBC.
 */
final class Crypto
{
    private const CIPHER = 'aes-256-cbc';
    private const IV_LENGTH = 16;
    private const MAC_LENGTH = 32;

    public static function encrypt(string $plaintext, ?string $key = null): string
    {
        $key = self::key($key);
        $iv = random_bytes(self::IV_LENGTH);

        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv);

        if ($ciphertext === false) {
            throw new \RuntimeException('Encryption failed.');
        }

        $mac = hash_hmac('sha256', $iv . $ciphertext, self::macKey($key), true);

        return base64_encode($iv . $mac . $ciphertext);
    }

    public static function decrypt(string $payload, ?string $key = null): ?string
    {
        $key = self::key($key);
        $raw = base64_decode($payload, true);

        if ($raw === false || strlen($raw) <= self::IV_LENGTH + self::MAC_LENGTH) {
            return null;
        }

        $iv = substr($raw, 0, self::IV_LENGTH);
        $mac = substr($raw, self::IV_LENGTH, self::MAC_LENGTH);
        $ciphertext = substr($raw, self::IV_LENGTH + self::MAC_LENGTH);

        $expected = hash_hmac('sha256', $iv . $ciphertext, self::macKey($key), true);

        if (!hash_equals($expected, $mac)) {
            return null;
        }

        $plaintext = openssl_decrypt($ciphertext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv);

        return $plaintext === false ? null : $plaintext;
    }

    public static function generateKey(): string
    {
        return 'base64:' . base64_encode(random_bytes(32));
    }

    private static function key(?string $key): string
    {
        $key ??= Config::string('app.key');

        if ($key === '') {
            throw new \RuntimeException('APP_KEY is not set. Run: php bin/selfupi key:generate');
        }

        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);

            if ($decoded === false) {
                throw new \RuntimeException('APP_KEY is not valid base64.');
            }

            $key = $decoded;
        }

        if (strlen($key) !== 32) {
            // Normalise any other length to 32 bytes deterministically.
            $key = hash('sha256', $key, true);
        }

        return $key;
    }

    private static function macKey(string $key): string
    {
        return hash('sha256', 'selfupi-mac|' . $key, true);
    }
}
