<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Setting
{
    /** @return array<string, string|null> */
    public static function all(): array
    {
        $rows = Database::pdo()->query('SELECT kunci, nilai FROM settings')->fetchAll();
        $result = [];

        foreach ($rows as $row) {
            $result[(string) $row['kunci']] = $row['nilai'] !== null ? (string) $row['nilai'] : null;
        }

        return $result;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $stmt = Database::pdo()->prepare('SELECT nilai FROM settings WHERE kunci = ? LIMIT 1');
        $stmt->execute([$key]);
        $value = $stmt->fetchColumn();

        if ($value === false) {
            return $default;
        }

        return $value !== null ? (string) $value : $default;
    }

    public static function simpan(string $kunci, ?string $nilai, ?int $updatedBy): void
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO settings (kunci, nilai, updated_by, updated_at)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE nilai = VALUES(nilai), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)'
        );
        $stmt->execute([$kunci, $nilai, $updatedBy, date('Y-m-d H:i:s')]);
    }
}
