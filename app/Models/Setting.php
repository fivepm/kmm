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
}
