<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\Event;
use App\Models\EventSesi;
use App\Models\Peserta;
use App\Models\Presensi;
use DateTimeImmutable;
use DateTimeZone;
use PDOException;

final class PresensiService
{
    /**
     * Proses scan QR oleh divisi presensi. Mengembalikan struktur JSON seragam sesuai AGENTS.md.
     *
     * @param array<string, mixed> $principal
     * @return array{
     *     status: 'success'|'error',
     *     code: string,
     *     message: string,
     *     peserta: array{nama: string, kelompok: string, foto_url: string}|null
     * }
     */
    public function scanQr(
        int $sesiId,
        string $qrToken,
        array $principal,
        Request $request,
        ?DateTimeImmutable $now = null
    ): array {
        $now = $now ?? new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
        $token = trim($qrToken);

        if ($token === '') {
            return $this->err('qr_tidak_dikenal', 'QR tidak dikenal.');
        }

        $sesi = EventSesi::findById($sesiId);
        if ($sesi === null || ($sesi['event_status'] ?? '') !== 'terbuka') {
            return $this->err('sesi_sudah_berakhir', 'Sesi presensi tidak tersedia atau sudah ditutup.');
        }

        $peserta = Peserta::findByQrHash(QrToken::hash($token));
        if ($peserta === null) {
            return $this->err('qr_tidak_dikenal', 'QR tidak dikenal.');
        }

        $pesertaInfo = $this->infoMinimal($peserta);

        if ((int) ($peserta['aktif'] ?? 0) !== 1) {
            return $this->err('peserta_nonaktif', 'Peserta tidak aktif.', $pesertaInfo);
        }

        if (!Event::isTargetKelompok(
            (int) $sesi['event_id'],
            (string) $sesi['event_target'],
            (int) $peserta['kelompok_id']
        )) {
            return $this->err('bukan_target_event', 'Peserta bukan target event ini.', $pesertaInfo);
        }

        $jendela = EventSesi::evaluasiJendela($sesi, $now);
        if ($jendela['status'] === 'belum_dibuka') {
            return $this->err('sesi_belum_dibuka', 'Presensi belum dibuka.', $pesertaInfo);
        }
        if ($jendela['status'] === 'sudah_berakhir') {
            return $this->err('sesi_sudah_berakhir', 'Sesi presensi sudah berakhir.', $pesertaInfo);
        }

        return $this->simpanPresensi(
            $sesi,
            $peserta,
            $pesertaInfo,
            $jendela['status'],
            'qr',
            null,
            $principal,
            $request,
            $now
        );
    }

