<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Setting;
use App\Models\WaOutbox;
use DateTimeImmutable;
use DateTimeZone;

final class WaQueue
{
    /**
     * Memasukkan satu pesan ke antrean wa_outbox dalam transaksi database pemanggil.
     * Mengembalikan ID outbox jika berhasil, atau null bila fitur/template nonaktif,
     * nomor kosong/tidak valid, atau duplikat kejadian.
     */
    public static function tambah(
        string $jenis,
        string $penerimaTipe,
        int $penerimaId,
        ?string $nomorMentah,
        string $pesan,
        ?string $entitas = null,
        ?int $entitasId = null,
        ?string $jadwalKirim = null
    ): ?int {
        if (Setting::get('wa_aktif', '0') !== '1') {
            return null;
        }

        if (!self::isTemplateAktif($jenis)) {
            return null;
        }

        try {
            $tujuan = NomorWa::normalisasi($nomorMentah, 'Nomor WhatsApp');
        } catch (ValidasiException) {
            return null;
        }

        if ($tujuan === null) {
            return null;
        }

        $pesanBersih = trim($pesan);
        if ($pesanBersih === '') {
            return null;
        }

        $nowStr = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');

        return WaOutbox::insert([
            'jenis' => $jenis,
            'penerima_tipe' => $penerimaTipe,
            'penerima_id' => $penerimaId,
            'tujuan' => $tujuan,
            'pesan' => $pesanBersih,
            'entitas' => $entitas,
            'entitas_id' => $entitasId,
            'status' => 'antri',
            'percobaan' => 0,
            'jadwal_kirim' => $jadwalKirim ?? $nowStr,
            'created_at' => $nowStr,
            'updated_at' => $nowStr,
        ]);
    }

    private static function isTemplateAktif(string $jenis): bool
    {
        $stmt = Database::pdo()->prepare('SELECT aktif FROM wa_template WHERE jenis = ? LIMIT 1');
        $stmt->execute([$jenis]);
        $aktif = $stmt->fetchColumn();

        if ($aktif === false) {
            return false;
        }

        return (int) $aktif === 1;
    }
}
