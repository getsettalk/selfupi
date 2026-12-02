<?php

declare(strict_types=1);

namespace SelfUpi\Models;

use SelfUpi\Core\Db;

final class WebhookDelivery
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';

    /** Exponential backoff between attempts, in seconds. */
    public const BACKOFF = [0, 30, 120, 600, 1800, 7200];

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        return Db::selectOne('SELECT * FROM webhook_deliveries WHERE id = ?', [$id]);
    }

    /** @param array<string, mixed> $payload */
    public static function queue(int $merchantId, int $orderId, string $event, string $url, array $payload): int
    {
        $now = Db::now();

        return Db::insert('webhook_deliveries', [
            'merchant_id' => $merchantId,
            'order_id' => $orderId,
            'event' => $event,
            'url' => $url,
            'payload' => (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'status' => self::STATUS_PENDING,
            'attempts' => 0,
            'max_attempts' => count(self::BACKOFF),
            'next_attempt_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    public static function due(int $limit = 25): array
    {
        return Db::select(
            'SELECT * FROM webhook_deliveries
             WHERE status = ? AND (next_attempt_at IS NULL OR next_attempt_at <= ?)
             ORDER BY id ASC LIMIT ?',
            [self::STATUS_PENDING, Db::now(), $limit]
        );
    }

    public static function markSuccess(int $id, int $responseCode, string $responseBody, int $attempts): void
    {
        Db::update('webhook_deliveries', [
            'status' => self::STATUS_SUCCESS,
            'attempts' => $attempts,
            'response_code' => $responseCode,
            'response_body' => mb_substr($responseBody, 0, 2000),
            'error' => null,
            'delivered_at' => Db::now(),
            'next_attempt_at' => null,
            'updated_at' => Db::now(),
        ], ['id' => $id]);
    }

    public static function markAttemptFailed(int $id, int $attempts, int $maxAttempts, ?int $responseCode, string $error, string $responseBody = ''): void
    {
        $exhausted = $attempts >= $maxAttempts;
        $delay = self::BACKOFF[min($attempts, count(self::BACKOFF) - 1)];

        Db::update('webhook_deliveries', [
            'status' => $exhausted ? self::STATUS_FAILED : self::STATUS_PENDING,
            'attempts' => $attempts,
            'response_code' => $responseCode,
            'response_body' => mb_substr($responseBody, 0, 2000),
            'error' => mb_substr($error, 0, 500),
            'next_attempt_at' => $exhausted ? null : gmdate('Y-m-d H:i:s', time() + $delay),
            'updated_at' => Db::now(),
        ], ['id' => $id]);
    }

    public static function retryNow(int $id): void
    {
        Db::update('webhook_deliveries', [
            'status' => self::STATUS_PENDING,
            'next_attempt_at' => Db::now(),
            'updated_at' => Db::now(),
        ], ['id' => $id]);
    }

    /** @return array<int, array<string, mixed>> */
    public static function forOrder(int $orderId): array
    {
        return Db::select('SELECT * FROM webhook_deliveries WHERE order_id = ? ORDER BY id DESC', [$orderId]);
    }

    /** @return array<int, array<string, mixed>> */
    public static function recentForMerchant(int $merchantId, int $limit = 50): array
    {
        return Db::select(
            'SELECT wd.*, o.order_id AS public_order_id FROM webhook_deliveries wd
             JOIN orders o ON o.id = wd.order_id
             WHERE wd.merchant_id = ? ORDER BY wd.id DESC LIMIT ?',
            [$merchantId, $limit]
        );
    }

    public static function countFailed(): int
    {
        return (int) Db::scalar('SELECT COUNT(*) FROM webhook_deliveries WHERE status = ?', [self::STATUS_FAILED]);
    }
}
