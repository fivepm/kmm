<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\FotoRequest;
use App\Models\Peserta;
use Throwable;

final class FotoRequestService
{
    /**
     * Peserta mengajukan pergantian foto. Satu permohonan aktif per peserta.
     *
     * @param array<string, mixed>|null $file
     * @param array<string, mixed> $principal
     */
    public function ajukan(?array $file, array $principal, Request $request): int
    {
        $pesertaId = Scope::for($principal)->ownPesertaId();
        if ($pesertaId === null || $pesertaId <= 0) {
            throw ValidasiException::satu('Hanya peserta yang dapat mengajukan pergantian foto.');
        }

        if ($file === null || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw ValidasiException::satu('Pilih foto baru terlebih dahulu.', 'foto');
        }

        if (FotoRequest::menungguPeserta($pesertaId) !== null) {
            throw ValidasiException::satu('Masih ada permohonan yang menunggu. Tunggu keputusan pengurus.');
        }

        $path = FotoService::simpan($file, 'peserta_pending');

        try {
            return Database::transaction(function () use ($pesertaId, $path, $principal, $request): int {
                $id = FotoRequest::buat($pesertaId, $path);

                AuditLog::catat(
                    'peserta',
                    $pesertaId,
                    'foto_peserta',
                    'foto.ajukan',
                    'peserta_foto_request',
                    $id,
                    null,
                    ['foto_baru_path' => $path],
                    'Peserta mengajukan pergantian foto',
                    $request->ip(),
                    $request->userAgent()
                );

                return $id;
            });
        } catch (Throwable $exception) {
            FotoService::hapus($path);
            throw $exception;
        }
    }

    /**
     * @param array<string, mixed> $principal
     */
    public function setujui(int $id, array $principal, Request $request): void
    {
        $this->pastikanPemroses($principal);

        $permohonan = FotoRequest::findById($id);
        if ($permohonan === null) {
            throw ValidasiException::satu('Permohonan tidak ditemukan.');
        }
        if ((string) $permohonan['status'] !== 'menunggu') {
            throw ValidasiException::satu('Permohonan ini sudah diproses.');
        }

        $pesertaId = (int) $permohonan['peserta_id'];
        $lama = (string) $permohonan['foto_lama'];
        $baru = null;

        try {
            Database::transaction(function () use ($id, $pesertaId, $permohonan, $principal, $request, &$baru): void {
                $baru = UploadGambar::pindahkan((string) $permohonan['foto_baru_path'], 'peserta', 'jpg');
                FotoRequest::setujui($id, $pesertaId, (int) $principal['id'], $baru);

                AuditLog::catat(
                    'user',
                    (int) $principal['id'],
                    'foto_peserta',
                    'foto.setujui',
                    'peserta_foto_request',
                    $id,
                    ['foto_path' => $lama],
                    ['foto_path' => $baru],
                    'Setujui pergantian foto peserta ' . $permohonan['peserta_nama'],
                    $request->ip(),
                    $request->userAgent()
                );

                WaQueue::antreUntukPeserta(
                    'foto.disetujui',
                    $pesertaId,
                    [],
                    'peserta_foto_request',
                    $id
                );
            });
        } catch (Throwable $exception) {
            if (is_string($baru) && $baru !== '') {
                FotoService::hapus($baru);
            }
            throw $exception;
        }

        FotoService::hapus($lama);
    }

    /**
     * @param array<string, mixed> $principal
     */
    public function tolak(int $id, string $alasan, array $principal, Request $request): void
    {
        $this->pastikanPemroses($principal);

        $permohonan = FotoRequest::findById($id);
        if ($permohonan === null) {
            throw ValidasiException::satu('Permohonan tidak ditemukan.');
        }
        if ((string) $permohonan['status'] !== 'menunggu') {
            throw ValidasiException::satu('Permohonan ini sudah diproses.');
        }

        $alasan = trim($alasan);
        if ($alasan === '') {
            throw ValidasiException::satu('Alasan penolakan wajib diisi.', 'alasan');
        }
        if (mb_strlen($alasan) > 255) {
            throw ValidasiException::satu('Alasan penolakan maksimal 255 karakter.', 'alasan');
        }

        Database::transaction(function () use ($id, $alasan, $permohonan, $principal, $request): void {
            FotoRequest::tolak($id, (int) $principal['id'], $alasan);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'foto_peserta',
                'foto.tolak',
                'peserta_foto_request',
                $id,
                ['status' => 'menunggu'],
                ['status' => 'ditolak', 'alasan' => $alasan],
                'Tolak pergantian foto peserta ' . $permohonan['peserta_nama'],
                $request->ip(),
                $request->userAgent()
            );

            WaQueue::antreUntukPeserta(
                'foto.ditolak',
                (int) $permohonan['peserta_id'],
                ['alasan_penolakan' => $alasan],
                'peserta_foto_request',
                $id
            );
        });

        FotoService::hapus((string) $permohonan['foto_baru_path']);
    }

    /** @param array<string, mixed> $principal */
    private function pastikanPemroses(array $principal): void
    {
        $role = (string) ($principal['role'] ?? '');

        if (!in_array($role, ['ketua_desa', 'divisi_administrasi'], true)) {
            throw new AccessDeniedException('Hanya Ketua KMM Desa atau Divisi Administrasi yang dapat memproses permohonan foto.');
        }
    }
}
