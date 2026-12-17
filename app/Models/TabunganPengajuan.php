<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class TabunganPengajuan
{
    /**
     * Jumlah nominal pengajuan penarikan yang masih berstatus 'menunggu'.
     */
    public static function nominalTarikMenunggu(int $pesertaId, ?int $excludeId = null): int
    {
        $sql = "SELECT COALESCE(SUM(nominal), 0)
                FROM tabungan_pengajuan
                WHERE peserta_id = ? AND jenis = 'tarik' AND status = 'menunggu'";
        $params = [$pesertaId];
        if ($excludeId !== null && $excludeId > 0) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Saldo tersedia = saldo aktif (TabunganTransaksi::saldoPeserta) dikurangi pengajuan tarik lain yang menunggu.
     */
    public static function saldoTersedia(int $pesertaId, bool $forUpdate = false, ?int $excludeId = null): int
    {
        $saldo = TabunganTransaksi::saldoPeserta($pesertaId, $forUpdate);
        $menunggu = self::nominalTarikMenunggu($pesertaId, $excludeId);

        return $saldo - $menunggu;
    }

    public static function hasMenungguByJenis(int $pesertaId, string $jenis): bool
    {
        $stmt = Database::pdo()->prepare(
            "SELECT 1
             FROM tabungan_pengajuan
             WHERE peserta_id = ? AND jenis = ? AND status = 'menunggu'
             LIMIT 1"
        );
        $stmt->execute([$pesertaId, $jenis]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $id, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT tp.*, p.nama AS peserta_nama, p.aktif AS peserta_aktif,
                       k.desa_id, k.nama AS kelompok_nama,
                       u.nama AS pemroses_nama
                FROM tabungan_pengajuan tp
                JOIN peserta p ON p.id = tp.peserta_id
                JOIN kelompok k ON k.id = p.kelompok_id
                LEFT JOIN users u ON u.id = tp.diproses_oleh
                WHERE tp.id = ?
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
     * Daftar pengajuan milik satu peserta (untuk halaman Tabungan peserta).
     *
     * @return list<array<string, mixed>>
     */
    public static function listByPeserta(int $pesertaId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT tp.*, u.nama AS pemroses_nama
             FROM tabungan_pengajuan tp
             LEFT JOIN users u ON u.id = tp.diproses_oleh
             WHERE tp.peserta_id = ?
             ORDER BY tp.created_at DESC, tp.id DESC'
        );
        $stmt->execute([$pesertaId]);

        return $stmt->fetchAll();
    }

    /**
     * Daftar pengajuan untuk bendahara/ketua desa dengan filter status & jenis serta paginasi.
     *
     * @param array{status?: string, jenis?: string} $filters
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public static function listAdmin(int $desaId, array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $where = ['k.desa_id = ?'];
        $params = [$desaId];

        $status = (string) ($filters['status'] ?? '');
        if (in_array($status, ['menunggu', 'disetujui', 'ditolak', 'dibatalkan'], true)) {
            $where[] = 'tp.status = ?';
            $params[] = $status;
        }

        $jenis = (string) ($filters['jenis'] ?? '');
        if (in_array($jenis, ['setor', 'tarik'], true)) {
            $where[] = 'tp.jenis = ?';
            $params[] = $jenis;
        }

        $whereSql = implode(' AND ', $where);

        $countStmt = Database::pdo()->prepare(
            "SELECT COUNT(*)
             FROM tabungan_pengajuan tp
             JOIN peserta p ON p.id = tp.peserta_id
             JOIN kelompok k ON k.id = p.kelompok_id
             WHERE {$whereSql}"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $stmt = Database::pdo()->prepare(
            "SELECT tp.*, p.nama AS peserta_nama, k.nama AS kelompok_nama,
                    u.nama AS pemroses_nama
             FROM tabungan_pengajuan tp
             JOIN peserta p ON p.id = tp.peserta_id
             JOIN kelompok k ON k.id = p.kelompok_id
             LEFT JOIN users u ON u.id = tp.diproses_oleh
             WHERE {$whereSql}
             ORDER BY CASE WHEN tp.status = 'menunggu' THEN 0 ELSE 1 END ASC, tp.created_at DESC, tp.id DESC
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

    public static function countMenunggu(int $desaId): int
    {
        $stmt = Database::pdo()->prepare(
            "SELECT COUNT(*)
             FROM tabungan_pengajuan tp
             JOIN peserta p ON p.id = tp.peserta_id
             JOIN kelompok k ON k.id = p.kelompok_id
             WHERE k.desa_id = ? AND tp.status = 'menunggu'"
        );
        $stmt->execute([$desaId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function create(array $data): int
    {
        $stmt = Database::pdo()->prepare(
            "INSERT INTO tabungan_pengajuan
                (peserta_id, jenis, nominal, metode, bukti_path, catatan, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 'menunggu', ?, ?)"
        );
        $stmt->execute([
            (int) $data['peserta_id'],
            (string) $data['jenis'],
            (int) $data['nominal'],
            $data['metode'] ?? null,
            $data['bukti_path'] ?? null,
            $data['catatan'] ?? null,
            (string) $data['now'],
            (string) $data['now'],
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    public static function markDisetujui(
        int $id,
        int $userId,
        int $transaksiId,
        string $nowStr
    ): bool {
        $stmt = Database::pdo()->prepare(
            "UPDATE tabungan_pengajuan
             SET status = 'disetujui',
                 diproses_oleh = ?,
                 diproses_at = ?,
                 alasan_penolakan = NULL,
                 tabungan_transaksi_id = ?,
                 updated_at = ?
             WHERE id = ? AND status = 'menunggu'"
        );
        $stmt->execute([$userId, $nowStr, $transaksiId, $nowStr, $id]);

        return $stmt->rowCount() === 1;
    }

    public static function markDitolak(
        int $id,
        int $userId,
        string $alasan,
        string $nowStr
    ): bool {
        $stmt = Database::pdo()->prepare(
            "UPDATE tabungan_pengajuan
             SET status = 'ditolak',
                 diproses_oleh = ?,
                 diproses_at = ?,
                 alasan_penolakan = ?,
                 updated_at = ?
             WHERE id = ? AND status = 'menunggu'"
        );
        $stmt->execute([$userId, $nowStr, $alasan, $nowStr, $id]);

        return $stmt->rowCount() === 1;
    }

    public static function markDibatalkan(int $id, int $pesertaId, string $nowStr): bool
    {
        $stmt = Database::pdo()->prepare(
            "UPDATE tabungan_pengajuan
             SET status = 'dibatalkan',
                 updated_at = ?
             WHERE id = ? AND peserta_id = ? AND status = 'menunggu'"
        );
        $stmt->execute([$nowStr, $id, $pesertaId]);

        return $stmt->rowCount() === 1;
    }
}
