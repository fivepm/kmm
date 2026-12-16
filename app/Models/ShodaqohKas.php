<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class ShodaqohKas
{
    /**
     * @param array<string, string> $filters
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public static function paginate(int $desaId, array $filters, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $where = ['k.desa_id = ?'];
        $params = [$desaId];

        if (in_array($filters['status'] ?? '', ['belum', 'dikonfirmasi', 'ditolak'], true)) {
            $where[] = 's.status_konfirmasi = ?';
            $params[] = $filters['status'];
        }
        if (in_array($filters['metode'] ?? '', ['tunai', 'qris'], true)) {
            $where[] = 's.metode = ?';
            $params[] = $filters['metode'];
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(p.nama LIKE ? OR k.nama LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
        }

        $whereSql = implode(' AND ', $where);
        $countStmt = Database::pdo()->prepare(
            "SELECT COUNT(*)
             FROM shodaqoh_kas s
             JOIN peserta p ON p.id = s.peserta_id
             JOIN kelompok k ON k.id = p.kelompok_id
             WHERE {$whereSql}"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $stmt = Database::pdo()->prepare(
            "SELECT s.*, p.nama AS peserta_nama, k.nama AS kelompok_nama,
                    u_buat.nama AS dibuat_oleh_nama, u_konf.nama AS dikonfirmasi_oleh_nama
             FROM shodaqoh_kas s
             JOIN peserta p ON p.id = s.peserta_id
             JOIN kelompok k ON k.id = p.kelompok_id
             LEFT JOIN users u_buat ON u_buat.id = s.dibuat_oleh
             LEFT JOIN users u_konf ON u_konf.id = s.dikonfirmasi_oleh
             WHERE {$whereSql}
             ORDER BY FIELD(s.status_konfirmasi, 'belum', 'dikonfirmasi', 'ditolak'), s.created_at DESC, s.id DESC
             LIMIT {$perPage} OFFSET {$offset}"
        );
        $stmt->execute($params);

        return [
            'items' => $stmt->fetchAll(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * Riwayat shodaqoh kas milik satu peserta (untuk halaman peserta).
     *
     * @return list<array<string, mixed>>
     */
    public static function daftarMilikPeserta(int $pesertaId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT s.*, u_konf.nama AS dikonfirmasi_oleh_nama
             FROM shodaqoh_kas s
             LEFT JOIN users u_konf ON u_konf.id = s.dikonfirmasi_oleh
             WHERE s.peserta_id = ?
             ORDER BY s.created_at DESC, s.id DESC'
        );
        $stmt->execute([$pesertaId]);
        return $stmt->fetchAll();
    }

    /**
     * Ringkasan total terkonfirmasi untuk halaman admin/bendahara.
     *
     * @return array{belum_count: int, total_dikonfirmasi: int}
     */
    public static function ringkasan(int $desaId): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT
                SUM(CASE WHEN s.status_konfirmasi = 'belum' THEN 1 ELSE 0 END) AS belum_count,
                COALESCE(SUM(CASE WHEN s.status_konfirmasi = 'dikonfirmasi' THEN s.nominal ELSE 0 END), 0) AS total_dikonfirmasi
             FROM shodaqoh_kas s
             JOIN peserta p ON p.id = s.peserta_id
             JOIN kelompok k ON k.id = p.kelompok_id
             WHERE k.desa_id = ?"
        );
        $stmt->execute([$desaId]);
        $row = $stmt->fetch() ?: [];

        return [
            'belum_count' => (int) ($row['belum_count'] ?? 0),
            'total_dikonfirmasi' => (int) ($row['total_dikonfirmasi'] ?? 0),
        ];
    }

    /**
     * Pencarian peserta minimal (id, nama, kelompok) khusus modul keuangan,
     * tanpa membuka data pribadi peserta.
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
            "SELECT p.id, p.nama, k.nama AS kelompok_nama
             FROM peserta p
             JOIN kelompok k ON k.id = p.kelompok_id
             WHERE {$whereSql}
             ORDER BY p.nama ASC
             LIMIT {$limit}"
        );
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $id, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT s.*, p.nama AS peserta_nama, p.kelompok_id, k.desa_id, k.nama AS kelompok_nama
                FROM shodaqoh_kas s
                JOIN peserta p ON p.id = s.peserta_id
                JOIN kelompok k ON k.id = p.kelompok_id
                WHERE s.id = ?
                LIMIT 1';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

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
            'INSERT INTO shodaqoh_kas
                (peserta_id, nominal, metode, status_konfirmasi, dibuat_oleh, dikonfirmasi_oleh, dikonfirmasi_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $data['peserta_id'],
            (int) $data['nominal'],
            (string) $data['metode'],
            (string) $data['status_konfirmasi'],
            $data['dibuat_oleh'] ?? null,
            $data['dikonfirmasi_oleh'] ?? null,
            $data['dikonfirmasi_at'] ?? null,
            (string) $data['created_at'],
        ]);

        return (int) Database::pdo()->lastInsertId();
    }
}
