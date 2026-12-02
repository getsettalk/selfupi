<?php

declare(strict_types=1);

namespace SelfUpi\Models;

use SelfUpi\Core\Crypto;
use SelfUpi\Core\Db;

final class Merchant
{
    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        return Db::selectOne('SELECT * FROM merchants WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public static function forUser(int $userId): ?array
    {
        return Db::selectOne('SELECT * FROM merchants WHERE user_id = ?', [$userId]);
    }

    public static function create(int $userId, string $businessName): int
    {
        $now = Db::now();

        return Db::insert('merchants', [
            'user_id' => $userId,
            'business_name' => $businessName,
            'payee_name' => $businessName,
            'verifier' => 'manual',
            'paytm_website' => 'DEFAULT',
            'manual_auto_approve' => 0,
            'order_ttl_seconds' => 300,
            'min_amount_paise' => 100,
            'max_amount_paise' => 10000000,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /** @param array<string, mixed> $data */
    public static function update(int $id, array $data): void
    {
        $data['updated_at'] = Db::now();
        Db::update('merchants', $data, ['id' => $id]);
    }

    public static function setPaytmKey(int $id, ?string $plainKey): void
    {
        self::update($id, [
            'paytm_key_encrypted' => $plainKey === null || $plainKey === '' ? null : Crypto::encrypt($plainKey),
        ]);
    }

    /** @param array<string, mixed> $merchant */
    public static function paytmKey(array $merchant): ?string
    {
        $encrypted = $merchant['paytm_key_encrypted'] ?? null;

        return is_string($encrypted) && $encrypted !== '' ? Crypto::decrypt($encrypted) : null;
    }

    /** @param array<string, mixed> $merchant */
    public static function isReadyToAcceptPayments(array $merchant): bool
    {
        if (($merchant['status'] ?? '') !== 'active') {
            return false;
        }

        if (!is_string($merchant['upi_id'] ?? null) || $merchant['upi_id'] === '') {
            return false;
        }

        if (($merchant['verifier'] ?? 'manual') === 'paytm') {
            return is_string($merchant['paytm_mid'] ?? null)
                && $merchant['paytm_mid'] !== ''
                && self::paytmKey($merchant) !== null;
        }

        return true;
    }

    public static function count(): int
    {
        return (int) Db::scalar('SELECT COUNT(*) FROM merchants');
    }
}
