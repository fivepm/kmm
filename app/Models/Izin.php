<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\Scope;

final class Izin
{
    /**
     * @param array<string, mixed> $filter
     * @return array<int, array<string, mixed>>
     */
    public static function semua(Scope $scope, array $filter = []): array
    {
        [$scopeSql, $scopeParams] = $scope->constrain('p.kelompok_id');
        $where = [$scopeSql];
        $params = $scopeParams;

        $status = trim((string) ($filter['status'] ?? ''));
        if (in_array($status, ['menunggu', 'disetujui', 'ditolak'], true)) {
            $where[] = 'i.status = ?';
            $params[] = $status;
        }

        $eventId = (int) ($filter['event_id'] ?? 0);
        if ($eventId > 0) {
            $where[] = 'i.event_id = ?';
            $params[] = $eventId;
        }

        $sql = 'SELECT i.*,
                    e.judul AS event_judul,
                    e.mulai_at AS event_mulai_at,
                    p.nama AS peserta_nama,
                    k.nama AS kelompok_nama,
                    u.nama AS diproses_oleh_nama
                FROM izin i
                INNER JOIN events e ON e.id = i.event_id
                INNER JOIN peserta p ON p.id = i.peserta_id
                INNER JOIN kelompok k ON k.id = p.kelompok_id
                LEFT JOIN users u ON u.id = i.diproses_oleh
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY FIELD(i.status, "menunggu", "disetujui", "ditolak"), i.created_at DESC';

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public static function daftarPeserta(int $pesertaId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT i.*,
                    e.judul AS event_judul,
                    e.mulai_at AS event_mulai_at,
                    e.selesai_at AS event_selesai_at,
                    u.nama AS diproses_oleh_nama
             FROM izin i
             INNER JOIN events e ON e.id = i.event_id
             LEFT JOIN users u ON u.id = i.diproses_oleh
             WHERE i.peserta_id = ?
             ORDER BY i.created_at DESC, i.id DESC'
        );
        $stmt->execute([$pesertaId]);

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public static function eventRutinTersediaUntukIzin(int $kelompokId, int $pesertaId): array
    {
        $now = date('Y-m-d H:i:s');
        $stmt = Database::pdo()->prepare(
            "SELECT e.id, e.judul, e.mulai_at, e.selesai_at, e.lokasi
             FROM events e
             INNER JOIN event_sesi s ON s.event_id = e.id AND s.urutan = 1
             WHERE e.jenis = 'rutin'
               AND e.status = 'terbuka'
               AND s.selesai_at >= ?
               AND (e.target = 'semua' OR EXISTS (
                   SELECT 1 FROM event_kelompok ek WHERE ek.event_id = e.id AND ek.kelompok_id = ?
               ))
               AND NOT EXISTS (
                   SELECT 1 FROM izin i WHERE i.event_id = e.id AND i.peserta_id = ?
               )
               AND NOT EXISTS (
                   SELECT 1 FROM presensi pr WHERE pr.sesi_id = s.id AND pr.peserta_id = ?
               )
             ORDER BY e.mulai_at ASC"
        );
        $stmt->execute([$now, $kelompokId, $pesertaId, $pesertaId]);

        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT i.*,
                    e.judul AS event_judul,
                    e.jenis AS event_jenis,
                    e.status AS event_status,
                    e.mulai_at AS event_mulai_at,
                    e.selesai_at AS event_selesai_at,
                    p.nama AS peserta_nama,
                    p.kelompok_id
             FROM izin i
             INNER JOIN events e ON e.id = i.event_id
             INNER JOIN peserta p ON p.id = i.peserta_id
             WHERE i.id = ?
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public static function findByEventPeserta(int $eventId, int $pesertaId): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM izin WHERE event_id = ? AND peserta_id = ? LIMIT 1'
        );
        $stmt->execute([$eventId, $pesertaId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public static function buat(int $eventId, int $pesertaId, string $alasan): int
    {
        $now = date('Y-m-d H:i:s');
        $stmt = Database::pdo()->prepare(
            "INSERT INTO izin (event_id, peserta_id, alasan, status, diproses_oleh, diproses_at, alasan_penolakan, created_at, updated_at)
             VALUES (?, ?, ?, 'menunggu', NULL, NULL, NULL, ?, ?)"
        );
        $stmt->execute([$eventId, $pesertaId, $alasan, $now, $now]);

        return (int) Database::pdo()->lastInsertId();
    }

    public static function proses(int $id, string $status, int $diprosesOleh, ?string $alasanPenolakan): void
    {
        $now = date('Y-m-d H:i:s');
        $stmt = Database::pdo()->prepare(
            'UPDATE izin
             SET status = ?, diproses_oleh = ?, diproses_at = ?, alasan_penolakan = ?, updated_at = ?
             WHERE id = ?'
        );
        $stmt->execute([
            $status,
            $diprosesOleh,
            $now,
            $alasanPenolakan,
            $now,
            $id,
        ]);
    }

    /** @return array<int, true> */
    public static function pesertaBerizinDisetujuiMap(int $eventId): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT peserta_id FROM izin WHERE event_id = ? AND status = 'disetujui'"
        );
        $stmt->execute([$eventId]);

        $map = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $pid) {
            $map[(int) $pid] = true;
        }

        return $map;
    }
}
