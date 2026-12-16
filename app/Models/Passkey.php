<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Passkey
{
    /** @return array<int, array<string, mixed>> */
    public static function listForOwner(string $ownerType, int $ownerId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id, owner_type, owner_id, sign_count, transports, nama_perangkat, created_at, last_used_at
             FROM passkeys
             WHERE owner_type = ? AND owner_id = ?
             ORDER BY created_at DESC, id DESC'
        );
        $stmt->execute([$ownerType, $ownerId]);

        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function findByIdForOwner(int $id, string $ownerType, int $ownerId): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id, owner_type, owner_id, nama_perangkat, created_at, last_used_at
             FROM passkeys
             WHERE id = ? AND owner_type = ? AND owner_id = ?
             LIMIT 1'
        );
        $stmt->execute([$id, $ownerType, $ownerId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public static function findByCredentialId(string $credentialId): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id, owner_type, owner_id, credential_id, public_key, sign_count, transports, nama_perangkat, created_at, last_used_at
             FROM passkeys
             WHERE credential_id = ?
             LIMIT 1'
        );
        $stmt->execute([$credentialId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @param array<string, mixed> $data */
    public static function create(array $data): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO passkeys (owner_type, owner_id, credential_id, public_key, sign_count, transports, nama_perangkat, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['owner_type'],
            $data['owner_id'],
            $data['credential_id'],
            $data['public_key'],
            (int) ($data['sign_count'] ?? 0),
            $data['transports'] ?? null,
            $data['nama_perangkat'] ?? null,
            date('Y-m-d H:i:s'),
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    public static function updateSignCount(int $id, int $signCount): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE passkeys SET sign_count = ?, last_used_at = ? WHERE id = ?'
        );
        $stmt->execute([$signCount, date('Y-m-d H:i:s'), $id]);
    }

    public static function deleteOwned(int $id, string $ownerType, int $ownerId): bool
    {
        $stmt = Database::pdo()->prepare(
            'DELETE FROM passkeys WHERE id = ? AND owner_type = ? AND owner_id = ?'
        );
        $stmt->execute([$id, $ownerType, $ownerId]);

        return $stmt->rowCount() > 0;
    }

    public static function deleteAllForOwner(string $ownerType, int $ownerId): int
    {
        $stmt = Database::pdo()->prepare(
            'DELETE FROM passkeys WHERE owner_type = ? AND owner_id = ?'
        );
        $stmt->execute([$ownerType, $ownerId]);

        return $stmt->rowCount();
    }
}
