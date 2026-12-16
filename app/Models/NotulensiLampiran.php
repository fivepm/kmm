<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class NotulensiLampiran
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function findByNotulensiId(int $notulensiId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM notulensi_lampiran WHERE notulensi_id = ? ORDER BY id ASC'
        );
        $stmt->execute([$notulensiId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM notulensi_lampiran WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function create(array $data): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO notulensi_lampiran (notulensi_id, path, nama_asli, mime, ukuran, created_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $data['notulensi_id'],
            (string) $data['path'],
            (string) $data['nama_asli'],
            (string) $data['mime'],
            (int) $data['ukuran'],
            (string) $data['created_at'],
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    public static function delete(int $id): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM notulensi_lampiran WHERE id = ?');
        $stmt->execute([$id]);
    }
}
