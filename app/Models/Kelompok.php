<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Kelompok
{
    private const SELECT = 'SELECT k.*,
            (SELECT COUNT(*) FROM peserta p WHERE p.kelompok_id = k.id AND p.aktif = 1) AS jumlah_peserta
        FROM kelompok k';

    /**
     * @param array<int, int>|null $kelompokIds null = semua kelompok
     * @return array<int, array<string, mixed>>
     */
    public static function semua(?array $kelompokIds = null, bool $hanyaAktif = false): array
    {
        $where = [];
        $params = [];

        if ($hanyaAktif) {
            $where[] = 'k.aktif = 1';
        }

        if ($kelompokIds !== null) {
            if ($kelompokIds === []) {
                return [];
            }
            $placeholders = implode(', ', array_fill(0, count($kelompokIds), '?'));
            $where[] = 'k.id IN (' . $placeholders . ')';
            $params = $kelompokIds;
        }

        $sql = self::SELECT
            . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
            . ' ORDER BY k.nama ASC';

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(self::SELECT . ' WHERE k.id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public static function kodeDipakai(string $kode, ?int $kecualiId = null): bool
    {
        if ($kecualiId === null) {
            $stmt = Database::pdo()->prepare('SELECT 1 FROM kelompok WHERE kode = ? LIMIT 1');
            $stmt->execute([$kode]);
        } else {
            $stmt = Database::pdo()->prepare('SELECT 1 FROM kelompok WHERE kode = ? AND id <> ? LIMIT 1');
            $stmt->execute([$kode, $kecualiId]);
        }

        return $stmt->fetchColumn() !== false;
    }

    public static function jumlahPesertaAktif(int $id): int
    {
        $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM peserta WHERE kelompok_id = ? AND aktif = 1');
        $stmt->execute([$id]);

        return (int) $stmt->fetchColumn();
    }

    /** @param array<string, mixed> $data */
    public static function buat(array $data): int
    {
        $now = date('Y-m-d H:i:s');
        $stmt = Database::pdo()->prepare(
            'INSERT INTO kelompok (desa_id, nama, kode, aktif, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $data['desa_id'],
            (string) $data['nama'],
            (string) $data['kode'],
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
            'UPDATE kelompok SET nama = ?, kode = ?, aktif = ?, updated_at = ? WHERE id = ?'
        );
        $stmt->execute([
            (string) $data['nama'],
            (string) $data['kode'],
            (int) $data['aktif'],
            date('Y-m-d H:i:s'),
            $id,
        ]);
    }

    /** @return array<int, array{id: int, nama: string}> */
    public static function opsi(): array
    {
        $rows = Database::pdo()->query('SELECT id, nama FROM kelompok WHERE aktif = 1 ORDER BY nama ASC')->fetchAll();

        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'nama' => (string) $row['nama']],
            $rows
        );
    }
}
