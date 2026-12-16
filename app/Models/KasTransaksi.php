<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class KasTransaksi
{
    /**
     * Menghitung saldo berjalan per bentuk (cash, saldo) dan totalnya
     * hanya dari baris yang belum dihapus (dihapus_at IS NULL).
     *
     * @return array{cash: int, saldo: int, total: int}
     */
    public static function saldoRingkas(int $desaId): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT bentuk,
                    COALESCE(SUM(CASE WHEN jenis = 'masuk' THEN CAST(nominal AS SIGNED) ELSE -CAST(nominal AS SIGNED) END), 0) AS net
             FROM kas_transaksi
             WHERE desa_id = ? AND dihapus_at IS NULL
             GROUP BY bentuk"
        );
        $stmt->execute([$desaId]);
        $rows = $stmt->fetchAll();

        $cash = 0;
        $saldo = 0;
        foreach ($rows as $row) {
            if (($row['bentuk'] ?? '') === 'cash') {
                $cash = (int) $row['net'];
            } elseif (($row['bentuk'] ?? '') === 'saldo') {
                $saldo = (int) $row['net'];
            }
        }

        return [
            'cash' => $cash,
            'saldo' => $saldo,
            'total' => $cash + $saldo,
        ];
    }

    /**
     * Ringkasan arus kas pada periode terfilter.
     *
     * @param array<string, string> $filters
     * @return array{masuk_cash: int, keluar_cash: int, masuk_saldo: int, keluar_saldo: int, total_masuk: int, total_keluar: int, netto: int}
     */
    public static function rekapPeriodik(int $desaId, array $filters): array
    {
        [$whereSql, $params] = self::buildWhere($desaId, $filters);
        $stmt = Database::pdo()->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN jenis = 'masuk' AND bentuk = 'cash' THEN nominal ELSE 0 END), 0) AS masuk_cash,
                COALESCE(SUM(CASE WHEN jenis = 'keluar' AND bentuk = 'cash' THEN nominal ELSE 0 END), 0) AS keluar_cash,
                COALESCE(SUM(CASE WHEN jenis = 'masuk' AND bentuk = 'saldo' THEN nominal ELSE 0 END), 0) AS masuk_saldo,
                COALESCE(SUM(CASE WHEN jenis = 'keluar' AND bentuk = 'saldo' THEN nominal ELSE 0 END), 0) AS keluar_saldo
             FROM kas_transaksi kt
             WHERE {$whereSql}"
        );
        $stmt->execute($params);
        $row = $stmt->fetch() ?: [];

        $masukCash = (int) ($row['masuk_cash'] ?? 0);
        $keluarCash = (int) ($row['keluar_cash'] ?? 0);
        $masukSaldo = (int) ($row['masuk_saldo'] ?? 0);
        $keluarSaldo = (int) ($row['keluar_saldo'] ?? 0);

        $totalMasuk = $masukCash + $masukSaldo;
        $totalKeluar = $keluarCash + $keluarSaldo;

        return [
            'masuk_cash' => $masukCash,
            'keluar_cash' => $keluarCash,
            'masuk_saldo' => $masukSaldo,
            'keluar_saldo' => $keluarSaldo,
            'total_masuk' => $totalMasuk,
            'total_keluar' => $totalKeluar,
            'netto' => $totalMasuk - $totalKeluar,
        ];
    }

    /**
     * @param array<string, string> $filters
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public static function paginate(int $desaId, array $filters, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        [$whereSql, $params] = self::buildWhere($desaId, $filters);

        $countStmt = Database::pdo()->prepare("SELECT COUNT(*) FROM kas_transaksi kt WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT kt.*, u.nama AS created_by_nama
                FROM kas_transaksi kt
                LEFT JOIN users u ON u.id = kt.created_by
                WHERE {$whereSql}
                ORDER BY kt.tanggal DESC, kt.id DESC
                LIMIT {$perPage} OFFSET {$offset}";
        $stmt = Database::pdo()->prepare($sql);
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
     * @param array<string, string> $filters
     * @return list<array<string, mixed>>
     */
    public static function allForExport(int $desaId, array $filters): array
    {
        [$whereSql, $params] = self::buildWhere($desaId, $filters);
        $stmt = Database::pdo()->prepare(
            "SELECT kt.*, u.nama AS created_by_nama
             FROM kas_transaksi kt
             LEFT JOIN users u ON u.id = kt.created_by
             WHERE {$whereSql}
             ORDER BY kt.tanggal ASC, kt.id ASC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $id, bool $includeDeleted = false): ?array
    {
        $sql = 'SELECT kt.*, u.nama AS created_by_nama
                FROM kas_transaksi kt
                LEFT JOIN users u ON u.id = kt.created_by
                WHERE kt.id = ?';
        if (!$includeDeleted) {
            $sql .= ' AND kt.dihapus_at IS NULL';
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
            'INSERT INTO kas_transaksi
                (desa_id, tanggal, jenis, bentuk, kategori, nominal, keterangan, bukti_path, sumber, shodaqoh_kas_id, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $data['desa_id'],
            (string) $data['tanggal'],
            (string) $data['jenis'],
            (string) $data['bentuk'],
            (string) $data['kategori'],
            (int) $data['nominal'],
            $data['keterangan'] ?? null,
            $data['bukti_path'] ?? null,
            (string) ($data['sumber'] ?? 'manual'),
            $data['shodaqoh_kas_id'] ?? null,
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
            'UPDATE kas_transaksi
             SET tanggal = ?, jenis = ?, bentuk = ?, kategori = ?, nominal = ?, keterangan = ?, bukti_path = ?, updated_at = ?
             WHERE id = ? AND dihapus_at IS NULL'
        );
        $stmt->execute([
            (string) $data['tanggal'],
            (string) $data['jenis'],
            (string) $data['bentuk'],
            (string) $data['kategori'],
            (int) $data['nominal'],
            $data['keterangan'] ?? null,
            $data['bukti_path'] ?? null,
            (string) $data['now'],
            $id,
        ]);
    }

    public static function softDelete(int $id, string $nowStr): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE kas_transaksi SET dihapus_at = ?, updated_at = ? WHERE id = ? AND dihapus_at IS NULL'
        );
        $stmt->execute([$nowStr, $nowStr, $id]);
    }

    /**
     * @param array<string, string> $filters
     * @return array{0: string, 1: list<mixed>}
     */
    private static function buildWhere(int $desaId, array $filters): array
    {
        $where = ['kt.desa_id = ?', 'kt.dihapus_at IS NULL'];
        $params = [$desaId];

        $periode = $filters['periode'] ?? 'bulanan';
        if ($periode === 'harian' && ($filters['tanggal'] ?? '') !== '') {
            $where[] = 'kt.tanggal = ?';
            $params[] = $filters['tanggal'];
        } elseif ($periode === 'bulanan' && preg_match('/^\d{4}-\d{2}$/', (string) ($filters['bulan'] ?? '')) === 1) {
            $awal = $filters['bulan'] . '-01';
            $akhir = date('Y-m-t', strtotime($awal));
            $where[] = 'kt.tanggal BETWEEN ? AND ?';
            $params[] = $awal;
            $params[] = $akhir;
        } elseif ($periode === 'rentang') {
            if (($filters['dari'] ?? '') !== '') {
                $where[] = 'kt.tanggal >= ?';
                $params[] = $filters['dari'];
            }
            if (($filters['sampai'] ?? '') !== '') {
                $where[] = 'kt.tanggal <= ?';
                $params[] = $filters['sampai'];
            }
        }

        if (in_array($filters['jenis'] ?? '', ['masuk', 'keluar'], true)) {
            $where[] = 'kt.jenis = ?';
            $params[] = $filters['jenis'];
        }

        if (in_array($filters['bentuk'] ?? '', ['cash', 'saldo'], true)) {
            $where[] = 'kt.bentuk = ?';
            $params[] = $filters['bentuk'];
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(kt.kategori LIKE ? OR kt.keterangan LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
        }

        return [implode(' AND ', $where), $params];
    }
}
