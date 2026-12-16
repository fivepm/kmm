<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Normalisasi nomor WhatsApp Indonesia ke format 62xxxxxxxxxx.
 */
final class NomorWa
{
    /** Minimal 10 digit dan maksimal 15 digit setelah awalan 62. */
    public const POLA = '/^62\d{8,13}$/';

    /**
     * Mengembalikan null bila nomor kosong. Melempar ValidasiException bila
     * nomor terisi tetapi tidak sah.
     */
    public static function normalisasi(?string $nomor, string $label = 'Nomor WhatsApp'): ?string
    {
        $mentah = trim((string) $nomor);

        if ($mentah === '') {
            return null;
        }

        $hanyaAngka = preg_replace('/[^0-9+]/', '', $mentah) ?? '';
        $angka = str_replace('+', '', $hanyaAngka);

        if (str_starts_with($angka, '620')) {
            $angka = '62' . substr($angka, 3);
        } elseif (str_starts_with($angka, '0')) {
            $angka = '62' . substr($angka, 1);
        } elseif (str_starts_with($angka, '8')) {
            $angka = '62' . $angka;
        } elseif (str_starts_with($angka, '62')) {
            // sudah format 62
        } else {
            throw ValidasiException::satu($label . ' tidak valid. Gunakan nomor Indonesia, mis. 0812xxxxxxx.');
        }

        if (preg_match(self::POLA, $angka) !== 1) {
            throw ValidasiException::satu($label . ' tidak valid. Panjang nomor harus 10–15 digit.');
        }

        return $angka;
    }

    public static function tampil(?string $nomor): string
    {
        $nomor = (string) $nomor;

        if (str_starts_with($nomor, '62')) {
            return '0' . substr($nomor, 2);
        }

        return $nomor;
    }
}
