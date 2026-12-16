<?php

declare(strict_types=1);

namespace App\Services;

use GdImage;

/**
 * Utilitas unggah dan pemrosesan gambar. Semua berkas disimpan di
 * storage/uploads (tidak publik) dan disajikan lewat controller berizin.
 */
final class UploadGambar
{
    public const MAKS_BYTE = 2097152;

    /** @var array<string, string> mime => ekstensi */
    public const MIME = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * Memeriksa unggahan gambar dan mengembalikan metadata sumber.
     *
     * @param array<string, mixed> $file
     * @return array{tmp: string, mime: string, ekstensi: string, lebar: int, tinggi: int}
     */
    public static function periksa(array $file, int $maksByte = self::MAKS_BYTE, string $field = 'foto'): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($error !== UPLOAD_ERR_OK) {
            $pesan = match ($error) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran gambar terlalu besar.',
                UPLOAD_ERR_NO_FILE => 'Pilih gambar terlebih dahulu.',
                default => 'Gambar gagal diunggah. Coba lagi.',
            };
            throw ValidasiException::satu($pesan, $field);
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);

        if ($tmp === '' || !is_file($tmp)) {
            throw ValidasiException::satu('Berkas gambar tidak ditemukan.', $field);
        }

        if ($size <= 0) {
            throw ValidasiException::satu('Berkas gambar kosong.', $field);
        }

        if ($size > $maksByte) {
            throw ValidasiException::satu(
                'Ukuran gambar maksimal ' . round($maksByte / 1048576, 1) . ' MB.',
                $field
            );
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp);

        if (!isset(self::MIME[$mime])) {
            throw ValidasiException::satu('Format gambar harus JPG, PNG, atau WebP.', $field);
        }

        $info = @getimagesize($tmp);
        if ($info === false) {
            throw ValidasiException::satu('Berkas yang diunggah bukan gambar yang valid.', $field);
        }

        return [
            'tmp' => $tmp,
            'mime' => $mime,
            'ekstensi' => self::MIME[$mime],
            'lebar' => (int) $info[0],
            'tinggi' => (int) $info[1],
        ];
    }

    public static function buka(string $tmp, string $mime): GdImage
    {
        $gambar = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($tmp),
            'image/png' => @imagecreatefrompng($tmp),
            'image/webp' => @imagecreatefromwebp($tmp),
            default => false,
        };

        if (!$gambar instanceof GdImage) {
            throw ValidasiException::satu('Gambar tidak dapat diproses oleh server.');
        }

        return $gambar;
    }

    /**
     * Memotong bagian tengah gambar agar tepat mengisi kanvas target.
     */
    public static function potongIsi(GdImage $sumber, int $lebarSumber, int $tinggiSumber, int $lebarTarget, int $tinggiTarget): GdImage
    {
        $kanvas = imagecreatetruecolor($lebarTarget, $tinggiTarget);
        $putih = imagecolorallocate($kanvas, 255, 255, 255);
        imagefilledrectangle($kanvas, 0, 0, $lebarTarget, $tinggiTarget, $putih);

        $rasioSumber = $lebarSumber / max(1, $tinggiSumber);
        $rasioTarget = $lebarTarget / max(1, $tinggiTarget);

        if ($rasioSumber > $rasioTarget) {
            $potongTinggi = $tinggiSumber;
            $potongLebar = (int) round($tinggiSumber * $rasioTarget);
        } else {
            $potongLebar = $lebarSumber;
            $potongTinggi = (int) round($lebarSumber / $rasioTarget);
        }

        $potongLebar = max(1, min($lebarSumber, $potongLebar));
        $potongTinggi = max(1, min($tinggiSumber, $potongTinggi));
        $offsetX = (int) floor(($lebarSumber - $potongLebar) / 2);
        $offsetY = (int) floor(($tinggiSumber - $potongTinggi) / 2);

        imagecopyresampled(
            $kanvas,
            $sumber,
            0,
            0,
            $offsetX,
            $offsetY,
            $lebarTarget,
            $tinggiTarget,
            $potongLebar,
            $potongTinggi
        );

        return $kanvas;
    }

    /**
     * Memperkecil gambar agar sisi terpanjang tidak melebihi batas, tanpa distorsi.
     */
    public static function ubahUkuranMaks(GdImage $sumber, int $lebarSumber, int $tinggiSumber, int $maks): GdImage
    {
        $skala = min(1.0, $maks / max(1, $lebarSumber), $maks / max(1, $tinggiSumber));
        $lebar = max(1, (int) round($lebarSumber * $skala));
        $tinggi = max(1, (int) round($tinggiSumber * $skala));

        $kanvas = imagecreatetruecolor($lebar, $tinggi);
        imagealphablending($kanvas, false);
        imagesavealpha($kanvas, true);
        $transparan = imagecolorallocatealpha($kanvas, 255, 255, 255, 127);
        imagefilledrectangle($kanvas, 0, 0, $lebar, $tinggi, $transparan);

        imagecopyresampled($kanvas, $sumber, 0, 0, 0, 0, $lebar, $tinggi, $lebarSumber, $tinggiSumber);

        return $kanvas;
    }

    public static function simpanJpeg(GdImage $gambar, string $tujuan, int $kualitas = 85): void    {
        self::pastikanFolder(dirname($tujuan));

        if (!imagejpeg($gambar, $tujuan, $kualitas)) {
            throw ValidasiException::satu('Gambar gagal disimpan.');
        }
    }

    public static function simpanPng(GdImage $gambar, string $tujuan): void
    {
        self::pastikanFolder(dirname($tujuan));

        if (!imagepng($gambar, $tujuan, 6)) {
            throw ValidasiException::satu('Gambar gagal disimpan.');
        }
    }

    public static function dasar(): string
    {
        return dirname(__DIR__, 2) . '/storage/uploads';
    }

    public static function folder(string $sub): string
    {
        $folder = self::dasar() . '/' . trim($sub, '/\\');
        self::pastikanFolder($folder);

        return $folder;
    }

    public static function namaAcak(string $ekstensi): string
    {
        return date('Ymd') . '-' . bin2hex(random_bytes(8)) . '.' . strtolower(ltrim($ekstensi, '.'));
    }

    /**
     * Path relatif yang aman disimpan di database (mis. peserta/2026-abc.jpg).
     */
    public static function pathAman(?string $relatif): ?string
    {
        $relatif = trim((string) $relatif);

        if ($relatif === '' || str_contains($relatif, '..') || str_contains($relatif, "\0")) {
            return null;
        }

        $absolut = self::dasar() . '/' . ltrim($relatif, '/\\');
        $nyata = realpath($absolut);
        $dasar = realpath(self::dasar());

        if ($nyata === false || $dasar === false || !str_starts_with($nyata, $dasar . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $nyata;
    }

    public static function hapus(?string $relatif): void
    {
        $path = self::pathAman($relatif);
        if ($path !== null && is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Memindahkan berkas antar folder storage. Mengembalikan path relatif baru.
     */
    public static function pindahkan(string $relatif, string $folderBaru, string $ekstensi = 'jpg'): string
    {
        $sumber = self::pathAman($relatif);
        if ($sumber === null) {
            throw ValidasiException::satu('Berkas gambar lama tidak ditemukan.');
        }

        $relatifBaru = trim($folderBaru, '/\\') . '/' . self::namaAcak($ekstensi);
        $tujuan = self::dasar() . '/' . $relatifBaru;

        if (!@rename($sumber, $tujuan)) {
            if (!@copy($sumber, $tujuan)) {
                throw ValidasiException::satu('Berkas gambar gagal dipindahkan.');
            }
            @unlink($sumber);
        }

        return $relatifBaru;
    }

    private static function pastikanFolder(string $folder): void
    {
        if (!is_dir($folder) && !@mkdir($folder, 0775, true) && !is_dir($folder)) {
            throw ValidasiException::satu('Folder penyimpanan gambar tidak dapat dibuat.');
        }
    }
}
