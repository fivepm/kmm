<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\Notulensi;
use App\Models\Setting;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Menghasilkan PDF resmi Notulensi Musyawarah menggunakan Dompdf
 * lengkap dengan kop surat, daftar hadir peserta musyawarah, dan blok TTD
 * Sekretaris serta Ketua KMM Desa.
 */
final class NotulensiPdfService
{
    /**
     * @param array<string, mixed> $principal
     */
    public function buatPdf(int $notulensiId, array $principal, Request $request): string
    {
        $item = Notulensi::findById($notulensiId);
        if ($item === null) {
            throw ValidasiException::satu('Notulensi tidak ditemukan.');
        }

        $daftarHadir = Notulensi::daftarHadir($notulensiId);
        $desaId = (int) $item['desa_id'];
        $namaWeb = (string) (Setting::get('nama_web') ?: ($item['desa_nama'] ?? 'KMM Desa'));
        $desaNama = (string) ($item['desa_nama'] ?? 'Desa');
        $ketuaNama = Notulensi::namaKetuaDesa($desaId) ?? 'Ketua KMM Desa';
        $sekretarisNama = (string) ($item['created_by_nama'] ?: 'Sekretaris KMM Desa');

        $logoDataUri = $this->logoDataUri();
        $html = $this->renderHtml($item, $daftarHadir, $namaWeb, $desaNama, $ketuaNama, $sekretarisNama, $logoDataUri);

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $pdfBytes = (string) $dompdf->output();

        Database::transaction(function () use ($notulensiId, $item, $principal, $request): void {
            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'notulensi',
                'export_pdf',
                'notulensi',
                $notulensiId,
                null,
                ['judul' => $item['judul'], 'tanggal' => $item['tanggal']],
                'Ekspor PDF notulensi #' . $notulensiId . ': ' . $item['judul'],
                $request->ip(),
                $request->userAgent()
            );
        });

