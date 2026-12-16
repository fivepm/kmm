<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class User
{
    private const SELECT = 'SELECT u.*, d.nama AS desa_nama, k.nama AS kelompok_nama
        FROM users u
        JOIN desa d ON d.id = u.desa_id
        LEFT JOIN kelompok k ON k.id = u.kelompok_id';

    /** @return array<string, mixed>|null */
    public static function findByQrHash(string $hash): ?array
    {
        $stmt = Database::pdo()->prepare(self::SELECT . ' WHERE u.qr_token_hash = ? LIMIT 1');
        $stmt->execute([$hash]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(self::SELECT . ' WHERE u.id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @param array<string, mixed> $user */
    public static function hasValidScope(array $user): bool
    {
        $role = (string) ($user['role'] ?? '');
        $kelompokId = $user['kelompok_id'] ?? null;

        if (in_array($role, ['pembina_kelompok', 'ketua_kelompok'], true)) {
            return $kelompokId !== null;
        }

        return $kelompokId === null;
    }

    public static function updateFailedPin(int $id, int $attempts, ?string $lockedUntil): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE users SET failed_pin_attempts = ?, locked_until = ?, updated_at = ? WHERE id = ?'
        );
        $stmt->execute([$attempts, $lockedUntil, date('Y-m-d H:i:s'), $id]);
    }

    public static function resetLock(int $id): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE users SET failed_pin_attempts = 0, locked_until = NULL, updated_at = ? WHERE id = ?'
        );
        $stmt->execute([date('Y-m-d H:i:s'), $id]);
    }

    public static function markLoginSuccess(int $id, string $at): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE users
             SET failed_pin_attempts = 0, locked_until = NULL, last_login_at = ?, updated_at = ?
             WHERE id = ?'
        );
        $stmt->execute([$at, $at, $id]);
    }
}
