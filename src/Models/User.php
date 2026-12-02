<?php

declare(strict_types=1);

namespace SelfUpi\Models;

use SelfUpi\Core\Db;

final class User
{
    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        return Db::selectOne('SELECT * FROM users WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public static function findByEmail(string $email): ?array
    {
        return Db::selectOne('SELECT * FROM users WHERE email = ?', [mb_strtolower(trim($email))]);
    }

    public static function emailExists(string $email): bool
    {
        return self::findByEmail($email) !== null;
    }

    public static function create(string $email, string $passwordHash, string $name, string $role = 'merchant'): int
    {
        $now = Db::now();

        return Db::insert('users', [
            'email' => mb_strtolower(trim($email)),
            'password_hash' => $passwordHash,
            'name' => $name,
            'role' => $role,
            'status' => 'active',
            'timezone' => 'Asia/Kolkata',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /** @param array<string, mixed> $data */
    public static function update(int $id, array $data): void
    {
        $data['updated_at'] = Db::now();
        Db::update('users', $data, ['id' => $id]);
    }

    public static function touchLogin(int $id): void
    {
        Db::update('users', ['last_login_at' => Db::now(), 'updated_at' => Db::now()], ['id' => $id]);
    }

    public static function count(): int
    {
        return (int) Db::scalar('SELECT COUNT(*) FROM users');
    }

    /** @return array<int, array<string, mixed>> */
    public static function paginate(int $page, int $perPage, string $search = ''): array
    {
        $offset = max(0, ($page - 1) * $perPage);

        if ($search !== '') {
            $like = '%' . $search . '%';

            return Db::select(
                'SELECT u.*, m.id AS merchant_id, m.business_name, m.upi_id, m.status AS merchant_status
                 FROM users u LEFT JOIN merchants m ON m.user_id = u.id
                 WHERE u.email LIKE ? OR u.name LIKE ? OR m.business_name LIKE ?
                 ORDER BY u.id DESC LIMIT ? OFFSET ?',
                [$like, $like, $like, $perPage, $offset]
            );
        }

        return Db::select(
            'SELECT u.*, m.id AS merchant_id, m.business_name, m.upi_id, m.status AS merchant_status
             FROM users u LEFT JOIN merchants m ON m.user_id = u.id
             ORDER BY u.id DESC LIMIT ? OFFSET ?',
            [$perPage, $offset]
        );
    }

    public static function countFiltered(string $search = ''): int
    {
        if ($search === '') {
            return self::count();
        }

        $like = '%' . $search . '%';

        return (int) Db::scalar(
            'SELECT COUNT(*) FROM users u LEFT JOIN merchants m ON m.user_id = u.id
             WHERE u.email LIKE ? OR u.name LIKE ? OR m.business_name LIKE ?',
            [$like, $like, $like]
        );
    }
}
