<?php

declare(strict_types=1);

namespace App\Services;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;

/**
 * Pembungkus tunggal pembuatan QR (tanpa CDN/API eksternal).
 * Token mentah hanya dipakai untuk membentuk gambar, tidak pernah disimpan.
 */
final class QrCode
{
    public static function png(string $isi, int $ukuran = 320): string
    {
        $result = (new Builder(
            writer: new PngWriter(),
            validateResult: false,
            data: $isi,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $ukuran,
            margin: 8,
        ))->build();

        return $result->getString();
    }

    public static function dataUri(string $isi, int $ukuran = 320): string
    {
        return 'data:image/png;base64,' . base64_encode(self::png($isi, $ukuran));
    }
}
