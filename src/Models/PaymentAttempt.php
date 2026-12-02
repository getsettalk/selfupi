<?php

declare(strict_types=1);

namespace SelfUpi\Models;

use SelfUpi\Core\Db;

/**
 * A buyer's claim that they have paid, identified by the UPI reference (UTR).
 * The merchant (or auto-approve) turns a pending claim into a paid order.
 */
final class PaymentAttempt
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_REJECTED = 'rejected';

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        return Db::selectOne('SELECT * FROM payment_attempts WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public static function findByUtr(int $merchantId, string $utr): ?array
    {
        return Db::selectOne(
            'SELECT * FROM payment_attempts WHERE merchant_id = ? AND utr = ?',
            [$merchantId, $utr]
        );
    }

    /** @return array<string, mixed>|null */
    public static function latestForOrder(int $orderId): ?array
    {
        return Db::selectOne(
            'SELECT * FROM payment_attempts WHERE order_id = ? ORDER BY id DESC LIMIT 1',
            [$orderId]
        );
    }

    /** @return array<string, mixed>|null */
    public static function acceptedForOrder(int $orderId): ?array
    {
        return Db::selectOne(
            'SELECT * FROM payment_attempts WHERE order_id = ? AND status = ? ORDER BY id DESC LIMIT 1',
            [$orderId, self::STATUS_ACCEPTED]
        );
    }

    public static function create(int $orderId, int $merchantId, string $utr, ?string $payerNote, ?string $ip): int
    {
        $now = Db::now();

        return Db::insert('payment_attempts', [
            'order_id' => $orderId,
            'merchant_id' => $merchantId,
            'utr' => $utr,
            'payer_note' => $payerNote,
            'status' => self::STATUS_PENDING,
            'ip' => $ip,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public static function review(int $id, string $status, int $reviewerId, ?string $note = null): void
    {
        Db::update('payment_attempts', [
            'status' => $status,
            'reviewed_by' => $reviewerId,
            'reviewed_at' => Db::now(),
            'review_note' => $note,
            'updated_at' => Db::now(),
        ], ['id' => $id]);
    }

    /** @return array<int, array<string, mixed>> */
    public static function pendingForMerchant(int $merchantId, int $limit = 50): array
    {
        return Db::select(
            'SELECT pa.*, o.order_id AS public_order_id, o.amount_paise, o.customer_name, o.status AS order_status
             FROM payment_attempts pa
             JOIN orders o ON o.id = pa.order_id
             WHERE pa.merchant_id = ? AND pa.status = ?
             ORDER BY pa.id DESC LIMIT ?',
            [$merchantId, self::STATUS_PENDING, $limit]
        );
    }

    public static function countPendingForMerchant(int $merchantId): int
    {
        return (int) Db::scalar(
            'SELECT COUNT(*) FROM payment_attempts WHERE merchant_id = ? AND status = ?',
            [$merchantId, self::STATUS_PENDING]
        );
    }

    /** @return array<int, array<string, mixed>> */
    public static function forOrder(int $orderId): array
    {
        return Db::select('SELECT * FROM payment_attempts WHERE order_id = ? ORDER BY id DESC', [$orderId]);
    }
}
