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
               AND e.jenis = 'rutin'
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
}
