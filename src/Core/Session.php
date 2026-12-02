<?php

declare(strict_types=1);

namespace SelfUpi\Core;

final class Session
{
    private static bool $started = false;

    public static function start(bool $secure = false): void
    {
        if (PHP_SAPI === 'cli') {
            // In CLI (tests, worker) there is no cookie session; a plain array
            // gives the same API without touching the session extension.
            if (!isset($_SESSION) || !is_array($_SESSION)) {
                $_SESSION = [];
            }

            self::$started = true;

            return;
        }

        if (self::$started) {
            return;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            self::$started = true;

            return;
        }

        $path = Config::string('session.path');

        if ($path !== '' && is_dir($path)) {
            session_save_path($path);
        }

        session_name(Config::string('session.name', 'selfupi_session'));

        session_set_cookie_params([
            'lifetime' => Config::int('session.lifetime', 0),
            'path' => '/',
            'domain' => '',
            'secure' => $secure || Config::bool('app.force_https'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');

        session_start();
        self::$started = true;

        // Rotate periodically to limit the value of a stolen session id.
        $now = time();
        $lastRotation = (int) (self::get('_rotated_at') ?? 0);

        if ($lastRotation === 0) {
            self::put('_rotated_at', $now);
        } elseif ($now - $lastRotation > 1800) {
            session_regenerate_id(true);
            self::put('_rotated_at', $now);
        }
    }

    public static function regenerate(): void
    {
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        self::put('_rotated_at', time());
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    public static function destroy(): void
    {
        $_SESSION = [];

        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public static function flash(string $type, string $message): void
    {
        $messages = $_SESSION['_flash'] ?? [];
        $messages[] = ['type' => $type, 'message' => $message];
        $_SESSION['_flash'] = $messages;
    }

    /** @return array<int, array{type:string, message:string}> */
    public static function takeFlash(): array
    {
        $messages = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);

        return is_array($messages) ? $messages : [];
    }

    /** @param array<string, string> $errors */
    public static function flashErrors(array $errors, array $old = []): void
    {
        $_SESSION['_errors'] = $errors;
        $_SESSION['_old'] = $old;
    }

    /** @return array<string, string> */
    public static function takeErrors(): array
    {
        $errors = $_SESSION['_errors'] ?? [];
        unset($_SESSION['_errors']);

        return is_array($errors) ? $errors : [];
    }

    /** @return array<string, mixed> */
    public static function takeOld(): array
    {
        $old = $_SESSION['_old'] ?? [];
        unset($_SESSION['_old']);

        return is_array($old) ? $old : [];
    }
}
