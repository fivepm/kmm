<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\Kelompok;

final class KelompokService
{
    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     */
    public function buat(array $input, array $principal, Request $request): int
    {
        $data = $this->validasi($input);
        $data['desa_id'] = (int) ($principal['desa_id'] ?? 0);
        $data['aktif'] = 1;

        return Database::transaction(function () use ($data, $principal, $request): int {
            $id = Kelompok::buat($data);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'kelompok',
                'create',
                'kelompok',
                $id,
                null,
                $data,
                'Tambah kelompok ' . $data['nama'],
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
        $lama = Kelompok::findById($id);
        if ($lama === null) {
            throw ValidasiException::satu('Kelompok tidak ditemukan.');
        }

        $data = $this->validasi($input, $id);
        $data['aktif'] = $this->bacaAktif($input);

        if ((int) $lama['aktif'] === 1 && $data['aktif'] === 0 && Kelompok::jumlahPesertaAktif($id) > 0) {
            throw ValidasiException::satu(
                'Kelompok masih memiliki peserta aktif. Pindahkan atau nonaktifkan pesertanya terlebih dahulu.',
                'aktif'
            );
        }

        $untukAudit = [
            'nama' => $data['nama'],
            'kode' => $data['kode'],
            'aktif' => $data['aktif'],
        ];

        Database::transaction(function () use ($id, $data, $lama, $untukAudit, $principal, $request): void {
            Kelompok::ubah($id, $data);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'kelompok',
                'update',
                'kelompok',
                $id,
                [
                    'nama' => $lama['nama'],
                    'kode' => $lama['kode'],
                    'aktif' => (int) $lama['aktif'],
                ],
                $untukAudit,
                'Ubah kelompok ' . $data['nama'],
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /**
     * @param array<string, mixed> $principal
     */
    public function aturAktif(int $id, bool $aktif, array $principal, Request $request): void
    {
        $lama = Kelompok::findById($id);
        if ($lama === null) {
            throw ValidasiException::satu('Kelompok tidak ditemukan.');
        }

        if (!$aktif && Kelompok::jumlahPesertaAktif($id) > 0) {
            throw ValidasiException::satu(
                'Kelompok masih memiliki peserta aktif. Pindahkan atau nonaktifkan pesertanya terlebih dahulu.'
            );
        }

        Database::transaction(function () use ($id, $aktif, $lama, $principal, $request): void {
            Kelompok::ubah($id, [
                'nama' => (string) $lama['nama'],
                'kode' => (string) $lama['kode'],
                'aktif' => $aktif ? 1 : 0,
            ]);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'kelompok',
                'update',
                'kelompok',
                $id,
                ['aktif' => (int) $lama['aktif']],
                ['aktif' => $aktif ? 1 : 0],
                $aktif ? 'Aktifkan kelompok ' . $lama['nama'] : 'Nonaktifkan kelompok ' . $lama['nama'],
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array{nama: string, kode: string}
     */
    private function validasi(array $input, ?int $kecualiId = null): array
    {
        $errors = [];

        $nama = trim((string) ($input['nama'] ?? ''));
        if ($nama === '') {
            $errors['nama'] = 'Nama kelompok wajib diisi.';
        } elseif (mb_strlen($nama) > 100) {
            $errors['nama'] = 'Nama kelompok maksimal 100 karakter.';
        }

        $kode = strtoupper(trim((string) ($input['kode'] ?? '')));
        if ($kode === '') {
            $errors['kode'] = 'Kode kelompok wajib diisi.';
        } elseif (preg_match('/^[A-Z0-9-]{2,20}$/', $kode) !== 1) {
            $errors['kode'] = 'Kode hanya boleh huruf, angka, dan tanda hubung (2–20 karakter).';
        } elseif (Kelompok::kodeDipakai($kode, $kecualiId)) {
            $errors['kode'] = 'Kode kelompok sudah dipakai.';
        }

        if ($errors !== []) {
            throw new ValidasiException($errors);
        }

        return ['nama' => $nama, 'kode' => $kode];
    }

    /** @param array<string, mixed> $input */
    private function bacaAktif(array $input): int
    {
        return isset($input['aktif']) && (string) $input['aktif'] !== '0' ? 1 : 0;
    }
}
