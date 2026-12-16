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

    /**
     * Menyimpan PIN baru. NULL berarti PIN dikosongkan (dibuat ulang saat login).
     */
    public static function setPinHash(int $id, ?string $hash): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE users
             SET pin_hash = ?, failed_pin_attempts = 0, locked_until = NULL, updated_at = ?
             WHERE id = ?'
        );
        $stmt->execute([$hash, date('Y-m-d H:i:s'), $id]);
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

    /** @return array<int, array<string, mixed>> */
    public static function daftar(string $cari = '', ?string $role = null): array
    {
        $sql = self::SELECT . " WHERE u.role <> 'peserta'";
        $params = [];

        if ($cari !== '') {
            $sql .= ' AND u.nama LIKE ?';
            $params[] = '%' . str_replace(['%', '_'], ['\%', '\_'], $cari) . '%';
        }

        if ($role !== null && $role !== '') {
            $sql .= ' AND u.role = ?';
            $params[] = $role;
        }

        $stmt = Database::pdo()->prepare($sql . ' ORDER BY u.nama ASC');
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /** @param array<string, mixed> $data */
    public static function buat(array $data): int
    {
        $now = date('Y-m-d H:i:s');
        $stmt = Database::pdo()->prepare(
            'INSERT INTO users
                (nama, role, desa_id, kelompok_id, pin_hash, qr_token_hash, qr_version, aktif,
                 failed_pin_attempts, locked_until, last_login_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, NULL, ?, 1, ?, 0, NULL, NULL, ?, ?)'
        );
        $stmt->execute([
            (string) $data['nama'],
            (string) $data['role'],
            (int) $data['desa_id'],
            $data['kelompok_id'],
            (string) $data['qr_token_hash'],
            (int) ($data['aktif'] ?? 1),
            $now,
            $now,
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public static function ubah(int $id, array $data): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE users SET nama = ?, role = ?, kelompok_id = ?, aktif = ?, updated_at = ? WHERE id = ?'
        );
        $stmt->execute([
            (string) $data['nama'],
            (string) $data['role'],
            $data['kelompok_id'],
            (int) $data['aktif'],
            date('Y-m-d H:i:s'),
            $id,
        ]);
    }

    public static function aturAktif(int $id, int $aktif): void
    {
        $stmt = Database::pdo()->prepare('UPDATE users SET aktif = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$aktif, date('Y-m-d H:i:s'), $id]);
    }

    public static function perbaruiQr(int $id, string $hash): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE users SET qr_token_hash = ?, qr_version = qr_version + 1, updated_at = ? WHERE id = ?'
        );
        $stmt->execute([$hash, date('Y-m-d H:i:s'), $id]);
    }

    public static function jumlahKetuaAktif(): int
    {
        return (int) Database::pdo()
            ->query("SELECT COUNT(*) FROM users WHERE role = 'ketua_desa' AND aktif = 1")
            ->fetchColumn();
    }
}
