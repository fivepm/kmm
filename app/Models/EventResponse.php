<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\Scope;

final class EventResponse
{
    /** @return array<string, mixed>|null */
    public static function findByEventPeserta(int $eventId, int $pesertaId): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM event_responses WHERE event_id = ? AND peserta_id = ? LIMIT 1'
        );
        $stmt->execute([$eventId, $pesertaId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT er.*, p.nama AS peserta_nama, p.kelompok_id, k.nama AS kelompok_nama
             FROM event_responses er
             INNER JOIN peserta p ON p.id = er.peserta_id
             INNER JOIN kelompok k ON k.id = p.kelompok_id
             WHERE er.id = ?
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Daftar respons untuk event besar sesuai cakupan role.
     * Tidak menyertakan kontak orang tua atau nomor WA peserta.
     *
     * @param array<string, mixed> $filter
     * @return array<int, array<string, mixed>>
     */
    public static function daftarByEvent(int $eventId, Scope $scope, array $filter = []): array
    {
        [$scopeSql, $scopeParams] = $scope->constrain('p.kelompok_id');
        $where = ['er.event_id = ?', $scopeSql];
        $params = array_merge([$eventId], $scopeParams);

        $kehadiran = trim((string) ($filter['kehadiran'] ?? ''));
        if (in_array($kehadiran, ['hadir', 'izin'], true)) {
            $where[] = 'er.kehadiran = ?';
            $params[] = $kehadiran;
        }

        $statusKonfirmasi = trim((string) ($filter['status_konfirmasi'] ?? ''));
        if (in_array($statusKonfirmasi, ['belum', 'dikonfirmasi', 'ditolak'], true)) {
            $where[] = 'er.status_konfirmasi = ?';
            $params[] = $statusKonfirmasi;
        }

        $q = trim((string) ($filter['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(p.nama LIKE ? OR k.nama LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
        }

        $sql = 'SELECT er.id, er.event_id, er.peserta_id, er.kehadiran, er.alasan_izin,
                       er.nominal_shodaqoh, er.metode_shodaqoh, er.jawaban_tambahan,
                       er.status_konfirmasi, er.dikonfirmasi_oleh, er.dikonfirmasi_at,
                       er.created_at, er.updated_at,
                       p.nama AS peserta_nama, p.kelompok_id, k.nama AS kelompok_nama,
                       u.nama AS dikonfirmasi_oleh_nama
                FROM event_responses er
                INNER JOIN peserta p ON p.id = er.peserta_id
                INNER JOIN kelompok k ON k.id = p.kelompok_id
                LEFT JOIN users u ON u.id = er.dikonfirmasi_oleh
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY k.nama ASC, p.nama ASC';

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * Rekap ringkas target, respons, dan nominal shodaqoh per event sesuai cakupan role.
     *
     * @return array{
     *     target_peserta: int,
     *     sudah_respons: int,
     *     hadir: int,
     *     izin: int,
     *     belum_respons: int,
     *     nominal_belum: int,
     *     nominal_dikonfirmasi: int,
     *     nominal_ditolak: int,
     *     nominal_total: int
     * }
     */
    public static function rekapEvent(int $eventId, string $target, Scope $scope): array
    {
        [$scopeSql, $scopeParams] = $scope->constrain('p.kelompok_id');

        $targetWhere = ['p.aktif = 1', $scopeSql];
        $targetParams = $scopeParams;
        if ($target === 'kelompok_tertentu') {
            $targetWhere[] = 'EXISTS (SELECT 1 FROM event_kelompok ek WHERE ek.event_id = ? AND ek.kelompok_id = p.kelompok_id)';
            $targetParams[] = $eventId;
        }

        $targetStmt = Database::pdo()->prepare(
            'SELECT COUNT(*) FROM peserta p WHERE ' . implode(' AND ', $targetWhere)
        );
        $targetStmt->execute($targetParams);
        $targetCount = (int) $targetStmt->fetchColumn();

        $respStmt = Database::pdo()->prepare(
            "SELECT
                COUNT(*) AS sudah_respons,
                SUM(CASE WHEN er.kehadiran = 'hadir' THEN 1 ELSE 0 END) AS hadir,
                SUM(CASE WHEN er.kehadiran = 'izin' THEN 1 ELSE 0 END) AS izin,
                SUM(CASE WHEN er.kehadiran = 'hadir' AND er.status_konfirmasi = 'belum' THEN er.nominal_shodaqoh ELSE 0 END) AS nominal_belum,
                SUM(CASE WHEN er.kehadiran = 'hadir' AND er.status_konfirmasi = 'dikonfirmasi' THEN er.nominal_shodaqoh ELSE 0 END) AS nominal_dikonfirmasi,
                SUM(CASE WHEN er.kehadiran = 'hadir' AND er.status_konfirmasi = 'ditolak' THEN er.nominal_shodaqoh ELSE 0 END) AS nominal_ditolak,
                SUM(CASE WHEN er.kehadiran = 'hadir' THEN er.nominal_shodaqoh ELSE 0 END) AS nominal_total
             FROM event_responses er
             INNER JOIN peserta p ON p.id = er.peserta_id
             WHERE er.event_id = ? AND {$scopeSql}"
        );
        $respStmt->execute(array_merge([$eventId], $scopeParams));
        $row = $respStmt->fetch() ?: [];

        $sudah = (int) ($row['sudah_respons'] ?? 0);

        return [
            'target_peserta' => $targetCount,
            'sudah_respons' => $sudah,
            'hadir' => (int) ($row['hadir'] ?? 0),
            'izin' => (int) ($row['izin'] ?? 0),
            'belum_respons' => max(0, $targetCount - $sudah),
            'nominal_belum' => (int) ($row['nominal_belum'] ?? 0),
            'nominal_dikonfirmasi' => (int) ($row['nominal_dikonfirmasi'] ?? 0),
            'nominal_ditolak' => (int) ($row['nominal_ditolak'] ?? 0),
            'nominal_total' => (int) ($row['nominal_total'] ?? 0),
        ];
    }

    /** @param array<string, mixed> $data */
    public static function insertBaru(int $eventId, int $pesertaId, array $data): int
    {
        $now = date('Y-m-d H:i:s');
        $stmt = Database::pdo()->prepare(
            "INSERT INTO event_responses
                (event_id, peserta_id, kehadiran, alasan_izin, nominal_shodaqoh, metode_shodaqoh,
                 jawaban_tambahan, status_konfirmasi, dikonfirmasi_oleh, dikonfirmasi_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'belum', NULL, NULL, ?, ?)"
        );
        $stmt->execute([
            $eventId,
            $pesertaId,
            (string) $data['kehadiran'],
            $data['alasan_izin'],
            (int) $data['nominal_shodaqoh'],
            $data['metode_shodaqoh'],
            $data['jawaban_tambahan'],
            $now,
            $now,
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public static function updateMilikPeserta(int $id, array $data): void
    {
        $stmt = Database::pdo()->prepare(
            "UPDATE event_responses
             SET kehadiran = ?,
                 alasan_izin = ?,
                 nominal_shodaqoh = ?,
                 metode_shodaqoh = ?,
                 jawaban_tambahan = ?,
                 status_konfirmasi = 'belum',
                 dikonfirmasi_oleh = NULL,
                 dikonfirmasi_at = NULL,
                 updated_at = ?
             WHERE id = ?"
        );
        $stmt->execute([
            (string) $data['kehadiran'],
            $data['alasan_izin'],
            (int) $data['nominal_shodaqoh'],
            $data['metode_shodaqoh'],
            $data['jawaban_tambahan'],
            date('Y-m-d H:i:s'),
            $id,
        ]);
    }

    public static function ubahKonfirmasi(int $id, string $status, int $userId, string $waktu): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE event_responses
             SET status_konfirmasi = ?, dikonfirmasi_oleh = ?, dikonfirmasi_at = ?, updated_at = ?
             WHERE id = ?'
        );
        $stmt->execute([$status, $userId, $waktu, $waktu, $id]);
    }
}
