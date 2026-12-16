<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class LoginAttempt
{
    public static function record(string $ip, ?string $identifierHash, bool $success): void
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO login_attempts (ip, identifier, berhasil, created_at) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            mb_substr($ip, 0, 45),
            $identifierHash !== null ? mb_substr($identifierHash, 0, 64) : null,
            $success ? 1 : 0,
            date('Y-m-d H:i:s'),
        ]);
    }

    public static function countFailuresSince(string $ip, string $since): int
    {
        $stmt = Database::pdo()->prepare(
            'SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND berhasil = 0 AND created_at >= ?'
        );
        $stmt->execute([$ip, $since]);

        return (int) $stmt->fetchColumn();
    }

    public static function cleanupOlderThan(int $days = 30): int
    {
        $cutoff = date('Y-m-d H:i:s', time() - (max(1, $days) * 86400));
        $stmt = Database::pdo()->prepare('DELETE FROM login_attempts WHERE created_at < ?');
        $stmt->execute([$cutoff]);

        return $stmt->rowCount();
    }
}
