<?php

declare(strict_types=1);

namespace SelfUpi\Models;

use SelfUpi\Core\Db;
use SelfUpi\Core\Str;
use SelfUpi\Support\Money;

final class Order
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PAID = 'paid';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_FAILED = 'failed';

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        return Db::selectOne('SELECT * FROM orders WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public static function findByOrderId(string $orderId): ?array
    {
        if (preg_match('/^ORD[A-Z0-9]{12}$/', $orderId) !== 1) {
            return null;
        }

        return Db::selectOne('SELECT * FROM orders WHERE order_id = ?', [$orderId]);
    }

    /** @return array<string, mixed>|null */
    public static function findForMerchant(string $orderId, int $merchantId): ?array
    {
        $order = self::findByOrderId($orderId);

        return $order !== null && (int) $order['merchant_id'] === $merchantId ? $order : null;
    }

    /** @return array<string, mixed>|null */
    public static function findByIdempotencyKey(int $merchantId, string $key): ?array
    {
        return Db::selectOne(
            'SELECT * FROM orders WHERE merchant_id = ? AND idempotency_key = ?',
            [$merchantId, $key]
        );
    }

    public static function generateOrderId(): string
    {
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $candidate = Str::orderId();

            if (Db::scalar('SELECT 1 FROM orders WHERE order_id = ?', [$candidate]) === null) {
                return $candidate;
            }
        }

        throw new \RuntimeException('Could not generate a unique order id.');
    }

    /** @param array<string, mixed> $data */
    public static function create(array $data): array
    {
        $now = Db::now();
        $data['created_at'] = $now;
        $data['updated_at'] = $now;

        $id = Db::insert('orders', $data);
        $order = self::find($id);

        if ($order === null) {
            throw new \RuntimeException('Order could not be read back after insert.');
        }

        return $order;
    }

    /** @param array<string, mixed> $data */
    public static function update(int $id, array $data): void
    {
        $data['updated_at'] = Db::now();
        Db::update('orders', $data, ['id' => $id]);
    }

    /**
     * Marks an order paid exactly once. Returns true only for the transition
     * that actually changed the row, so callers can fire a webhook safely even
     * if two checks race.
     */
    public static function markPaid(int $id, ?string $utr = null, ?string $providerTxnId = null, ?string $providerResponse = null): bool
    {
        $now = Db::now();

        $changed = Db::run(
            'UPDATE orders SET status = ?, paid_at = ?, utr = COALESCE(?, utr), provider_txn_id = COALESCE(?, provider_txn_id),
                    provider_response = COALESCE(?, provider_response), updated_at = ?
             WHERE id = ? AND status = ?',
            [self::STATUS_PAID, $now, $utr, $providerTxnId, $providerResponse, $now, $id, self::STATUS_PENDING]
        )->rowCount();

        return $changed === 1;
    }

    public static function markExpired(int $id): bool
    {
        $now = Db::now();

        return Db::run(
            'UPDATE orders SET status = ?, updated_at = ? WHERE id = ? AND status = ?',
            [self::STATUS_EXPIRED, $now, $id, self::STATUS_PENDING]
        )->rowCount() === 1;
    }

    public static function touchChecked(int $id): void
    {
        Db::update('orders', ['last_checked_at' => Db::now()], ['id' => $id]);
    }

    /** @param array<string, mixed> $order */
    public static function isExpired(array $order): bool
    {
        if ($order['status'] !== self::STATUS_PENDING) {
            return $order['status'] === self::STATUS_EXPIRED;
        }

        $expiresAt = strtotime((string) $order['expires_at'] . ' UTC');

        return $expiresAt !== false && $expiresAt <= time();
    }

    /** @param array<string, mixed> $order */
    public static function secondsLeft(array $order): int
    {
        $expiresAt = strtotime((string) $order['expires_at'] . ' UTC');

        return $expiresAt === false ? 0 : max(0, $expiresAt - time());
    }

    /**
     * Public API shape. Internal columns (ids, provider payloads) never leak.
     *
     * @param array<string, mixed> $order
     * @return array<string, mixed>
     */
    public static function toPublicArray(array $order): array
    {
        return [
            'order_id' => (string) $order['order_id'],
            'amount' => Money::toFloat((int) $order['amount_paise']),
            'amount_paise' => (int) $order['amount_paise'],
            'currency' => (string) $order['currency'],
            'customer_name' => $order['customer_name'] ?? null,
            'note' => $order['note'] ?? null,
            'status' => (string) $order['status'],
            'utr' => $order['utr'] ?? null,
            'paid_at' => self::iso($order['paid_at'] ?? null),
            'created_at' => self::iso($order['created_at'] ?? null),
            'expires_at' => self::iso($order['expires_at'] ?? null),
        ];
    }

    public static function iso(mixed $value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        $timestamp = strtotime($value . ' UTC');

        return $timestamp === false ? null : gmdate('Y-m-d\TH:i:s.000\Z', $timestamp);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public static function paginateForMerchant(int $merchantId, int $page, int $perPage, array $filters = []): array
    {
        [$where, $bindings] = self::buildFilters($merchantId, $filters);
        $bindings[] = $perPage;
        $bindings[] = max(0, ($page - 1) * $perPage);

        return Db::select(
            'SELECT * FROM orders WHERE ' . $where . ' ORDER BY id DESC LIMIT ? OFFSET ?',
            $bindings
        );
    }

    /** @param array<string, mixed> $filters */
    public static function countForMerchant(int $merchantId, array $filters = []): int
    {
        [$where, $bindings] = self::buildFilters($merchantId, $filters);

        return (int) Db::scalar('SELECT COUNT(*) FROM orders WHERE ' . $where, $bindings);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0:string, 1:array<int, mixed>}
     */
    private static function buildFilters(int $merchantId, array $filters): array
    {
        $where = ['merchant_id = ?'];
        $bindings = [$merchantId];

        if (!empty($filters['status']) && in_array($filters['status'], [self::STATUS_PENDING, self::STATUS_PAID, self::STATUS_EXPIRED, self::STATUS_FAILED], true)) {
            $where[] = 'status = ?';
            $bindings[] = $filters['status'];
        }

        if (!empty($filters['search'])) {
            $where[] = '(order_id LIKE ? OR customer_name LIKE ? OR utr LIKE ?)';
            $like = '%' . $filters['search'] . '%';
            $bindings[] = $like;
            $bindings[] = $like;
            $bindings[] = $like;
        }

        if (!empty($filters['from'])) {
            $where[] = 'created_at >= ?';
            $bindings[] = $filters['from'] . ' 00:00:00';
        }

        if (!empty($filters['to'])) {
            $where[] = 'created_at <= ?';
            $bindings[] = $filters['to'] . ' 23:59:59';
        }

        return [implode(' AND ', $where), $bindings];
    }

    /** @return array<string, mixed> */
    public static function statsForMerchant(int $merchantId): array
    {
        $row = Db::selectOne(
            'SELECT
                COUNT(*) AS total_orders,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS paid_orders,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS pending_orders,
                SUM(CASE WHEN status = ? THEN amount_paise ELSE 0 END) AS paid_amount
             FROM orders WHERE merchant_id = ?',
            [self::STATUS_PAID, self::STATUS_PENDING, self::STATUS_PAID, $merchantId]
        ) ?? [];

        $today = Db::selectOne(
            'SELECT COUNT(*) AS c, SUM(amount_paise) AS a FROM orders
             WHERE merchant_id = ? AND status = ? AND paid_at >= ?',
            [$merchantId, self::STATUS_PAID, gmdate('Y-m-d 00:00:00')]
        ) ?? [];

        return [
            'total_orders' => (int) ($row['total_orders'] ?? 0),
            'paid_orders' => (int) ($row['paid_orders'] ?? 0),
            'pending_orders' => (int) ($row['pending_orders'] ?? 0),
            'paid_amount_paise' => (int) ($row['paid_amount'] ?? 0),
            'today_count' => (int) ($today['c'] ?? 0),
            'today_amount_paise' => (int) ($today['a'] ?? 0),
        ];
    }

    /** @return array<int, array<string, mixed>> Daily totals for the last N days. */
    public static function dailySeries(int $merchantId, int $days = 14): array
    {
        $rows = Db::select(
            'SELECT substr(paid_at, 1, 10) AS day, COUNT(*) AS c, SUM(amount_paise) AS a
             FROM orders WHERE merchant_id = ? AND status = ? AND paid_at >= ?
             GROUP BY substr(paid_at, 1, 10)',
            [$merchantId, self::STATUS_PAID, gmdate('Y-m-d 00:00:00', time() - ($days - 1) * 86400)]
        );

        $byDay = [];
        foreach ($rows as $row) {
            $byDay[(string) $row['day']] = ['count' => (int) $row['c'], 'amount_paise' => (int) $row['a']];
        }

        $series = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = gmdate('Y-m-d', time() - $i * 86400);
            $series[] = [
                'day' => $day,
                'count' => $byDay[$day]['count'] ?? 0,
                'amount_paise' => $byDay[$day]['amount_paise'] ?? 0,
            ];
        }

        return $series;
    }

    /** @return array<int, array<string, mixed>> */
    public static function pendingNeedingCheck(int $limit = 50): array
    {
        return Db::select(
            'SELECT * FROM orders WHERE status = ? AND expires_at > ? ORDER BY last_checked_at IS NULL DESC, last_checked_at ASC LIMIT ?',
            [self::STATUS_PENDING, Db::now(), $limit]
        );
    }

    public static function expireOverdue(): int
    {
        return Db::run(
            'UPDATE orders SET status = ?, updated_at = ? WHERE status = ? AND expires_at <= ?',
            [self::STATUS_EXPIRED, Db::now(), self::STATUS_PENDING, Db::now()]
        )->rowCount();
    }
}
