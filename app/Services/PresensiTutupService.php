<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\EventSesi;
use App\Models\Presensi;
use DateTimeImmutable;
use DateTimeZone;

final class PresensiTutupService
{
    /**
     * Memproses alpa otomatis untuk seluruh sesi yang sudah lewat waktu selesai
     * dan belum memiliki `alpa_diproses_at`.
     *
     * @return array{sesi_diproses: int, alpa_dibuat: int}
     */
    public function prosesSemua(?DateTimeImmutable $now = null): array
    {
        $now = $now ?? new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
        $sesiList = EventSesi::sesiSiapTutupAlpa($now);

        $sesiDiproses = 0;
        $alpaDibuat = 0;

        foreach ($sesiList as $sesi) {
            $jumlah = $this->prosesSesi((int) $sesi['id'], $now);
            if ($jumlah >= 0) {
                $sesiDiproses++;
                $alpaDibuat += $jumlah;
            }
        }

        return [
            'sesi_diproses' => $sesiDiproses,
            'alpa_dibuat' => $alpaDibuat,
        ];
    }

    /**
     * Memproses alpa otomatis untuk satu sesi secara idempoten (hanya sekali per sesi).
     * Mengembalikan jumlah baris alpa yang dibuat, atau -1 jika sesi sudah pernah diproses / belum selesai.
     */
    public function prosesSesi(int $sesiId, ?DateTimeImmutable $now = null): int
    {
        $tz = new DateTimeZone('Asia/Jakarta');
        $now = $now ?? new DateTimeImmutable('now', $tz);
        $nowStr = $now->format('Y-m-d H:i:s');

        return Database::transaction(function () use ($sesiId, $tz, $now, $nowStr): int {
            $pdo = Database::pdo();

            $lockStmt = $pdo->prepare(
                "SELECT s.id, s.event_id, s.nama, s.mulai_at, s.selesai_at, s.alpa_diproses_at,
                        e.target AS event_target, e.status AS event_status, e.judul AS event_judul
                 FROM event_sesi s
                 INNER JOIN events e ON e.id = s.event_id
                 WHERE s.id = ?
                 FOR UPDATE"
            );
            $lockStmt->execute([$sesiId]);
            $sesi = $lockStmt->fetch();

            if ($sesi === false || $sesi['alpa_diproses_at'] !== null) {
                return -1;
            }

            if (!in_array((string) $sesi['event_status'], ['terbuka', 'ditutup'], true)) {
                return -1;
            }

            $selesaiAt = new DateTimeImmutable((string) $sesi['selesai_at'], $tz);
            if ($now <= $selesaiAt) {
                return -1;
            }

            $eventId = (int) $sesi['event_id'];
            $where = [
                'p.aktif = 1',
                'NOT EXISTS (SELECT 1 FROM presensi pr WHERE pr.sesi_id = ? AND pr.peserta_id = p.id)',
                "NOT EXISTS (SELECT 1 FROM izin i WHERE i.event_id = ? AND i.peserta_id = p.id AND i.status = 'disetujui')",
                "NOT EXISTS (SELECT 1 FROM event_responses er WHERE er.event_id = ? AND er.peserta_id = p.id AND er.kehadiran = 'izin')",
            ];
            $params = [$sesiId, $eventId, $eventId];

            if (($sesi['event_target'] ?? 'semua') === 'kelompok_tertentu') {
                $where[] = 'EXISTS (SELECT 1 FROM event_kelompok ek WHERE ek.event_id = ? AND ek.kelompok_id = p.kelompok_id)';
                $params[] = $eventId;
            }

            $pesertaStmt = $pdo->prepare(
                'SELECT p.id FROM peserta p WHERE ' . implode(' AND ', $where)
            );
            $pesertaStmt->execute($params);
            $pesertaIds = array_map('intval', $pesertaStmt->fetchAll(\PDO::FETCH_COLUMN));

            $alpaCount = 0;
            foreach ($pesertaIds as $pid) {
                Presensi::catat([
                    'event_id' => $eventId,
                    'sesi_id' => $sesiId,
                    'peserta_id' => $pid,
                    'status' => 'alpa',
                    'metode' => 'otomatis',
                    'dicatat_oleh' => null,
                    'waktu' => $nowStr,
                    'catatan' => 'Alpa otomatis setelah sesi selesai',
                ]);
                $alpaCount++;
            }

            EventSesi::tandaiAlpaDiproses($sesiId, $nowStr);

            AuditLog::catat(
                'sistem',
                null,
                'presensi',
                'auto_alpa',
                'event_sesi',
                $sesiId,
                null,
                [
                    'event_id' => $eventId,
                    'sesi_id' => $sesiId,
                    'alpa_count' => $alpaCount,
                    'alpa_diproses_at' => $nowStr,
                ],
                'Alpa otomatis sesi ' . (string) $sesi['nama'] . ' (' . (string) $sesi['event_judul'] . '): ' . $alpaCount . ' peserta'
            );

            foreach ($pesertaIds as $pid) {
                WaQueue::antreUntukPeserta(
                    'presensi.alpa',
                    $pid,
                    [
                        'nama_event' => (string) $sesi['event_judul'],
                        'tanggal_event' => (string) ($sesi['mulai_at'] ?? $sesi['selesai_at']),
                    ],
                    'event_sesi',
                    $sesiId
                );
            }

            return $alpaCount;
        });
    }
}
