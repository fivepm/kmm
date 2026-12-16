<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Aturan foto peserta: wajib berrasio 3:4 (potret), standar 600x800 px,
 * sumber minimal 300x400 px, maksimal 2 MB, JPG/PNG/WebP.
 */
final class FotoService
{
    public const LEBAR = 600;
    public const TINGGI = 800;
    public const MIN_LEBAR = 300;
    public const MIN_TINGGI = 400;
    public const TOLERANSI_RASIO = 0.01;

    /**
     * Memeriksa dan menyimpan foto peserta. Mengembalikan path relatif.
     *
     * @param array<string, mixed> $file
     */
    public static function simpan(array $file, string $folder = 'peserta', string $field = 'foto'): string
    {
        $info = UploadGambar::periksa($file, UploadGambar::MAKS_BYTE, $field);

        if ($info['lebar'] < self::MIN_LEBAR || $info['tinggi'] < self::MIN_TINGGI) {
            throw ValidasiException::satu(
                'Gambar sumber minimal ' . self::MIN_LEBAR . 'x' . self::MIN_TINGGI . ' px.',
                $field
            );
        }

        $rasio = $info['lebar'] / max(1, $info['tinggi']);
        if (abs($rasio - (self::LEBAR / self::TINGGI)) > (self::LEBAR / self::TINGGI) * self::TOLERANSI_RASIO) {
            throw ValidasiException::satu('Foto harus berrasio 3:4 (potret). Gunakan alat crop.', $field);
        }

        $sumber = UploadGambar::buka($info['tmp'], $info['mime']);
        $kanvas = UploadGambar::potongIsi($sumber, $info['lebar'], $info['tinggi'], self::LEBAR, self::TINGGI);

        $relatif = trim($folder, '/\\') . '/' . UploadGambar::namaAcak('jpg');
        UploadGambar::simpanJpeg($kanvas, UploadGambar::dasar() . '/' . $relatif);

        imagedestroy($sumber);
        imagedestroy($kanvas);

        return $relatif;
    }

    public static function hapus(?string $relatif): void
    {
        if ($relatif === null || trim($relatif) === '') {
            return;
        }

        UploadGambar::hapus($relatif);
    }

    public static function mimeDariPath(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };
    }
}
