<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\ValidasiException;
use App\Services\WaTemplateDefaults;
use DateTimeImmutable;
use DateTimeZone;

final class WaTemplate
{
    private const BULAN_ID = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    /** @return array<int, array<string, mixed>> */
    public static function all(): array
    {
        $rows = Database::pdo()->query('SELECT * FROM wa_template ORDER BY id ASC')->fetchAll();

        return $rows;
    }

    /** @return array<string, mixed>|null */
    public static function findByJenis(string $jenis): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM wa_template WHERE jenis = ? LIMIT 1');
        $stmt->execute([$jenis]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param array<int, string> $penerima
     */
    public static function updateByJenis(
        string $jenis,
        string $isi,
        array $penerima,
        int $aktif,
        ?int $hariSebelum,
        ?int $updatedBy,
        string $nowStr
    ): void {
        $stmt = Database::pdo()->prepare(
            'UPDATE wa_template
             SET isi = ?, penerima = ?, aktif = ?, hari_sebelum = ?, updated_by = ?, updated_at = ?
             WHERE jenis = ?'
        );
        $stmt->execute([
            $isi,
            implode(',', $penerima),
            $aktif,
            $hariSebelum,
            $updatedBy,
            $nowStr,
            $jenis,
        ]);
    }

    /**
     * Merender isi template dari database (atau default jika belum ada/diberikan)
     * menggunakan placeholder yang sah untuk jenis tersebut.
     *
     * @param array<string, mixed> $data
     */
    public static function render(string $jenis, array $data, ?string $customIsi = null): string
    {
        $def = WaTemplateDefaults::get($jenis);
        if ($def === null) {
            throw ValidasiException::satu('Jenis template WhatsApp tidak dikenal.');
        }

        if ($customIsi !== null) {
            $templateText = $customIsi;
        } else {
            $row = self::findByJenis($jenis);
            $templateText = is_array($row) ? (string) $row['isi'] : $def['isi'];
        }

        $allowed = WaTemplateDefaults::placeholders($jenis);
        $namaWeb = trim((string) ($data['nama_web'] ?? ''));
        if ($namaWeb === '') {
            $namaWeb = (string) Setting::get('nama_web', 'KMM');
        }

        $replacements = [];
        foreach ($allowed as $key) {
            $raw = $data[$key] ?? '';
            $replacements['{' . $key . '}'] = self::formatValue($key, $raw, $namaWeb);
        }

        return strtr($templateText, $replacements);
    }

    public static function formatTanggalIndonesia(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '-';
        }

        try {
            $dt = new DateTimeImmutable($trimmed, new DateTimeZone('Asia/Jakarta'));
        } catch (\Throwable) {
            return $trimmed;
        }

        $bulan = self::BULAN_ID[(int) $dt->format('n')] ?? $dt->format('m');
        $tanggal = $dt->format('j') . ' ' . $bulan . ' ' . $dt->format('Y');

        if ($dt->format('H:i:s') !== '00:00:00' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
            return $tanggal . ', ' . $dt->format('H:i') . ' WIB';
        }

        return $tanggal;
    }

    private static function formatValue(string $key, mixed $raw, string $namaWeb): string
    {
        return match ($key) {
            'nama_web' => $namaWeb,
            'tanggal_event', 'deadline_form' => self::formatTanggalIndonesia((string) $raw),
            'nominal' => 'Rp ' . number_format((int) $raw, 0, ',', '.'),
            'metode' => match (strtolower(trim((string) $raw))) {
                'tunai', 'cash' => 'Tunai',
                'qris', 'saldo' => 'QRIS',
                default => (string) $raw,
            },
            'tujuan_shodaqoh' => (trim((string) $raw) === '' || strtolower(trim((string) $raw)) === 'kas')
                ? 'Kas KMM Desa'
                : (string) $raw,
            'jenis_event' => match (strtolower(trim((string) $raw))) {
                'rutin' => 'Pengajian Rutin',
                'besar' => 'Event Besar',
                default => (string) $raw,
            },
            'lokasi' => trim((string) $raw) !== '' ? trim((string) $raw) : '-',
            default => (string) $raw,
        };
    }
}
