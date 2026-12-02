<?php

declare(strict_types=1);

namespace SelfUpi\Models;

use SelfUpi\Core\Crypto;
use SelfUpi\Core\Db;
use SelfUpi\Core\Str;

/**
 * API keys look like `supi_live_<32 chars>`.
 *
 * Storage model:
 *  - key_lookup : sha256 of the whole key, used for an indexed O(1) lookup
 *  - key_hash   : password_hash of the key, verified in constant time
 *  - prefix     : first 16 characters, shown in the dashboard
 *
 * The plaintext key is returned exactly once, at creation.
 */
final class ApiKey
{
    public const LIVE_PREFIX = 'supi_live_';
    public const TEST_PREFIX = 'supi_test_';

    /** @return array{id:int, key:string, webhook_secret:string} */
    public static function issue(int $merchantId, string $label = 'Default key', bool $test = false): array
    {
        $plain = ($test ? self::TEST_PREFIX : self::LIVE_PREFIX) . Str::random(32, Str::ORDER_ALPHABET . 'abcdefghijklmnopqrstuvwxyz');
        $secret = 'whsec_' . Str::token(24);
        $now = Db::now();

        $id = Db::insert('api_keys', [
            'merchant_id' => $merchantId,
            'label' => $label,
            'prefix' => substr($plain, 0, 16),
            'key_hash' => password_hash($plain, PASSWORD_DEFAULT),
            'key_lookup' => self::lookup($plain),
            'webhook_secret_encrypted' => Crypto::encrypt($secret),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return ['id' => $id, 'key' => $plain, 'webhook_secret' => $secret];
    }

    public static function lookup(string $plain): string
    {
        return hash('sha256', 'selfupi-key|' . $plain);
    }

    /** @return array<string, mixed>|null */
    public static function resolve(string $plain): ?array
    {
        $plain = trim($plain);

        if ($plain === '' || strlen($plain) > 128) {
            return null;
        }

        $row = Db::selectOne(
            'SELECT * FROM api_keys WHERE key_lookup = ? AND revoked_at IS NULL',
            [self::lookup($plain)]
        );

        if ($row === null) {
            return null;
        }

        if (!password_verify($plain, (string) $row['key_hash'])) {
            return null;
        }

        return $row;
    }

    /** @return array<string, mixed>|null */
    public static function activeForMerchant(int $merchantId): ?array
    {
        return Db::selectOne(
            'SELECT * FROM api_keys WHERE merchant_id = ? AND revoked_at IS NULL ORDER BY id DESC LIMIT 1',
            [$merchantId]
        );
    }

    /** @param array<string, mixed> $key */
    public static function webhookSecret(array $key): ?string
    {
        $encrypted = $key['webhook_secret_encrypted'] ?? null;

        return is_string($encrypted) ? Crypto::decrypt($encrypted) : null;
    }

    public static function rotateSecret(int $id): string
    {
        $secret = 'whsec_' . Str::token(24);

        Db::update('api_keys', [
            'webhook_secret_encrypted' => Crypto::encrypt($secret),
            'updated_at' => Db::now(),
        ], ['id' => $id]);

        return $secret;
    }

    public static function revokeAllForMerchant(int $merchantId): void
    {
        Db::run(
            'UPDATE api_keys SET revoked_at = ?, updated_at = ? WHERE merchant_id = ? AND revoked_at IS NULL',
            [Db::now(), Db::now(), $merchantId]
        );
    }

    public static function touchUsed(int $id): void
    {
        Db::update('api_keys', ['last_used_at' => Db::now()], ['id' => $id]);
    }
}
