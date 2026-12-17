<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\KasTransaksi;
use App\Services\Access;
use App\Services\KasService;
use App\Services\UploadBerkas;
use App\Services\ValidasiException;

final class KasController extends BaseController
{
    private KasService $service;

    public function __construct()
    {
        $this->service = new KasService();
    }

    public function index(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $desaId = (int) ($principal['desa_id'] ?? 1);
        $filters = $this->filters($request);
        $page = max(1, (int) $request->queryParam('page', 1));

        $saldo = KasTransaksi::saldoRingkas($desaId);
        $rekap = KasTransaksi::rekapPeriodik($desaId, $filters);
        $daftar = KasTransaksi::paginate($desaId, $filters, $page, 20);

        return $this->render($request, 'kas/index', [
            'pageTitle' => 'Kas KMM Desa',
            'saldo' => $saldo,
            'rekap' => $rekap,
            'daftar' => $daftar,
            'filters' => $filters,
            'canWrite' => Access::canPrincipal($principal, 'kas_desa', 'C'),
        ]);
    }

    public function formTambah(Request $request): Response
    {
        $this->requirePrincipal();

        return $this->render($request, 'kas/form', [
            'pageTitle' => 'Tambah Transaksi Kas',
            'mode' => 'create',
            'item' => [
                'tanggal' => date('Y-m-d'),
                'jenis' => 'masuk',
                'bentuk' => 'cash',
                'kategori' => '',
                'nominal' => '',
                'keterangan' => '',
                'bukti_path' => null,
            ],
            'errors' => [],
        ]);
    }

    public function simpan(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $input = $request->allBody();
        $file = $_FILES['bukti'] ?? null;

        try {
            $this->service->simpan($input, is_array($file) ? $file : null, $principal, $request);
            Flash::add('success', 'Transaksi kas berhasil disimpan.');
            return Response::redirect('/kas');
        } catch (ValidasiException $e) {
            return $this->render($request, 'kas/form', [
                'pageTitle' => 'Tambah Transaksi Kas',
                'mode' => 'create',
                'item' => $input,
                'errors' => $e->errors(),
            ]);
        }
    }

    public function formEdit(Request $request): Response
    {
        $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $item = $id > 0 ? KasTransaksi::findById($id) : null;

        if ($item === null) {
            return $this->notFound($request, 'Transaksi kas tidak ditemukan.');
        }

        return $this->render($request, 'kas/form', [
            'pageTitle' => 'Ubah Transaksi Kas',
            'mode' => 'edit',
            'item' => $item,
            'errors' => [],
        ]);
    }

    public function perbarui(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $lama = $id > 0 ? KasTransaksi::findById($id) : null;

        if ($lama === null) {
            return $this->notFound($request, 'Transaksi kas tidak ditemukan.');
        }

        $input = $request->allBody();
        $file = $_FILES['bukti'] ?? null;

        try {
            $this->service->perbarui($id, $input, is_array($file) ? $file : null, $principal, $request);
            Flash::add('success', 'Transaksi kas berhasil diperbarui.');
            return Response::redirect('/kas');
        } catch (ValidasiException $e) {
            return $this->render($request, 'kas/form', [
                'pageTitle' => 'Ubah Transaksi Kas',
                'mode' => 'edit',
                'item' => array_merge($lama, $input, ['id' => $id]),
                'errors' => $e->errors(),
            ]);
        }
    }

    public function hapus(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');

        try {
            $this->service->hapus($id, $principal, $request);
            Flash::add('success', 'Transaksi kas berhasil dihapus.');
        } catch (ValidasiException $e) {
            Flash::add('error', $e->getMessage());
        }

        return Response::redirect('/kas');
    }

    public function bukti(Request $request): Response
    {
        $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $item = $id > 0 ? KasTransaksi::findById($id) : null;

        if ($item === null || empty($item['bukti_path'])) {
            return $this->notFound($request, 'Bukti transaksi tidak ditemukan.');
        }

        $abs = UploadBerkas::pathAman((string) $item['bukti_path']);
        if ($abs === null || !is_file($abs)) {
            return $this->notFound($request, 'Berkas bukti tidak tersedia.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) ($finfo->file($abs) ?: 'application/octet-stream');

        return Response::file(
            (string) file_get_contents($abs),
            $mime,
            200,
            [
                'Cache-Control' => 'private, no-store',
                'Content-Disposition' => 'inline; filename="bukti-kas-' . $id . '.' . pathinfo($abs, PATHINFO_EXTENSION) . '"',
            ]
        );
    }

    public function eksporCsv(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $desaId = (int) ($principal['desa_id'] ?? 1);
        $filters = $this->filters($request);

        $csv = $this->service->eksporCsv($desaId, $filters, $principal, $request);

        return Response::file(
            $csv,
            'text/csv; charset=UTF-8',
            200,
            [
                'Content-Disposition' => 'attachment; filename="laporan-kas-desa-' . date('Ymd-His') . '.csv"',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }

    /**
     * @return array<string, string>
     */
    private function filters(Request $request): array
    {
        $periode = (string) $request->queryParam('periode', 'bulanan');
        if (!in_array($periode, ['harian', 'bulanan', 'rentang', 'semua'], true)) {
            $periode = 'bulanan';
        }

        return [
            'periode' => $periode,
            'tanggal' => trim((string) $request->queryParam('tanggal', date('Y-m-d'))),
            'bulan' => trim((string) $request->queryParam('bulan', date('Y-m'))),
            'dari' => trim((string) $request->queryParam('dari', '')),
            'sampai' => trim((string) $request->queryParam('sampai', '')),
            'jenis' => trim((string) $request->queryParam('jenis', '')),
            'bentuk' => trim((string) $request->queryParam('bentuk', '')),
            'q' => trim((string) $request->queryParam('q', '')),
        ];
    }
}
