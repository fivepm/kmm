<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\Setting;

final class PengaturanService
{
    /**
     * @param array<string, mixed> $principal
     */
    public function simpanNama(string $nama, array $principal, Request $request): void
    {
        $nama = trim($nama);

        if ($nama === '') {
            throw ValidasiException::satu('Nama web wajib diisi.', 'nama_web');
        }

        if (mb_strlen($nama) > 100) {
            throw ValidasiException::satu('Nama web maksimal 100 karakter.', 'nama_web');
        }

        $lama = Setting::get('nama_web');

        Database::transaction(function () use ($nama, $lama, $principal, $request): void {
            Setting::simpan('nama_web', $nama, (int) $principal['id']);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'pengaturan',
                'update',
                'settings',
                null,
                ['nama_web' => $lama],
                ['nama_web' => $nama],
                'Ubah nama web',
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /**
     * @param array<string, mixed> $file
     * @param array<string, mixed> $principal
     */
    public function simpanLogo(array $file, array $principal, Request $request): void
    {
        $info = UploadGambar::periksa($file, UploadGambar::MAKS_BYTE, 'logo');

        if ($info['lebar'] < 32 || $info['tinggi'] < 32) {
            throw ValidasiException::satu('Logo minimal 32x32 px.', 'logo');
        }

        $sumber = UploadGambar::buka($info['tmp'], $info['mime']);
        $kanvas = UploadGambar::ubahUkuranMaks($sumber, $info['lebar'], $info['tinggi'], 512);
        $relatif = 'logo/' . UploadGambar::namaAcak('png');
        UploadGambar::simpanPng($kanvas, UploadGambar::dasar() . '/' . $relatif);

        imagedestroy($sumber);
        imagedestroy($kanvas);

        $lama = Setting::get('logo_path');

        try {
            Database::transaction(function () use ($relatif, $lama, $principal, $request): void {
                Setting::simpan('logo_path', $relatif, (int) $principal['id']);

                AuditLog::catat(
                    'user',
                    (int) $principal['id'],
                    'pengaturan',
                    'update',
                    'settings',
                    null,
                    ['logo_path' => $lama],
                    ['logo_path' => $relatif],
                    'Ubah logo web',
                    $request->ip(),
                    $request->userAgent()
                );
            });
        } catch (\Throwable $exception) {
            UploadGambar::hapus($relatif);
            throw $exception;
        }

        if ($lama !== null) {
            UploadGambar::hapus($lama);
        }
    }

    /**
     * QRIS disimpan apa adanya agar tetap mudah dipindai (tanpa kompresi ulang).
     *
     * @param array<string, mixed> $file
     * @param array<string, mixed> $principal
     */
    public function simpanQris(array $file, array $principal, Request $request): void
    {
        $info = UploadGambar::periksa($file, UploadGambar::MAKS_BYTE, 'qris');

        if ($info['lebar'] < 200 || $info['tinggi'] < 200) {
            throw ValidasiException::satu('Gambar QRIS minimal 200x200 px.', 'qris');
        }

        $relatif = 'qris/' . UploadGambar::namaAcak($info['ekstensi']);
        $tujuan = UploadGambar::dasar() . '/' . $relatif;
        UploadGambar::folder('qris');

        if (!@copy($info['tmp'], $tujuan)) {
            throw ValidasiException::satu('Gambar QRIS gagal disimpan.', 'qris');
        }

        $lama = Setting::get('qris_path');

        try {
            Database::transaction(function () use ($relatif, $lama, $principal, $request): void {
                Setting::simpan('qris_path', $relatif, (int) $principal['id']);

                AuditLog::catat(
                    'user',
                    (int) $principal['id'],
                    'pengaturan',
                    'update',
                    'settings',
                    null,
                    ['qris_path' => $lama],
                    ['qris_path' => $relatif],
                    'Ubah gambar QRIS',
                    $request->ip(),
                    $request->userAgent()
                );
            });
        } catch (\Throwable $exception) {
            UploadGambar::hapus($relatif);
            throw $exception;
        }

        if ($lama !== null) {
            UploadGambar::hapus($lama);
        }
    }

    /** @param array<string, mixed> $principal */
    public function simpanIngatPerangkat(int $pesertaHari, int $userHari, array $principal, Request $request): void
    {
        $errors = [];
        if ($pesertaHari < 1 || $pesertaHari > 365) {
            $errors['ingat_perangkat_peserta_hari'] = 'Masa berlaku peserta harus antara 1 sampai 365 hari.';
        }
        if ($userHari < 1 || $userHari > 365) {
            $errors['ingat_perangkat_user_hari'] = 'Masa berlaku non-peserta harus antara 1 sampai 365 hari.';
        }
        if ($errors !== []) {
            throw new ValidasiException($errors);
        }

        $lamaPeserta = Setting::get('ingat_perangkat_peserta_hari', '90');
        $lamaUser = Setting::get('ingat_perangkat_user_hari', '30');

        Database::transaction(function () use ($pesertaHari, $userHari, $lamaPeserta, $lamaUser, $principal, $request): void {
            Setting::simpan('ingat_perangkat_peserta_hari', (string) $pesertaHari, (int) $principal['id']);
            Setting::simpan('ingat_perangkat_user_hari', (string) $userHari, (int) $principal['id']);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'pengaturan',
                'update',
                'settings',
                null,
                [
                    'ingat_perangkat_peserta_hari' => $lamaPeserta,
                    'ingat_perangkat_user_hari' => $lamaUser,
                ],
                [
                    'ingat_perangkat_peserta_hari' => (string) $pesertaHari,
                    'ingat_perangkat_user_hari' => (string) $userHari,
                ],
                'Ubah masa berlaku ingat perangkat',
                $request->ip(),
                $request->userAgent()
            );
        });
    }
}
