<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\Event;
use App\Models\EventSesi;
use App\Models\Izin;
use App\Models\Presensi;
use DateTimeImmutable;
use DateTimeZone;

final class IzinService
{
    /**
     * @param array<string, mixed> $principal
     */
    public function ajukan(
        int $eventId,
        string $alasan,
        array $principal,
        Request $request,
        ?DateTimeImmutable $now = null
    ): int {
        if (($principal['type'] ?? '') !== 'peserta') {
            throw ValidasiException::satu('Hanya peserta yang dapat mengajukan izin.');
        }

        $pesertaId = (int) ($principal['id'] ?? 0);
        $kelompokId = (int) ($principal['kelompok_id'] ?? 0);
        $alasan = trim($alasan);

        if ($eventId <= 0) {
            throw ValidasiException::satu('Pilih jadwal pengajian terlebih dahulu.', 'event_id');
        }
        if ($alasan === '') {
            throw ValidasiException::satu('Alasan izin wajib diisi.', 'alasan');
        }
        if (mb_strlen($alasan) > 255) {
            throw ValidasiException::satu('Alasan izin maksimal 255 karakter.', 'alasan');
        }

        $event = Event::findRutinById($eventId);
        if ($event === null || ($event['status'] ?? '') !== 'terbuka') {
            throw ValidasiException::satu('Jadwal pengajian rutin tidak tersedia atau belum dibuka.');
        }

        if (!Event::isTargetKelompok($eventId, (string) $event['target'], $kelompokId)) {
            throw ValidasiException::satu('Anda bukan target peserta pada jadwal pengajian ini.');
        }

        $tz = new DateTimeZone('Asia/Jakarta');
        $now = $now ?? new DateTimeImmutable('now', $tz);
        $selesaiAt = new DateTimeImmutable((string) $event['selesai_at'], $tz);

        if ($now > $selesaiAt) {
            throw ValidasiException::satu('Sesi pengajian sudah selesai sehingga tidak dapat mengajukan izin lagi.');
        }

        if (Izin::findByEventPeserta($eventId, $pesertaId) !== null) {
            throw ValidasiException::satu('Anda sudah mengajukan izin untuk pengajian ini.');
        }

        $sesiId = (int) ($event['sesi_id'] ?? 0);
        if ($sesiId > 0 && Presensi::findBySesiPeserta($sesiId, $pesertaId) !== null) {
            throw ValidasiException::satu('Status presensi Anda sudah tercatat pada pengajian ini.');
        }

        return Database::transaction(function () use ($eventId, $pesertaId, $alasan, $event, $principal, $request): int {
            $id = Izin::buat($eventId, $pesertaId, $alasan);

            AuditLog::catat(
                'peserta',
                $pesertaId,
                'izin',
                'create',
                'izin',
                $id,
                null,
                [
                    'event_id' => $eventId,
                    'peserta_id' => $pesertaId,
                    'alasan' => $alasan,
                    'status' => 'menunggu',
                ],
                'Pengajuan izin pengajian: ' . (string) $event['judul'],
                $request->ip(),
                $request->userAgent()
            );

            return $id;
        });
    }

    /**
     * @param array<string, mixed> $principal
     */
    public function setujui(int $izinId, array $principal, Request $request): void
    {
        $izin = Izin::findById($izinId);
        if ($izin === null) {
            throw ValidasiException::satu('Data izin tidak ditemukan.');
        }

        if (($izin['status'] ?? '') !== 'menunggu') {
            throw ValidasiException::satu('Permohonan izin ini sudah diproses sebelumnya.');
        }

        $nowStr = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');
        $actorId = (int) $principal['id'];
        $eventId = (int) $izin['event_id'];
        $pesertaId = (int) $izin['peserta_id'];

        Database::transaction(function () use ($izinId, $eventId, $pesertaId, $actorId, $nowStr, $izin, $principal, $request): void {
            Izin::proses($izinId, 'disetujui', $actorId, null);

            foreach (EventSesi::findByEventId($eventId) as $sesi) {
                Presensi::upsertIzin(
                    $eventId,
                    (int) $sesi['id'],
                    $pesertaId,
                    $actorId,
                    $nowStr
                );
            }

            AuditLog::catat(
                'user',
                $actorId,
                'izin',
                'approve',
                'izin',
                $izinId,
                ['status' => 'menunggu'],
                ['status' => 'disetujui', 'diproses_oleh' => $actorId, 'diproses_at' => $nowStr],
                'Setujui izin ' . (string) $izin['peserta_nama'] . ' untuk ' . (string) $izin['event_judul'],
                $request->ip(),
                $request->userAgent()
            );

            WaQueue::antreUntukPeserta(
                'izin.disetujui',
                $pesertaId,
                [
                    'nama_event' => (string) $izin['event_judul'],
                    'tanggal_event' => (string) ($izin['event_mulai_at'] ?? ''),
                ],
                'izin',
                $izinId
            );
        });
    }

    /**
     * @param array<string, mixed> $principal
     */
    public function tolak(int $izinId, string $alasanPenolakan, array $principal, Request $request): void
    {
        $alasanPenolakan = trim($alasanPenolakan);
        if ($alasanPenolakan === '') {
            throw ValidasiException::satu('Alasan penolakan wajib diisi.', 'alasan_penolakan');
        }
        if (mb_strlen($alasanPenolakan) > 255) {
            throw ValidasiException::satu('Alasan penolakan maksimal 255 karakter.', 'alasan_penolakan');
        }

        $izin = Izin::findById($izinId);
        if ($izin === null) {
            throw ValidasiException::satu('Data izin tidak ditemukan.');
        }

        if (($izin['status'] ?? '') !== 'menunggu') {
            throw ValidasiException::satu('Permohonan izin ini sudah diproses sebelumnya.');
        }

        $nowStr = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');
        $actorId = (int) $principal['id'];

        Database::transaction(function () use ($izinId, $actorId, $alasanPenolakan, $nowStr, $izin, $request): void {
            Izin::proses($izinId, 'ditolak', $actorId, $alasanPenolakan);

            AuditLog::catat(
                'user',
                $actorId,
                'izin',
                'reject',
                'izin',
                $izinId,
                ['status' => 'menunggu'],
                [
                    'status' => 'ditolak',
                    'diproses_oleh' => $actorId,
                    'diproses_at' => $nowStr,
                    'alasan_penolakan' => $alasanPenolakan,
                ],
                'Tolak izin ' . (string) $izin['peserta_nama'] . ' untuk ' . (string) $izin['event_judul'],
                $request->ip(),
                $request->userAgent()
            );

            WaQueue::antreUntukPeserta(
                'izin.ditolak',
                (int) $izin['peserta_id'],
                [
                    'nama_event' => (string) $izin['event_judul'],
                    'tanggal_event' => (string) ($izin['event_mulai_at'] ?? ''),
                    'alasan_penolakan' => $alasanPenolakan,
                ],
                'izin',
                $izinId
            );
        });
    }
}
