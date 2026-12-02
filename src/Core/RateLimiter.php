<?php

declare(strict_types=1);

namespace SelfUpi\Core;

/**
 * Database-backed fixed-window limiter. Works on shared hosting with no Redis,
 * no APCu and no cron.
 */
final class RateLimiter
{
    public static function hit(string $bucket, int $limit, int $windowSeconds): bool
    {
        $bucket = substr(hash('sha256', $bucket), 0, 64);
        $now = time();

        return Db::transaction(static function () use ($bucket, $limit, $windowSeconds, $now): bool {
            $row = Db::selectOne('SELECT id, hits, reset_at FROM rate_limits WHERE bucket = ?', [$bucket]);

            if ($row === null) {
                Db::insert('rate_limits', [
                    'bucket' => $bucket,
                    'hits' => 1,
                    'reset_at' => gmdate('Y-m-d H:i:s', $now + $windowSeconds),
                ]);

                return true;
            }

            $resetAt = strtotime((string) $row['reset_at'] . ' UTC');

            if ($resetAt === false || $resetAt <= $now) {
                Db::update('rate_limits', [
                    'hits' => 1,
                    'reset_at' => gmdate('Y-m-d H:i:s', $now + $windowSeconds),
                ], ['id' => (int) $row['id']]);

                return true;
            }

            if ((int) $row['hits'] >= $limit) {
                return false;
            }

            Db::update('rate_limits', ['hits' => (int) $row['hits'] + 1], ['id' => (int) $row['id']]);

            return true;
        });
    }

    public static function retryAfter(string $bucket): int
    {
        $bucket = substr(hash('sha256', $bucket), 0, 64);
        $row = Db::selectOne('SELECT reset_at FROM rate_limits WHERE bucket = ?', [$bucket]);

        if ($row === null) {
            return 0;
        }

        $resetAt = strtotime((string) $row['reset_at'] . ' UTC');

        return $resetAt === false ? 0 : max(0, $resetAt - time());
    }

    public static function clear(string $bucket): void
    {
        Db::delete('rate_limits', ['bucket' => substr(hash('sha256', $bucket), 0, 64)]);
    }

    /** Housekeeping, called from the worker. */
    public static function prune(): int
    {
        return Db::run('DELETE FROM rate_limits WHERE reset_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400)])->rowCount();
    }
}
