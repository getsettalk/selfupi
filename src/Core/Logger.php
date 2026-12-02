<?php

declare(strict_types=1);

namespace SelfUpi\Core;

final class Logger
{
    /** @param array<string, mixed> $context */
    public static function write(string $level, string $message, array $context = []): void
    {
        $directory = Config::string('app.log_path');

        if ($directory === '') {
            return;
        }

        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        $line = sprintf(
            "[%s] %s: %s%s\n",
            gmdate('Y-m-d H:i:s'),
            strtoupper($level),
            $message,
            $context === [] ? '' : ' ' . json_encode(self::redact($context), JSON_UNESCAPED_SLASHES)
        );

        @file_put_contents(
            rtrim($directory, '/') . '/selfupi-' . gmdate('Y-m-d') . '.log',
            $line,
            FILE_APPEND | LOCK_EX
        );
    }

    /** @param array<string, mixed> $context */
    public static function info(string $message, array $context = []): void
    {
        self::write('info', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function warning(string $message, array $context = []): void
    {
        self::write('warning', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function error(string $message, array $context = []): void
    {
        self::write('error', $message, $context);
    }

    /**
     * Secrets must never reach a log file.
     *
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private static function redact(array $context): array
    {
        $sensitive = ['password', 'password_hash', 'api_key', 'key', 'secret', 'webhook_secret', 'token', 'authorization', 'x-api-key', 'paytm_key'];

        foreach ($context as $key => $value) {
            if (in_array(strtolower((string) $key), $sensitive, true)) {
                $context[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $context[$key] = self::redact($value);
            }
        }

        return $context;
    }
}
