<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class PerangkatLogin
{
    /** @param array<string, mixed> $data */
    public static function create(array $data): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO perangkat_login
                (owner_type, owner_id, selector, validator_hash, prev_validator_hash, rotated_at, user_agent, ip_singkat, created_at, last_used_at, expires_at, absolute_expires_at, revoked_at)
             VALUES (?, ?, ?, ?, NULL, NULL, ?, ?, ?, ?, ?, ?, NULL)'
        );
        $stmt->execute([
            $data['owner_type'],
            $data['owner_id'],
            $data['selector'],
            $data['validator_hash'],
            $data['user_agent'] ?? null,
            $data['ip_singkat'] ?? null,
            $data['created_at'],
            $data['last_used_at'] ?? $data['created_at'],
            $data['expires_at'],
            $data['absolute_expires_at'],
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public static function findBySelector(string $selector): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id, owner_type, owner_id, selector, validator_hash, prev_validator_hash, rotated_at,
                    user_agent, ip_singkat, created_at, last_used_at, expires_at, absolute_expires_at, revoked_at
             FROM perangkat_login
             WHERE selector = ?
             LIMIT 1'
        );
        $stmt->execute([$selector]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public static function findByIdForOwner(int $id, string $ownerType, int $ownerId): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id, owner_type, owner_id, selector, user_agent, ip_singkat, created_at, last_used_at, expires_at, absolute_expires_at, revoked_at
             FROM perangkat_login
             WHERE id = ? AND owner_type = ? AND owner_id = ?
             LIMIT 1'
        );
        $stmt->execute([$id, $ownerType, $ownerId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return array<int, array<string, mixed>> */
    public static function listAktifForOwner(string $ownerType, int $ownerId, string $now): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id, owner_type, owner_id, selector, user_agent, ip_singkat, created_at, last_used_at, expires_at, absolute_expires_at
             FROM perangkat_login
             WHERE owner_type = ?
               AND owner_id = ?
               AND revoked_at IS NULL
               AND expires_at > ?
               AND absolute_expires_at > ?
             ORDER BY COALESCE(last_used_at, created_at) DESC, id DESC'
        );
        $stmt->execute([$ownerType, $ownerId, $now, $now]);

        return $stmt->fetchAll();
    }

    public static function rotateValidator(
        int $id,
        string $newValidatorHash,
        string $prevValidatorHash,
        string $now,
        string $newExpiresAt
    ): void {
        $stmt = Database::pdo()->prepare(
            'UPDATE perangkat_login
             SET prev_validator_hash = ?,
                 validator_hash = ?,
                 rotated_at = ?,
                 last_used_at = ?,
                 expires_at = ?
             WHERE id = ?'
        );
        $stmt->execute([
            $prevValidatorHash,
            $newValidatorHash,
            $now,
            $now,
            $newExpiresAt,
            $id,
        ]);
    }

    public static function touchLastUsed(int $id, string $now): void
    {
        $stmt = Database::pdo()->prepare('UPDATE perangkat_login SET last_used_at = ? WHERE id = ?');
        $stmt->execute([$now, $id]);
    }

    public static function revokeById(int $id, string $now): bool
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE perangkat_login SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL'
        );
        $stmt->execute([$now, $id]);

        return $stmt->rowCount() > 0;
    }

    public static function revokeBySelector(string $selector, string $ownerType, int $ownerId, string $now): ?int
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id FROM perangkat_login
             WHERE selector = ? AND owner_type = ? AND owner_id = ? AND revoked_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([$selector, $ownerType, $ownerId]);
        $id = $stmt->fetchColumn();

        if ($id === false) {
            return null;
        }

        self::revokeById((int) $id, $now);

        return (int) $id;
    }

    public static function revokeAllForOwner(string $ownerType, int $ownerId, string $now): int
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE perangkat_login
             SET revoked_at = ?
             WHERE owner_type = ? AND owner_id = ? AND revoked_at IS NULL'
        );
        $stmt->execute([$now, $ownerType, $ownerId]);

        return $stmt->rowCount();
    }

    public static function cleanup(string $now, string $revokedCutoff): int
    {
        $stmt = Database::pdo()->prepare(
            'DELETE FROM perangkat_login
             WHERE expires_at <= ?
                OR absolute_expires_at <= ?
                OR (revoked_at IS NOT NULL AND revoked_at < ?)'
        );
        $stmt->execute([$now, $now, $revokedCutoff]);

        return $stmt->rowCount();
    }
}
