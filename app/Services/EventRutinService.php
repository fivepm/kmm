<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\Event;
use App\Models\Kelompok;
use DateTimeImmutable;
use DateTimeZone;

final class EventRutinService
{
    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     */
    public function buat(array $input, array $principal, Request $request): int
    {
        [$data, $kelompokIds] = $this->validasi($input);
        $data['desa_id'] = (int) ($principal['desa_id'] ?? 0);
        $data['created_by'] = (int) $principal['id'];
        $data['status'] = 'draft';

        return Database::transaction(function () use ($data, $kelompokIds, $principal, $request): int {
            $id = Event::buatRutin($data, $kelompokIds);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'event',
                'create',
                'events',
                $id,
                null,
                [
                    'jenis' => 'rutin',
                    'judul' => $data['judul'],
                    'mulai_at' => $data['mulai_at'],
                    'selesai_at' => $data['selesai_at'],
                    'lokasi' => $data['lokasi'],
                    'target' => $data['target'],
                    'kelompok_ids' => $kelompokIds,
                    'status' => 'draft',
                ],
                'Buat jadwal pengajian rutin: ' . $data['judul'],
                $request->ip(),
                $request->userAgent()
            );

            return $id;
        });
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     */
    public function ubah(int $id, array $input, array $principal, Request $request): void
    {
        $lama = Event::findRutinById($id);
        if ($lama === null) {
            throw ValidasiException::satu('Jadwal pengajian rutin tidak ditemukan.');
        }

        if (Event::sudahAdaPresensiAtauIzin($id)) {
            throw ValidasiException::satu(
                'Jadwal sudah memiliki data presensi atau izin sehingga tidak dapat diubah. Anda hanya dapat menutup status event.'
            );
        }

        [$data, $kelompokIds] = $this->validasi($input);

        Database::transaction(function () use ($id, $data, $kelompokIds, $lama, $principal, $request): void {
            Event::ubahRutin($id, $data, $kelompokIds);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'event',
                'update',
                'events',
                $id,
                [
                    'judul' => $lama['judul'],
                    'mulai_at' => $lama['mulai_at'],
                    'selesai_at' => $lama['selesai_at'],
                    'lokasi' => $lama['lokasi'],
                    'target' => $lama['target'],
                    'kelompok_ids' => $lama['kelompok_ids'] ?? [],
                ],
                [
                    'judul' => $data['judul'],
                    'mulai_at' => $data['mulai_at'],
                    'selesai_at' => $data['selesai_at'],
                    'lokasi' => $data['lokasi'],
                    'target' => $data['target'],
                    'kelompok_ids' => $kelompokIds,
                ],
                'Ubah jadwal pengajian rutin: ' . $data['judul'],
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /**
     * @param array<string, mixed> $principal
     */
    public function ubahStatus(int $id, string $statusBaru, array $principal, Request $request): void
    {
        if (!in_array($statusBaru, ['draft', 'terbuka', 'ditutup'], true)) {
            throw ValidasiException::satu('Status event tidak valid.');
        }

        $lama = Event::findRutinById($id);
        if ($lama === null) {
            throw ValidasiException::satu('Jadwal pengajian rutin tidak ditemukan.');
        }

        $statusLama = (string) $lama['status'];
        if ($statusLama === $statusBaru) {
            return;
        }

        if ($statusBaru === 'draft' && Event::sudahAdaPresensiAtauIzin($id)) {
            throw ValidasiException::satu('Event yang sudah memiliki presensi atau izin tidak dapat dikembalikan ke draft.');
        }

        Database::transaction(function () use ($id, $statusLama, $statusBaru, $lama, $principal, $request): void {
            Event::ubahStatus($id, $statusBaru);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'event',
                'update_status',
                'events',
                $id,
                ['status' => $statusLama],
                ['status' => $statusBaru],
                'Ubah status pengajian rutin ' . $lama['judul'] . ' menjadi ' . $statusBaru,
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: array<string, mixed>, 1: array<int, int>}
     */
    private function validasi(array $input): array
    {
        $errors = [];

        $judul = trim((string) ($input['judul'] ?? ''));
        if ($judul === '') {
            $errors['judul'] = 'Judul pengajian wajib diisi.';
        } elseif (mb_strlen($judul) > 150) {
            $errors['judul'] = 'Judul maksimal 150 karakter.';
        }

        $mulaiDt = $this->parseDateTime((string) ($input['mulai_at'] ?? ''));
        if ($mulaiDt === null) {
            $errors['mulai_at'] = 'Waktu mulai wajib diisi dengan format tanggal dan jam yang valid.';
        }

        $selesaiDt = $this->parseDateTime((string) ($input['selesai_at'] ?? ''));
        if ($selesaiDt === null) {
            $errors['selesai_at'] = 'Waktu selesai wajib diisi dengan format tanggal dan jam yang valid.';
        } elseif ($mulaiDt !== null && $selesaiDt <= $mulaiDt) {
            $errors['selesai_at'] = 'Waktu selesai harus setelah waktu mulai.';
        }

        $lokasi = trim((string) ($input['lokasi'] ?? ''));
        if (mb_strlen($lokasi) > 150) {
            $errors['lokasi'] = 'Lokasi maksimal 150 karakter.';
        }

        $deskripsi = trim((string) ($input['deskripsi'] ?? ''));

        $target = (string) ($input['target'] ?? 'semua');
        if (!in_array($target, ['semua', 'kelompok_tertentu'], true)) {
            $errors['target'] = 'Target peserta tidak valid.';
        }

        $kelompokIds = [];
        if ($target === 'kelompok_tertentu') {
            $rawIds = $input['kelompok_ids'] ?? [];
            if (!is_array($rawIds)) {
                $rawIds = [];
            }

            $aktifMap = [];
            foreach (Kelompok::semua(null, true) as $k) {
                $aktifMap[(int) $k['id']] = true;
            }

            foreach ($rawIds as $rawId) {
                $kid = (int) $rawId;
                if ($kid > 0 && isset($aktifMap[$kid])) {
                    $kelompokIds[] = $kid;
                }
            }
            $kelompokIds = array_values(array_unique($kelompokIds));

            if ($kelompokIds === []) {
                $errors['kelompok_ids'] = 'Pilih minimal satu kelompok aktif untuk target tertentu.';
            }
        }

        if ($errors !== []) {
            throw new ValidasiException($errors);
        }

        return [[
            'judul' => $judul,
            'deskripsi' => $deskripsi,
            'mulai_at' => $mulaiDt?->format('Y-m-d H:i:s'),
            'selesai_at' => $selesaiDt?->format('Y-m-d H:i:s'),
            'lokasi' => $lokasi,
            'target' => $target,
        ], $kelompokIds];
    }

    private function parseDateTime(string $value): ?DateTimeImmutable
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $tz = new DateTimeZone('Asia/Jakarta');
        foreach (['Y-m-d\TH:i', 'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s'] as $format) {
            $dt = DateTimeImmutable::createFromFormat($format, $value, $tz);
            if ($dt instanceof DateTimeImmutable) {
                $errs = DateTimeImmutable::getLastErrors();
                if ($errs === false || ($errs['warning_count'] === 0 && $errs['error_count'] === 0)) {
                    return $dt;
                }
            }
        }

        return null;
    }
}
