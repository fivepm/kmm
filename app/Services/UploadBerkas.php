<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Utilitas unggah berkas privat (bukti transaksi kas, lampiran notulensi)
 * ke storage/uploads (tidak publik).
 */
final class UploadBerkas
{
    public const MAKS_BYTE = 5242880; // 5 MB

    /** @var array<string, string> */
    public const MIME_BUKTI_KAS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    /** @var array<string, string> */
    public const MIME_DOKUMEN = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.ms-powerpoint' => 'ppt',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        'text/plain' => 'txt',
    ];

    /** @var array<string, string> */
    private const ZIP_OFFICE_EXT = [
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];

    /**
     * @param array<string, mixed> $file
     * @param array<string, string> $allowedMimes
     * @return array{path: string, nama_asli: string, mime: string, ukuran: int}
     */
    public static function simpan(
        array $file,
        string $subDir,
        array $allowedMimes,
        int $maksByte = self::MAKS_BYTE,
        string $field = 'berkas',
        string $pesanTipe = 'Format berkas tidak diizinkan.'
    ): array {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            $pesan = match ($error) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran berkas terlalu besar.',
                UPLOAD_ERR_NO_FILE => 'Pilih berkas terlebih dahulu.',
                default => 'Berkas gagal diunggah. Coba lagi.',
            };
            throw ValidasiException::satu($pesan, $field);
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        if ($tmp === '' || !is_file($tmp) || $size <= 0) {
            throw ValidasiException::satu('Berkas tidak valid atau kosong.', $field);
        }

        if ($size > $maksByte) {
            throw ValidasiException::satu(
                'Ukuran berkas maksimal ' . round($maksByte / 1048576, 1) . ' MB.',
                $field
            );
        }

        $namaAsli = basename(str_replace('\\', '/', (string) ($file['name'] ?? 'berkas')));
        $origExt = strtolower((string) pathinfo($namaAsli, PATHINFO_EXTENSION));

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp);

        // OOXML (.docx/.xlsx/.pptx) terkadang terdeteksi sebagai application/zip oleh libmagic.
        if ($mime === 'application/zip' && isset(self::ZIP_OFFICE_EXT[$origExt])) {
            $mappedMime = self::ZIP_OFFICE_EXT[$origExt];
            if (isset($allowedMimes[$mappedMime])) {
                $mime = $mappedMime;
            }
        }

        if (!isset($allowedMimes[$mime])) {
            throw ValidasiException::satu($pesanTipe, $field);
        }

        $ext = $allowedMimes[$mime];
        $subDirClean = trim(str_replace(['..', '\\'], ['', '/'], $subDir), '/');
        $absDir = dirname(__DIR__, 2) . '/storage/uploads/' . $subDirClean;
        if (!is_dir($absDir)) {
            mkdir($absDir, 0755, true);
        }

        $namaAcak = bin2hex(random_bytes(16)) . '.' . $ext;
        $dest = $absDir . '/' . $namaAcak;

        if (!@move_uploaded_file($tmp, $dest)) {
            if (!@copy($tmp, $dest)) {
                throw ValidasiException::satu('Gagal menyimpan berkas unggahan.', $field);
            }
        }

        return [
            'path' => $subDirClean . '/' . $namaAcak,
            'nama_asli' => mb_substr($namaAsli !== '' ? $namaAsli : ('berkas.' . $ext), 0, 255),
            'mime' => $mime,
            'ukuran' => $size,
        ];
    }

    public static function pathAman(?string $relPath): ?string
    {
        return UploadGambar::pathAman($relPath);
    }

    public static function hapus(?string $relPath): void
    {
        $abs = self::pathAman($relPath);
        if ($abs !== null && is_file($abs)) {
            @unlink($abs);
        }
    }
}
