<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Peserta
{
    /**
     * Pola usia & kategori usia sesuai DATABASE.md tabel 4b: dihitung saat query,
     * tidak disimpan, agar tidak basi.
     */
    private const SELECT = 'SELECT p.*, k.nama AS kelompok_nama, u.nama AS pencatat_nama,
            TIMESTAMPDIFF(YEAR, p.tanggal_lahir, CURDATE()) AS usia,
            ku.nama AS kategori_usia
        FROM peserta p
        JOIN kelompok k ON k.id = p.kelompok_id
        LEFT JOIN users u ON u.id = p.created_by
        LEFT JOIN kategori_usia ku
          ON ku.aktif = 1
         AND TIMESTAMPDIFF(YEAR, p.tanggal_lahir, CURDATE()) BETWEEN ku.usia_min AND COALESCE(ku.usia_max, 255)';

    private const FROM = 'FROM peserta p
        JOIN kelompok k ON k.id = p.kelompok_id
        LEFT JOIN kategori_usia ku
          ON ku.aktif = 1
         AND TIMESTAMPDIFF(YEAR, p.tanggal_lahir, CURDATE()) BETWEEN ku.usia_min AND COALESCE(ku.usia_max, 255)';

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

    /**
     * Daftar peserta ber-cakupan dengan pencarian, filter kategori usia,
     * filter status, dan paginasi sisi server.
     *
     * @param array{q?: string, kategori?: string, kelompok?: int|null, status?: string} $filter
     * @param array<int, int>|null $kelompokIds null = semua kelompok
     * @return array{rows: array<int, array<string, mixed>>, total: int}
     */
    public static function daftar(array $filter, ?array $kelompokIds, int $halaman, int $perHalaman): array
    {
        [$where, $params] = self::susunFilter($filter, $kelompokIds);
        $sqlWhere = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $countStmt = Database::pdo()->prepare('SELECT COUNT(*) ' . self::FROM . $sqlWhere);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $halaman = max(1, $halaman);
        $perHalaman = max(1, min(100, $perHalaman));
        $offset = ($halaman - 1) * $perHalaman;

        $stmt = Database::pdo()->prepare(
            self::SELECT . $sqlWhere . ' ORDER BY p.nama ASC, p.id ASC LIMIT ? OFFSET ?'
        );

        $posisi = 1;
        foreach ($params as $nilai) {
            $stmt->bindValue($posisi++, $nilai);
        }
        $stmt->bindValue($posisi++, $perHalaman, \PDO::PARAM_INT);
        $stmt->bindValue($posisi, $offset, \PDO::PARAM_INT);
        $stmt->execute();

        return ['rows' => $stmt->fetchAll(), 'total' => $total];
    }

    /**
     * @param array{q?: string, kategori?: string, kelompok?: int|null, status?: string} $filter
     * @param array<int, int>|null $kelompokIds
     * @return array{0: array<int, string>, 1: array<int, mixed>}
     */
    private static function susunFilter(array $filter, ?array $kelompokIds): array
    {
        $where = [];
        $params = [];

        if ($kelompokIds !== null) {
            if ($kelompokIds === []) {
                $where[] = '1 = 0';
            } else {
                $placeholders = implode(', ', array_fill(0, count($kelompokIds), '?'));
                $where[] = 'p.kelompok_id IN (' . $placeholders . ')';
                foreach ($kelompokIds as $id) {
                    $params[] = (int) $id;
                }
            }
        }

        $status = (string) ($filter['status'] ?? 'semua');
        if ($status === 'aktif') {
            $where[] = 'p.aktif = 1';
        } elseif ($status === 'nonaktif') {
            $where[] = 'p.aktif = 0';
        }

        $kelompok = $filter['kelompok'] ?? null;
        if ($kelompok !== null && $kelompok !== '' && (int) $kelompok > 0) {
            $where[] = 'p.kelompok_id = ?';
            $params[] = (int) $kelompok;
        }

        $kategori = trim((string) ($filter['kategori'] ?? ''));
        if ($kategori === 'belum') {
            $where[] = 'ku.id IS NULL';
        } elseif ($kategori !== '' && ctype_digit($kategori)) {
            $where[] = 'ku.id = ?';
            $params[] = (int) $kategori;
        }

        $q = trim((string) ($filter['q'] ?? ''));
        if ($q !== '') {
            $where[] = 'p.nama LIKE ?';
            $params[] = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
        }

        return [$where, $params];
    }

    /** @return array<int, array{id: int, nama: string, kelompok_nama: string}> */
    public static function idsDalamCakupan(?array $kelompokIds): array
    {
        $sql = 'SELECT p.id, p.nama, k.nama AS kelompok_nama
                FROM peserta p JOIN kelompok k ON k.id = p.kelompok_id
                WHERE p.aktif = 1';
        $params = [];

        if ($kelompokIds !== null) {
            if ($kelompokIds === []) {
                return [];
            }
            $placeholders = implode(', ', array_fill(0, count($kelompokIds), '?'));
            $sql .= ' AND p.kelompok_id IN (' . $placeholders . ')';
            $params = $kelompokIds;
        }

        $stmt = Database::pdo()->prepare($sql . ' ORDER BY k.nama ASC, p.nama ASC');
        $stmt->execute($params);

        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'nama' => (string) $row['nama'],
                'kelompok_nama' => (string) $row['kelompok_nama'],
            ],
            $stmt->fetchAll()
        );
    }

    /** @param array<string, mixed> $data */
    public static function buat(array $data): int
    {
        $now = date('Y-m-d H:i:s');
        $stmt = Database::pdo()->prepare(
            'INSERT INTO peserta
                (kelompok_id, nama, tempat_lahir, tanggal_lahir, jenis_kelamin, domisili,
                 no_wa, nama_ayah, no_wa_ayah, nama_ibu, no_wa_ibu, foto_path,
                 qr_token_hash, qr_version, aktif, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $data['kelompok_id'],
            (string) $data['nama'],
            (string) $data['tempat_lahir'],
            (string) $data['tanggal_lahir'],
            (string) $data['jenis_kelamin'],
            (string) $data['domisili'],
            $data['no_wa'],
            $data['nama_ayah'],
            $data['no_wa_ayah'],
            $data['nama_ibu'],
            $data['no_wa_ibu'],
            (string) $data['foto_path'],
            (string) $data['qr_token_hash'],
            (int) ($data['aktif'] ?? 1),
            (int) $data['created_by'],
            $now,
            $now,
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public static function ubah(int $id, array $data): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE peserta
             SET kelompok_id = ?, nama = ?, tempat_lahir = ?, tanggal_lahir = ?, jenis_kelamin = ?,
                 domisili = ?, no_wa = ?, nama_ayah = ?, no_wa_ayah = ?, nama_ibu = ?, no_wa_ibu = ?,
                 foto_path = ?, aktif = ?, updated_at = ?
             WHERE id = ?'
        );
        $stmt->execute([
            (int) $data['kelompok_id'],
            (string) $data['nama'],
            (string) $data['tempat_lahir'],
            (string) $data['tanggal_lahir'],
            (string) $data['jenis_kelamin'],
            (string) $data['domisili'],
            $data['no_wa'],
            $data['nama_ayah'],
            $data['no_wa_ayah'],
            $data['nama_ibu'],
            $data['no_wa_ibu'],
            (string) $data['foto_path'],
            (int) $data['aktif'],
            date('Y-m-d H:i:s'),
            $id,
        ]);
    }

    public static function ubahFoto(int $id, string $fotoPath): void
    {
        $stmt = Database::pdo()->prepare('UPDATE peserta SET foto_path = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$fotoPath, date('Y-m-d H:i:s'), $id]);
    }

    public static function aturAktif(int $id, int $aktif): void
    {
        $stmt = Database::pdo()->prepare('UPDATE peserta SET aktif = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$aktif, date('Y-m-d H:i:s'), $id]);
    }

    public static function perbaruiQr(int $id, string $hash): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE peserta SET qr_token_hash = ?, qr_version = qr_version + 1, updated_at = ? WHERE id = ?'
        );
        $stmt->execute([$hash, date('Y-m-d H:i:s'), $id]);
    }

    public static function jumlah(?array $kelompokIds): int
    {
        $sql = 'SELECT COUNT(*) FROM peserta p WHERE p.aktif = 1';
        $params = [];

        if ($kelompokIds !== null) {
            if ($kelompokIds === []) {
                return 0;
            }
            $placeholders = implode(', ', array_fill(0, count($kelompokIds), '?'));
            $sql .= ' AND p.kelompok_id IN (' . $placeholders . ')';
            $params = $kelompokIds;
        }

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }
}