        return $pdfBytes;
    }

    private function logoDataUri(): ?string
    {
        $logoPath = Setting::get('logo_path');
        if ($logoPath === null || $logoPath === '') {
            return null;
        }
        $abs = UploadGambar::pathAman($logoPath);
        if ($abs === null || !is_file($abs)) {
            return null;
        }
        $mime = FotoService::mimeDariPath($abs);
        $raw = file_get_contents($abs);
        if ($raw === false) {
            return null;
        }

        return 'data:' . $mime . ';base64,' . base64_encode($raw);
    }

    /**
     * @param array<string, mixed> $item
     * @param list<array<string, mixed>> $daftarHadir
     */
    private function renderHtml(
        array $item,
        array $daftarHadir,
        string $namaWeb,
        string $desaNama,
        string $ketuaNama,
        string $sekretarisNama,
        ?string $logoDataUri
    ): string {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $logoHtml = $logoDataUri !== null
            ? '<img src="' . $logoDataUri . '" alt="Logo" style="height:64px;width:auto;">'
            : '<div style="height:58px;width:58px;border:1px solid #cbd5e1;text-align:center;line-height:58px;font-size:11px;color:#64748b;">KMM</div>';

        $hadirRowsHtml = '';
        if ($daftarHadir === []) {
            $hadirRowsHtml = '<tr><td colspan="5" style="text-align:center;color:#64748b;">Belum ada data daftar hadir terstruktur.</td></tr>';
        } else {
            $no = 1;
            foreach ($daftarHadir as $row) {
                $statusLabel = match ((string) ($row['status'] ?? 'hadir')) {
                    'izin' => 'Izin',
                    'tidak_hadir' => 'Tidak Hadir',
                    default => 'Hadir',
                };
                $hadirRowsHtml .= '<tr>'
                    . '<td style="text-align:center;">' . ($no++) . '</td>'
                    . '<td>' . $e((string) $row['nama']) . '</td>'
                    . '<td>' . $e((string) ($row['jabatan'] ?? '-')) . '</td>'
                    . '<td style="text-align:center;">' . $e($statusLabel) . '</td>'
                    . '<td>' . $e((string) ($row['keterangan'] ?? '-')) . '</td>'
                    . '</tr>';
            }
        }

        $tanggalFormatted = date('d/m/Y', strtotime((string) $item['tanggal']));
        $pesertaRapat = trim((string) ($item['peserta_rapat'] ?? ''));
        $agenda = trim((string) ($item['agenda'] ?? ''));
        $hasil = trim((string) ($item['hasil'] ?? ''));

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
    body { font-family: "DejaVu Sans", sans-serif; font-size: 11pt; color: #1e293b; line-height: 1.45; margin: 20px 28px; }
    .kop { width: 100%; border-bottom: 3px double #1e293b; padding-bottom: 10px; margin-bottom: 18px; }
    .kop td { vertical-align: middle; }
    .kop-title { font-size: 15pt; font-weight: bold; color: #4c1d95; margin: 0; }
    .kop-sub { font-size: 10pt; color: #475569; margin: 2px 0 0 0; }
    .doc-title { text-align: center; font-size: 13pt; font-weight: bold; text-decoration: underline; margin: 0 0 14px 0; }
    .meta { width: 100%; border-collapse: collapse; margin-bottom: 14px; font-size: 10.5pt; }
    .meta td { padding: 3px 4px; vertical-align: top; }
    .meta td.label { width: 145px; font-weight: bold; color: #334155; }
    .section-title { font-size: 11pt; font-weight: bold; color: #4c1d95; margin: 14px 0 6px 0; border-bottom: 1px solid #e2e8f0; padding-bottom: 3px; }
    .box { background: #f8fafc; border: 1px solid #e2e8f0; padding: 10px 12px; border-radius: 4px; white-space: pre-line; font-size: 10.5pt; }
    table.hadir { width: 100%; border-collapse: collapse; margin-top: 6px; font-size: 10pt; }
    table.hadir th, table.hadir td { border: 1px solid #94a3b8; padding: 5px 7px; }
    table.hadir th { background: #ede9fe; color: #3b0764; font-weight: bold; text-align: left; }
    .ttd { width: 100%; margin-top: 34px; page-break-inside: avoid; }
    .ttd td { width: 50%; text-align: center; vertical-align: top; font-size: 10.5pt; }
    .ttd-space { height: 64px; }
    .ttd-name { font-weight: bold; text-decoration: underline; }
</style>
</head>
<body>
    <table class="kop">
        <tr>
            <td style="width:74px;">{$logoHtml}</td>
            <td style="text-align:center;">
                <p class="kop-title">{$e(strtoupper($namaWeb))}</p>
                <p class="kop-sub">KMM {$e($desaNama)} &mdash; Sekretariat Musyawarah</p>
            </td>
            <td style="width:74px;"></td>
        </tr>
    </table>

    <p class="doc-title">NOTULENSI MUSYAWARAH</p>

    <table class="meta">
        <tr>
            <td class="label">Judul Musyawarah</td>
            <td>: {$e((string) $item['judul'])}</td>
        </tr>
        <tr>
            <td class="label">Tanggal</td>
            <td>: {$e($tanggalFormatted)}</td>
        </tr>
        <tr>
            <td class="label">Tempat</td>
            <td>: {$e((string) ($item['tempat'] ?? '-'))}</td>
        </tr>
        <tr>
            <td class="label">Ringkasan Peserta</td>
            <td>: {$e($pesertaRapat !== '' ? $pesertaRapat : '-')}</td>
        </tr>
    </table>

    <div class="section-title">Agenda Musyawarah</div>
    <div class="box">{$e($agenda !== '' ? $agenda : '-')}</div>

    <div class="section-title">Hasil / Keputusan Musyawarah</div>
    <div class="box">{$e($hasil !== '' ? $hasil : '-')}</div>

    <div class="section-title">Daftar Hadir Peserta Musyawarah</div>
    <table class="hadir">
        <thead>
            <tr>
                <th style="width:32px;text-align:center;">No</th>
                <th>Nama</th>
                <th>Jabatan / Unsur</th>
                <th style="width:90px;text-align:center;">Status</th>
                <th>Keterangan</th>
            </tr>
        </thead>
        <tbody>
            {$hadirRowsHtml}
        </tbody>
    </table>

    <table class="ttd">
        <tr>
            <td>
                Mengetahui,<br>
                Ketua KMM Desa
                <div class="ttd-space"></div>
                <span class="ttd-name">{$e($ketuaNama)}</span>
            </td>
            <td>
                {$e($desaNama)}, {$e($tanggalFormatted)}<br>
                Sekretaris KMM Desa
                <div class="ttd-space"></div>
                <span class="ttd-name">{$e($sekretarisNama)}</span>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
    }
}
