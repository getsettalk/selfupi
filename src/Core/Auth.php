<?php

declare(strict_types=1);

namespace SelfUpi\Core;

use SelfUpi\Models\Merchant;
use SelfUpi\Models\User;

final class Auth
{
    private const SESSION_KEY = '_user_id';

    /** @var array<string, mixed>|null */
    private static ?array $cachedUser = null;

    public static function hash(string $password): string
    {
        $options = defined('PASSWORD_ARGON2ID')
            ? ['memory_cost' => 65536, 'time_cost' => 4, 'threads' => 2]
            : ['cost' => 12];

        $algorithm = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;

        return (string) password_hash($password, $algorithm, $options);
    }

    public static function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public static function needsRehash(string $hash): bool
    {
        $algorithm = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;

        return password_needs_rehash($hash, $algorithm);
    }

    public static function login(int $userId): void
    {
        Session::regenerate();
        Session::put(self::SESSION_KEY, $userId);
        Csrf::rotate();
        self::flush();
    }

    public static function logout(): void
    {
        Session::destroy();
        self::flush();
    }

    public static function id(): ?int
    {
        $id = Session::get(self::SESSION_KEY);

        return is_int($id) ? $id : (is_numeric($id) ? (int) $id : null);
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    /** @return array<string, mixed>|null */
    public static function user(): ?array
    {
        if (self::$cachedUser !== null) {
            return self::$cachedUser;
        }

        $id = self::id();

        if ($id === null) {
            return null;
        }

        $user = User::find($id);

        if ($user === null || $user['status'] !== 'active') {
            Session::forget(self::SESSION_KEY);

            return null;
        }

        return self::$cachedUser = $user;
    }

    public static function isAdmin(): bool
    {
        $user = self::user();

        return $user !== null && $user['role'] === 'admin';
    }

    /** @return array<string, mixed>|null */
    public static function merchant(): ?array
    {
        $user = self::user();

        return $user === null ? null : Merchant::forUser((int) $user['id']);
    }

    public static function flush(): void
    {
        self::$cachedUser = null;
        \SelfUpi\Support\Fmt::flush();
    }
}
