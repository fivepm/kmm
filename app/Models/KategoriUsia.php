<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class KategoriUsia
{
    private const SELECT = 'SELECT k.*,
            (SELECT COUNT(*) FROM peserta p
              WHERE p.aktif = 1
                AND TIMESTAMPDIFF(YEAR, p.tanggal_lahir, CURDATE()) BETWEEN k.usia_min AND COALESCE(k.usia_max, 255)
            ) AS jumlah_peserta
        FROM kategori_usia k';

    /** @return array<int, array<string, mixed>> */
    public static function semua(): array
    {
        return Database::pdo()
            ->query(self::SELECT . ' ORDER BY k.urutan ASC, k.usia_min ASC, k.id ASC')
            ->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public static function aktif(): array
    {
        return Database::pdo()
            ->query(self::SELECT . ' WHERE k.aktif = 1 ORDER BY k.urutan ASC, k.usia_min ASC, k.id ASC')
            ->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(self::SELECT . ' WHERE k.id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public static function namaDipakai(string $nama, ?int $kecualiId = null): bool
    {
        if ($kecualiId === null) {
            $stmt = Database::pdo()->prepare('SELECT 1 FROM kategori_usia WHERE nama = ? LIMIT 1');
            $stmt->execute([$nama]);
        } else {
            $stmt = Database::pdo()->prepare('SELECT 1 FROM kategori_usia WHERE nama = ? AND id <> ? LIMIT 1');
            $stmt->execute([$nama, $kecualiId]);
        }

        return $stmt->fetchColumn() !== false;
    }

    /**
     * @return array<int, array{id: int, nama: string, usia_min: int, usia_max: int|null}>
     */
    public static function rentangAktif(?int $kecualiId = null): array
    {
        $sql = 'SELECT id, nama, usia_min, usia_max FROM kategori_usia WHERE aktif = 1';
        $params = [];

        if ($kecualiId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $kecualiId;
        }

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);

        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'nama' => (string) $row['nama'],
                'usia_min' => (int) $row['usia_min'],
                'usia_max' => $row['usia_max'] !== null ? (int) $row['usia_max'] : null,
            ],
            $stmt->fetchAll()
        );
    }

    /** @param array<string, mixed> $data */
    public static function buat(array $data): int
    {
        $now = date('Y-m-d H:i:s');
        $stmt = Database::pdo()->prepare(
            'INSERT INTO kategori_usia (nama, usia_min, usia_max, urutan, aktif, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (string) $data['nama'],
            (int) $data['usia_min'],
            $data['usia_max'],
            (int) $data['urutan'],
            (int) $data['aktif'],
            $now,
            $now,
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public static function ubah(int $id, array $data): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE kategori_usia SET nama = ?, usia_min = ?, usia_max = ?, urutan = ?, aktif = ?, updated_at = ?
             WHERE id = ?'
        );
        $stmt->execute([
            (string) $data['nama'],
            (int) $data['usia_min'],
            $data['usia_max'],
            (int) $data['urutan'],
            (int) $data['aktif'],
            date('Y-m-d H:i:s'),
            $id,
        ]);
    }
}
