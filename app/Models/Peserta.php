<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Peserta
{
    private const SELECT = 'SELECT p.*, k.nama AS kelompok_nama
        FROM peserta p
        JOIN kelompok k ON k.id = p.kelompok_id';

    /** @return array<string, mixed>|null */
    public static function findByQrHash(string $hash): ?array
    {
        $stmt = Database::pdo()->prepare(self::SELECT . ' WHERE p.qr_token_hash = ? LIMIT 1');
        $stmt->execute([$hash]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(self::SELECT . ' WHERE p.id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }
}
