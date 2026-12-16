<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\Scope;

final class Presensi
{
    /** @return array<string, mixed>|null */
    public static function findBySesiPeserta(int $sesiId, int $pesertaId): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM presensi WHERE sesi_id = ? AND peserta_id = ? LIMIT 1'
        );
        $stmt->execute([$sesiId, $pesertaId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @param array<string, mixed> $data */
    public static function catat(array $data): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO presensi (event_id, sesi_id, peserta_id, status, metode, dicatat_oleh, waktu, catatan)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $data['event_id'],
            (int) $data['sesi_id'],
            (int) $data['peserta_id'],
            (string) $data['status'],
            (string) $data['metode'],
            $data['dicatat_oleh'] !== null ? (int) $data['dicatat_oleh'] : null,
            (string) $data['waktu'],
            isset($data['catatan']) && $data['catatan'] !== '' ? (string) $data['catatan'] : null,
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    public static function upsertIzin(
        int $eventId,
        int $sesiId,
        int $pesertaId,
        int $dicatatOleh,
        string $waktu
    ): void {
        $stmt = Database::pdo()->prepare(
            "INSERT INTO presensi (event_id, sesi_id, peserta_id, status, metode, dicatat_oleh, waktu, catatan)
             VALUES (?, ?, ?, 'izin', 'izin', ?, ?, NULL)
             ON DUPLICATE KEY UPDATE
                status = 'izin',
                metode = 'izin',
                dicatat_oleh = VALUES(dicatat_oleh),
                waktu = VALUES(waktu),
                catatan = NULL"
        );
        $stmt->execute([$eventId, $sesiId, $pesertaId, $dicatatOleh, $waktu]);
    }

    /**
     * Pencarian minimal peserta aktif target sesi untuk input presensi manual.
     * Hanya mengembalikan id, nama, dan nama kelompok (tanpa biodata/kontak).
     *
     * @param array<string, mixed> $sesi
     * @return array<int, array{id: int, nama: string, kelompok: string}>
     */
    public static function cariPesertaTargetSesi(array $sesi, string $q = '', int $limit = 15): array
    {
        $where = ['p.aktif = 1'];
        $params = [];

        if (($sesi['event_target'] ?? 'semua') === 'kelompok_tertentu') {
            $where[] = 'EXISTS (SELECT 1 FROM event_kelompok ek WHERE ek.event_id = ? AND ek.kelompok_id = p.kelompok_id)';
            $params[] = (int) $sesi['event_id'];
        }

        $q = trim($q);
        if ($q !== '') {
            $where[] = 'p.nama LIKE ?';
            $params[] = '%' . $q . '%';
        }

        $sql = 'SELECT p.id, p.nama, k.nama AS kelompok
                FROM peserta p
                INNER JOIN kelompok k ON k.id = p.kelompok_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY p.nama ASC
                LIMIT ?';

        $stmt = Database::pdo()->prepare($sql);
        $i = 1;
        foreach ($params as $val) {
            $stmt->bindValue($i++, $val);
        }
        $stmt->bindValue($i, max(1, min(50, $limit)), \PDO::PARAM_INT);
        $stmt->execute();

        return array_map(
            static fn (array $r): array => [
                'id' => (int) $r['id'],
                'nama' => (string) $r['nama'],
                'kelompok' => (string) $r['kelompok'],
            ],
            $stmt->fetchAll()
        );
    }

    /**
     * @return array{hadir: int, terlambat: int, izin: int, alpa: int, total: int}
     */
    public static function rekapRingkasEvent(int $eventId, Scope $scope): array
    {
        [$scopeSql, $scopeParams] = $scope->constrain('p.kelompok_id');
        $stmt = Database::pdo()->prepare(
            "SELECT
                SUM(CASE WHEN pr.status = 'hadir' THEN 1 ELSE 0 END) AS hadir,
                SUM(CASE WHEN pr.status = 'terlambat' THEN 1 ELSE 0 END) AS terlambat,
                SUM(CASE WHEN pr.status = 'izin' THEN 1 ELSE 0 END) AS izin,
                SUM(CASE WHEN pr.status = 'alpa' THEN 1 ELSE 0 END) AS alpa,
                COUNT(*) AS total
             FROM presensi pr
             INNER JOIN peserta p ON p.id = pr.peserta_id
             WHERE pr.event_id = ? AND {$scopeSql}"
        );
        $stmt->execute(array_merge([$eventId], $scopeParams));
        $row = $stmt->fetch() ?: [];

        return [
            'hadir' => (int) ($row['hadir'] ?? 0),
            'terlambat' => (int) ($row['terlambat'] ?? 0),
            'izin' => (int) ($row['izin'] ?? 0),
            'alpa' => (int) ($row['alpa'] ?? 0),
            'total' => (int) ($row['total'] ?? 0),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function rekapPerSesiEvent(int $eventId, Scope $scope): array
    {
        [$scopeSql, $scopeParams] = $scope->constrain('p.kelompok_id');
        $stmt = Database::pdo()->prepare(
            "SELECT s.id AS sesi_id, s.urutan, s.nama AS sesi_nama, s.mulai_at, s.selesai_at, s.alpa_diproses_at,
                SUM(CASE WHEN pr.status = 'hadir' THEN 1 ELSE 0 END) AS hadir,
                SUM(CASE WHEN pr.status = 'terlambat' THEN 1 ELSE 0 END) AS terlambat,
                SUM(CASE WHEN pr.status = 'izin' THEN 1 ELSE 0 END) AS izin,
                SUM(CASE WHEN pr.status = 'alpa' THEN 1 ELSE 0 END) AS alpa,
                COUNT(pr.id) AS total
             FROM event_sesi s
             LEFT JOIN presensi pr ON pr.sesi_id = s.id
             LEFT JOIN peserta p ON p.id = pr.peserta_id AND {$scopeSql}
             WHERE s.event_id = ?
               AND (pr.id IS NULL OR p.id IS NOT NULL)
             GROUP BY s.id, s.urutan, s.nama, s.mulai_at, s.selesai_at, s.alpa_diproses_at
             ORDER BY s.urutan ASC"
        );
        $stmt->execute(array_merge($scopeParams, [$eventId]));

        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function daftarSesi(int $sesiId, Scope $scope, string $statusFilter = ''): array
    {
        [$scopeSql, $scopeParams] = $scope->constrain('p.kelompok_id');
        $where = ['pr.sesi_id = ?', $scopeSql];
        $params = array_merge([$sesiId], $scopeParams);

        if (in_array($statusFilter, ['hadir', 'terlambat', 'izin', 'alpa'], true)) {
            $where[] = 'pr.status = ?';
            $params[] = $statusFilter;
        }

        $sql = 'SELECT pr.*, p.nama AS peserta_nama, k.nama AS kelompok_nama, u.nama AS dicatat_oleh_nama
                FROM presensi pr
                INNER JOIN peserta p ON p.id = pr.peserta_id
                INNER JOIN kelompok k ON k.id = p.kelompok_id
                LEFT JOIN users u ON u.id = pr.dicatat_oleh
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY pr.waktu DESC, p.nama ASC';

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * @return array{
     *     ringkas: array{hadir: int, terlambat: int, izin: int, alpa: int, total: int},
     *     riwayat: array<int, array<string, mixed>>
     * }
     */
    public static function rekapPeserta(int $pesertaId, int $limit = 30): array
    {
        $sumStmt = Database::pdo()->prepare(
            "SELECT
                SUM(CASE WHEN status = 'hadir' THEN 1 ELSE 0 END) AS hadir,
                SUM(CASE WHEN status = 'terlambat' THEN 1 ELSE 0 END) AS terlambat,
                SUM(CASE WHEN status = 'izin' THEN 1 ELSE 0 END) AS izin,
                SUM(CASE WHEN status = 'alpa' THEN 1 ELSE 0 END) AS alpa,
                COUNT(*) AS total
             FROM presensi
             WHERE peserta_id = ?"
        );
        $sumStmt->execute([$pesertaId]);
        $row = $sumStmt->fetch() ?: [];

        $listStmt = Database::pdo()->prepare(
            'SELECT pr.*, e.judul AS event_judul, e.jenis AS event_jenis, s.nama AS sesi_nama, s.mulai_at AS sesi_mulai_at
             FROM presensi pr
             INNER JOIN events e ON e.id = pr.event_id
             INNER JOIN event_sesi s ON s.id = pr.sesi_id
             WHERE pr.peserta_id = ?
             ORDER BY s.mulai_at DESC, pr.id DESC
             LIMIT ?'
        );
        $listStmt->bindValue(1, $pesertaId, \PDO::PARAM_INT);
        $listStmt->bindValue(2, $limit, \PDO::PARAM_INT);
        $listStmt->execute();

        return [
            'ringkas' => [
                'hadir' => (int) ($row['hadir'] ?? 0),
                'terlambat' => (int) ($row['terlambat'] ?? 0),
                'izin' => (int) ($row['izin'] ?? 0),
                'alpa' => (int) ($row['alpa'] ?? 0),
                'total' => (int) ($row['total'] ?? 0),
            ],
            'riwayat' => $listStmt->fetchAll(),
        ];
    }
}