    /**
     * Input presensi manual cadangan oleh divisi presensi.
     *
     * @param array<string, mixed> $principal
     * @return array{
     *     status: 'success'|'error',
     *     code: string,
     *     message: string,
     *     peserta: array{nama: string, kelompok: string, foto_url: string}|null
     * }
     */
    public function catatManual(
        int $sesiId,
        int $pesertaId,
        string $catatan,
        array $principal,
        Request $request,
        ?DateTimeImmutable $now = null
    ): array {
        $now = $now ?? new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));

        $sesi = EventSesi::findById($sesiId);
        if ($sesi === null || ($sesi['event_status'] ?? '') !== 'terbuka') {
            return $this->err('sesi_sudah_berakhir', 'Sesi presensi tidak tersedia atau sudah ditutup.');
        }

        $peserta = $pesertaId > 0 ? Peserta::findById($pesertaId) : null;
        if ($peserta === null) {
            return $this->err('qr_tidak_dikenal', 'Peserta tidak ditemukan.');
        }

        $pesertaInfo = $this->infoMinimal($peserta);

        if ((int) ($peserta['aktif'] ?? 0) !== 1) {
            return $this->err('peserta_nonaktif', 'Peserta tidak aktif.', $pesertaInfo);
        }

        if (!Event::isTargetKelompok(
            (int) $sesi['event_id'],
            (string) $sesi['event_target'],
            (int) $peserta['kelompok_id']
        )) {
            return $this->err('bukan_target_event', 'Peserta bukan target event ini.', $pesertaInfo);
        }

        $jendela = EventSesi::evaluasiJendela($sesi, $now);
        if ($jendela['status'] === 'belum_dibuka') {
            return $this->err('sesi_belum_dibuka', 'Presensi belum dibuka.', $pesertaInfo);
        }
        if ($jendela['status'] === 'sudah_berakhir') {
            return $this->err('sesi_sudah_berakhir', 'Sesi presensi sudah berakhir.', $pesertaInfo);
        }

        $catatanTrim = mb_substr(trim($catatan), 0, 255);

        return $this->simpanPresensi(
            $sesi,
            $peserta,
            $pesertaInfo,
            $jendela['status'],
            'manual',
            $catatanTrim !== '' ? $catatanTrim : 'Input manual divisi presensi',
            $principal,
            $request,
            $now
        );
    }

    /**
     * @param array<string, mixed> $sesi
     * @param array<string, mixed> $peserta
     * @param array{nama: string, kelompok: string, foto_url: string} $pesertaInfo
     * @param array<string, mixed> $principal
     * @return array{
     *     status: 'success'|'error',
     *     code: string,
     *     message: string,
     *     peserta: array{nama: string, kelompok: string, foto_url: string}
     * }
     */
    private function simpanPresensi(
        array $sesi,
        array $peserta,
        array $pesertaInfo,
        string $statusKehadiran,
        string $metode,
        ?string $catatan,
        array $principal,
        Request $request,
        DateTimeImmutable $now
    ): array {
        $sesiId = (int) $sesi['id'];
        $eventId = (int) $sesi['event_id'];
        $pesertaId = (int) $peserta['id'];

        $existing = Presensi::findBySesiPeserta($sesiId, $pesertaId);
        if ($existing !== null) {
            return $this->err(
                'sudah_presensi',
                'Peserta sudah tercatat presensi (' . (string) $existing['status'] . ') pada sesi ini.',
                $pesertaInfo
            );
        }

        $waktuStr = $now->format('Y-m-d H:i:s');

        try {
            Database::transaction(function () use (
                $eventId,
                $sesiId,
                $pesertaId,
                $statusKehadiran,
                $metode,
                $catatan,
                $waktuStr,
                $principal,
                $request,
                $pesertaInfo
            ): void {
                $id = Presensi::catat([
                    'event_id' => $eventId,
                    'sesi_id' => $sesiId,
                    'peserta_id' => $pesertaId,
                    'status' => $statusKehadiran,
                    'metode' => $metode,
                    'dicatat_oleh' => (int) $principal['id'],
                    'waktu' => $waktuStr,
                    'catatan' => $catatan,
                ]);

                AuditLog::catat(
                    'user',
                    (int) $principal['id'],
                    'presensi',
                    'create',
                    'presensi',
                    $id,
                    null,
                    [
                        'event_id' => $eventId,
                        'sesi_id' => $sesiId,
                        'peserta_id' => $pesertaId,
                        'status' => $statusKehadiran,
                        'metode' => $metode,
                        'waktu' => $waktuStr,
                    ],
                    'Catat presensi ' . $statusKehadiran . ' (' . $metode . ') untuk ' . $pesertaInfo['nama'],
                    $request->ip(),
                    $request->userAgent()
                );
            });
        } catch (PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                return $this->err('sudah_presensi', 'Peserta sudah tercatat presensi pada sesi ini.', $pesertaInfo);
            }
            throw $exception;
        }

        return [
            'status' => 'success',
            'code' => 'ok',
            'message' => 'Presensi berhasil dicatat (' . $statusKehadiran . ').',
            'peserta' => $pesertaInfo,
        ];
    }

    /**
     * @param array<string, mixed> $peserta
     * @return array{nama: string, kelompok: string, foto_url: string}
     */
    private function infoMinimal(array $peserta): array
    {
        return [
            'nama' => (string) $peserta['nama'],
            'kelompok' => (string) ($peserta['kelompok_nama'] ?? ''),
            'foto_url' => '/presensi/foto/' . (int) $peserta['id'],
        ];
    }

    /**
     * @param array{nama: string, kelompok: string, foto_url: string}|null $peserta
     * @return array{
     *     status: 'error',
     *     code: string,
     *     message: string,
     *     peserta: array{nama: string, kelompok: string, foto_url: string}|null
     * }
     */
    private function err(string $code, string $message, ?array $peserta = null): array
    {
        return [
            'status' => 'error',
            'code' => $code,
            'message' => $message,
            'peserta' => $peserta,
        ];
    }
}
