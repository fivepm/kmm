<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

final class EventSesi
{
    /** @return array<string, mixed>|null */
    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT s.*,
                    e.desa_id,
                    e.jenis AS event_jenis,
                    e.judul AS event_judul,
                    e.lokasi AS event_lokasi,
                    e.target AS event_target,
                    e.status AS event_status
             FROM event_sesi s
             INNER JOIN events e ON e.id = s.event_id
             WHERE s.id = ?
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return array<int, array<string, mixed>> */
    public static function findByEventId(int $eventId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM event_sesi WHERE event_id = ? ORDER BY urutan ASC'
        );
        $stmt->execute([$eventId]);

        return $stmt->fetchAll();
    }

    /**
     * Daftar sesi dari event terbuka yang sedang berada di jendela presensi.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function sesiDalamJendelaPresensi(?DateTimeImmutable $now = null): array
    {
        $now = $now ?? new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
        $bukaMenit = self::settingMenit('presensi_buka_menit', 15);
        $nowStr = $now->format('Y-m-d H:i:s');

        $stmt = Database::pdo()->prepare(
            "SELECT s.*,
                    e.judul AS event_judul,
                    e.jenis AS event_jenis,
                    e.lokasi AS event_lokasi,
                    e.target AS event_target,
                    e.status AS event_status
             FROM event_sesi s
             INNER JOIN events e ON e.id = s.event_id
             WHERE e.status = 'terbuka'
               AND DATE_SUB(s.mulai_at, INTERVAL ? MINUTE) <= ?
               AND s.selesai_at >= ?
             ORDER BY s.mulai_at ASC, s.urutan ASC"
        );
        $stmt->bindValue(1, $bukaMenit, \PDO::PARAM_INT);
        $stmt->bindValue(2, $nowStr);
        $stmt->bindValue(3, $nowStr);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Sesi yang sudah melewati waktu selesai dan belum pernah diproses alpa otomatis.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function sesiSiapTutupAlpa(?DateTimeImmutable $now = null): array
    {
        $now = $now ?? new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
        $stmt = Database::pdo()->prepare(
            "SELECT s.*,
                    e.desa_id,
                    e.judul AS event_judul,
                    e.jenis AS event_jenis,
                    e.target AS event_target,
                    e.status AS event_status
             FROM event_sesi s
             INNER JOIN events e ON e.id = s.event_id
             WHERE e.status IN ('terbuka', 'ditutup')
               AND s.selesai_at < ?
               AND s.alpa_diproses_at IS NULL
             ORDER BY s.selesai_at ASC"
        );
        $stmt->execute([$now->format('Y-m-d H:i:s')]);

        return $stmt->fetchAll();
    }

    public static function tandaiAlpaDiproses(int $sesiId, string $waktu): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE event_sesi SET alpa_diproses_at = ?, updated_at = ? WHERE id = ? AND alpa_diproses_at IS NULL'
        );
        $stmt->execute([$waktu, $waktu, $sesiId]);
    }

    /**
     * Evaluasi jendela presensi untuk satu sesi berdasarkan pengaturan di `settings`.
     *
     * @param array<string, mixed> $sesi
     * @return array{
     *     status: 'belum_dibuka'|'hadir'|'terlambat'|'sudah_berakhir',
     *     buka_at: DateTimeImmutable,
     *     batas_hadir_at: DateTimeImmutable,
     *     selesai_at: DateTimeImmutable,
     *     buka_menit: int,
     *     toleransi_menit: int
     * }
     */
    public static function evaluasiJendela(array $sesi, ?DateTimeImmutable $now = null): array
    {
        $tz = new DateTimeZone('Asia/Jakarta');
        $now = $now ?? new DateTimeImmutable('now', $tz);
        $bukaMenit = self::settingMenit('presensi_buka_menit', 15);
        $toleransiMenit = self::settingMenit('presensi_toleransi_menit', 15);

        $mulaiAt = new DateTimeImmutable((string) $sesi['mulai_at'], $tz);
        $selesaiAt = new DateTimeImmutable((string) $sesi['selesai_at'], $tz);
        $bukaAt = $mulaiAt->sub(new DateInterval('PT' . $bukaMenit . 'M'));
        $batasHadirAt = $mulaiAt->add(new DateInterval('PT' . $toleransiMenit . 'M'));

        if ($now < $bukaAt) {
            $status = 'belum_dibuka';
        } elseif ($now > $selesaiAt) {
            $status = 'sudah_berakhir';
        } elseif ($now <= $batasHadirAt) {
            $status = 'hadir';
        } else {
            $status = 'terlambat';
        }

        return [
            'status' => $status,
            'buka_at' => $bukaAt,
            'batas_hadir_at' => $batasHadirAt,
            'selesai_at' => $selesaiAt,
            'buka_menit' => $bukaMenit,
            'toleransi_menit' => $toleransiMenit,
        ];
    }

    public static function settingMenit(string $kunci, int $default): int
    {
        $val = Setting::get($kunci, (string) $default);
        if ($val === null || !preg_match('/^\d+$/', trim($val))) {
            return $default;
        }

        return max(0, (int) $val);
    }

    public static function sudahAdaPresensi(int $sesiId): bool
    {
        $stmt = Database::pdo()->prepare('SELECT 1 FROM presensi WHERE sesi_id = ? LIMIT 1');
        $stmt->execute([$sesiId]);

        return $stmt->fetchColumn() !== false;
    }

    public static function jumlahSesi(int $eventId): int
    {
        $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM event_sesi WHERE event_id = ?');
        $stmt->execute([$eventId]);

        return (int) $stmt->fetchColumn();
    }

    public static function tambahSesi(int $eventId, string $nama, string $mulaiAt, string $selesaiAt): int
    {
        $pdo = Database::pdo();
        $maxStmt = $pdo->prepare('SELECT COALESCE(MAX(urutan), 0) FROM event_sesi WHERE event_id = ?');
        $maxStmt->execute([$eventId]);
        $nextUrutan = ((int) $maxStmt->fetchColumn()) + 1;
        $now = date('Y-m-d H:i:s');

        $stmt = $pdo->prepare(
            'INSERT INTO event_sesi (event_id, urutan, nama, mulai_at, selesai_at, alpa_diproses_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, NULL, ?, ?)'
        );
        $stmt->execute([$eventId, $nextUrutan, $nama, $mulaiAt, $selesaiAt, $now, $now]);

        return (int) $pdo->lastInsertId();
    }

    public static function ubahSesi(int $sesiId, string $nama, string $mulaiAt, string $selesaiAt): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE event_sesi SET nama = ?, mulai_at = ?, selesai_at = ?, updated_at = ? WHERE id = ?'
        );
        $stmt->execute([$nama, $mulaiAt, $selesaiAt, date('Y-m-d H:i:s'), $sesiId]);
    }

    public static function hapusSesi(int $sesiId, int $eventId): void
    {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM event_sesi WHERE id = ? AND event_id = ?')->execute([$sesiId, $eventId]);

        $rows = self::findByEventId($eventId);
        $upd = $pdo->prepare('UPDATE event_sesi SET urutan = ? WHERE id = ?');
        $urutan = 1;
        foreach ($rows as $row) {
            $upd->execute([$urutan++, (int) $row['id']]);
        }
    }
}
