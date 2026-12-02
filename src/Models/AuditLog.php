<?php

declare(strict_types=1);

namespace SelfUpi\Models;

use SelfUpi\Core\Db;

final class AuditLog
{
    /** @param array<string, mixed> $metadata */
    public static function record(
        string $action,
        ?int $userId = null,
        ?int $merchantId = null,
        ?string $targetType = null,
        ?string $targetId = null,
        array $metadata = [],
        ?string $ip = null,
        ?string $userAgent = null
    ): void {
        Db::insert('audit_logs', [
            'user_id' => $userId,
            'merchant_id' => $merchantId,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'metadata' => $metadata === [] ? null : json_encode($metadata, JSON_UNESCAPED_SLASHES),
            'ip' => $ip,
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 400),
            'created_at' => Db::now(),
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    public static function recent(int $limit = 100, int $offset = 0): array
    {
        return Db::select(
            'SELECT a.*, u.email AS user_email FROM audit_logs a
             LEFT JOIN users u ON u.id = a.user_id
             ORDER BY a.id DESC LIMIT ? OFFSET ?',
            [$limit, $offset]
        );
    }

    public static function count(): int
    {
        return (int) Db::scalar('SELECT COUNT(*) FROM audit_logs');
    }
}
