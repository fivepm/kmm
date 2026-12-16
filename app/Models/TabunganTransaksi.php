<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class TabunganTransaksi
{
    /**
     * Menghitung saldo tabungan aktif seorang peserta (dihapus_at IS NULL).
     * Bila $forUpdate = true, mengunci baris peserta terlebih dahulu agar tidak ada balapan data.
     */
    public static function saldoPeserta(int $pesertaId, bool $forUpdate = false): int
    {
        if ($forUpdate) {
            $lock = Database::pdo()->prepare('SELECT id FROM peserta WHERE id = ? FOR UPDATE');
            $lock->execute([$pesertaId]);
        }

        $stmt = Database::pdo()->prepare(
            "SELECT COALESCE(SUM(CASE WHEN jenis = 'setor' THEN CAST(nominal AS SIGNED) ELSE -CAST(nominal AS SIGNED) END), 0) AS saldo
             FROM tabungan_transaksi
             WHERE peserta_id = ? AND dihapus_at IS NULL"
        );
        $stmt->execute([$pesertaId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Rekap saldo seluruh peserta di desa (hanya id, nama, kelompok, total_setor, total_tarik, saldo).
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int, total_saldo_desa: int}
     */
    public static function rekapPeserta(int $desaId, string $q = '', int $page = 1, int $perPage = 25): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $where = ['k.desa_id = ?', 'p.aktif = 1'];
        $params = [$desaId];
        $q = trim($q);
        if ($q !== '') {
            $where[] = '(p.nama LIKE ? OR k.nama LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
        }
        $whereSql = implode(' AND ', $where);

        $countStmt = Database::pdo()->prepare(
            "SELECT COUNT(*)
             FROM peserta p
             JOIN kelompok k ON k.id = p.kelompok_id
             WHERE {$whereSql}"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $stmt = Database::pdo()->prepare(
            "SELECT p.id AS peserta_id, p.nama AS peserta_nama, k.nama AS kelompok_nama,
                    COALESCE(SUM(CASE WHEN tt.dihapus_at IS NULL AND tt.jenis = 'setor' THEN tt.nominal ELSE 0 END), 0) AS total_setor,
                    COALESCE(SUM(CASE WHEN tt.dihapus_at IS NULL AND tt.jenis = 'tarik' THEN tt.nominal ELSE 0 END), 0) AS total_tarik,
                    COALESCE(SUM(CASE WHEN tt.dihapus_at IS NULL THEN (CASE WHEN tt.jenis = 'setor' THEN CAST(tt.nominal AS SIGNED) ELSE -CAST(tt.nominal AS SIGNED) END) ELSE 0 END), 0) AS saldo
             FROM peserta p
             JOIN kelompok k ON k.id = p.kelompok_id
             LEFT JOIN tabungan_transaksi tt ON tt.peserta_id = p.id
             WHERE {$whereSql}
             GROUP BY p.id, p.nama, k.nama
             ORDER BY p.nama ASC
             LIMIT {$perPage} OFFSET {$offset}"
        );
        $stmt->execute($params);

        $sumStmt = Database::pdo()->prepare(
            "SELECT COALESCE(SUM(CASE WHEN tt.jenis = 'setor' THEN CAST(tt.nominal AS SIGNED) ELSE -CAST(tt.nominal AS SIGNED) END), 0)
             FROM tabungan_transaksi tt
             JOIN peserta p ON p.id = tt.peserta_id
             JOIN kelompok k ON k.id = p.kelompok_id
             WHERE k.desa_id = ? AND tt.dihapus_at IS NULL"
        );
        $sumStmt->execute([$desaId]);
        $totalSaldoDesa = (int) $sumStmt->fetchColumn();

        return [
            'items' => $stmt->fetchAll(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
            'total_saldo_desa' => $totalSaldoDesa,
        ];
    }

    /**
     * Pencarian peserta minimal khusus modul tabungan (id, nama, kelompok_nama, saldo).
     *
     * @return list<array<string, mixed>>
     */
    public static function cariPesertaMinimal(int $desaId, string $q = '', int $limit = 20): array
    {
        $limit = max(1, min(50, $limit));
        $where = ['k.desa_id = ?', 'p.aktif = 1'];
        $params = [$desaId];
        $q = trim($q);
        if ($q !== '') {
            $where[] = '(p.nama LIKE ? OR k.nama LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
        }
        $whereSql = implode(' AND ', $where);

        $stmt = Database::pdo()->prepare(
            "SELECT p.id, p.nama, k.nama AS kelompok_nama,
                    COALESCE(SUM(CASE WHEN tt.dihapus_at IS NULL THEN (CASE WHEN tt.jenis = 'setor' THEN CAST(tt.nominal AS SIGNED) ELSE -CAST(tt.nominal AS SIGNED) END) ELSE 0 END), 0) AS saldo
             FROM peserta p
             JOIN kelompok k ON k.id = p.kelompok_id
             LEFT JOIN tabungan_transaksi tt ON tt.peserta_id = p.id
             WHERE {$whereSql}
             GROUP BY p.id, p.nama, k.nama
             ORDER BY p.nama ASC
             LIMIT {$limit}"
        );
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function infoPesertaMinimal(int $pesertaId, int $desaId): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT p.id, p.nama, p.aktif, k.nama AS kelompok_nama
             FROM peserta p
             JOIN kelompok k ON k.id = p.kelompok_id
             WHERE p.id = ? AND k.desa_id = ?
             LIMIT 1'
        );
        $stmt->execute([$pesertaId, $desaId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function riwayatPeserta(int $pesertaId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT tt.*, u.nama AS created_by_nama
             FROM tabungan_transaksi tt
             LEFT JOIN users u ON u.id = tt.created_by
             WHERE tt.peserta_id = ? AND tt.dihapus_at IS NULL
             ORDER BY tt.tanggal DESC, tt.id DESC'
        );
        $stmt->execute([$pesertaId]);

        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $id, bool $includeDeleted = false): ?array
    {
        $sql = 'SELECT tt.*, p.nama AS peserta_nama, k.desa_id, k.nama AS kelompok_nama
                FROM tabungan_transaksi tt
                JOIN peserta p ON p.id = tt.peserta_id
                JOIN kelompok k ON k.id = p.kelompok_id
                WHERE tt.id = ?';
        if (!$includeDeleted) {
            $sql .= ' AND tt.dihapus_at IS NULL';
        }
        $sql .= ' LIMIT 1';

        $stmt = Database::pdo()->prepare($sql);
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
            'INSERT INTO tabungan_transaksi
                (peserta_id, tanggal, jenis, nominal, keterangan, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $data['peserta_id'],
            (string) $data['tanggal'],
            (string) $data['jenis'],
            (int) $data['nominal'],
            $data['keterangan'] ?? null,
            (int) $data['created_by'],
            (string) $data['now'],
            (string) $data['now'],
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function update(int $id, array $data): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE tabungan_transaksi
             SET tanggal = ?, jenis = ?, nominal = ?, keterangan = ?, updated_at = ?
             WHERE id = ? AND dihapus_at IS NULL'
        );
        $stmt->execute([
            (string) $data['tanggal'],
            (string) $data['jenis'],
            (int) $data['nominal'],
            $data['keterangan'] ?? null,
            (string) $data['now'],
            $id,
        ]);
    }

    public static function softDelete(int $id, string $nowStr): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE tabungan_transaksi SET dihapus_at = ?, updated_at = ? WHERE id = ? AND dihapus_at IS NULL'
        );
        $stmt->execute([$nowStr, $nowStr, $id]);
    }
}
