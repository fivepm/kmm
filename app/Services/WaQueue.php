<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Setting;
use App\Models\WaOutbox;
use App\Models\WaTemplate;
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

    /**
     * Merender template sesuai jenis lalu memasukkan ke antrean untuk seluruh
     * tipe penerima yang dikonfigurasi pada wa_template (peserta, ayah, ibu).
     * Mengembalikan jumlah baris wa_outbox yang berhasil dibuat.
     *
     * @param array<string, mixed> $data
     */
    public static function antreUntukPeserta(
        string $jenis,
        int $pesertaId,
        array $data,
        string $entitas,
        int $entitasId
    ): int {
        if (Setting::get('wa_aktif', '0') !== '1') {
            return 0;
        }

        $tpl = WaTemplate::findByJenis($jenis);
        if ($tpl === null || (int) $tpl['aktif'] !== 1) {
            return 0;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT id, nama, no_wa, nama_ayah, no_wa_ayah, nama_ibu, no_wa_ibu
             FROM peserta
             WHERE id = ?
             LIMIT 1'
        );
        $stmt->execute([$pesertaId]);
        $peserta = $stmt->fetch();
        if ($peserta === false) {
            return 0;
        }

        $renderData = array_merge([
            'nama_peserta' => (string) $peserta['nama'],
            'nama_ayah' => (string) ($peserta['nama_ayah'] ?? ''),
            'nama_ibu' => (string) ($peserta['nama_ibu'] ?? ''),
        ], $data);

        $pesan = WaTemplate::render($jenis, $renderData, (string) $tpl['isi']);
        $penerimaList = array_filter(explode(',', (string) $tpl['penerima']));

        $jumlah = 0;
        foreach ($penerimaList as $tipe) {
            $nomor = match ($tipe) {
                'peserta' => $peserta['no_wa'] ?? null,
                'ayah' => $peserta['no_wa_ayah'] ?? null,
                'ibu' => $peserta['no_wa_ibu'] ?? null,
                default => null,
            };

            $id = self::tambah(
                $jenis,
                $tipe,
                $pesertaId,
                $nomor !== null ? (string) $nomor : null,
                $pesan,
                $entitas,
                $entitasId
            );

            if ($id !== null) {
                $jumlah++;
            }
        }

        return $jumlah;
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
