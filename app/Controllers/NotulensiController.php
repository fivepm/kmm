<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\Notulensi;
use App\Models\NotulensiLampiran;
use App\Services\Access;
use App\Services\NotulensiPdfService;
use App\Services\NotulensiService;
use App\Services\UploadBerkas;
use App\Services\ValidasiException;

final class NotulensiController extends BaseController
{
    private NotulensiService $service;
    private NotulensiPdfService $pdfService;

    public function __construct()
    {
        $this->service = new NotulensiService();
        $this->pdfService = new NotulensiPdfService();
    }

    public function index(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $desaId = (int) ($principal['desa_id'] ?? 1);
        $filters = [
            'q' => trim((string) $request->queryParam('q', '')),
            'dari' => trim((string) $request->queryParam('dari', '')),
            'sampai' => trim((string) $request->queryParam('sampai', '')),
        ];
        $page = max(1, (int) $request->queryParam('page', 1));
        $daftar = Notulensi::paginate($desaId, $filters, $page, 15);

        return $this->render($request, 'notulensi/index', [
            'pageTitle' => 'Notulensi Musyawarah',
            'daftar' => $daftar,
            'filters' => $filters,
            'canWrite' => Access::canPrincipal($principal, 'notulensi', 'C'),
        ]);
    }

    public function formTambah(Request $request): Response
    {
        $this->requirePrincipal();

        return $this->render($request, 'notulensi/form', [
            'pageTitle' => 'Tambah Notulensi Musyawarah',
            'mode' => 'create',
            'item' => [
                'judul' => '',
                'tanggal' => date('Y-m-d'),
                'tempat' => '',
                'peserta_rapat' => '',
                'agenda' => '',
                'hasil' => '',
            ],
            'daftarHadir' => [],
            'lampiran' => [],
            'errors' => [],
        ]);
    }

    public function simpan(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $input = $request->allBody();
        $files = NotulensiService::normalisasiMultiFiles($_FILES['lampiran'] ?? null);

        try {
            $id = $this->service->simpan($input, $files, $principal, $request);
            Flash::add('success', 'Notulensi musyawarah berhasil disimpan.');
            return Response::redirect('/notulensi/' . $id);
        } catch (ValidasiException $e) {
            return $this->render($request, 'notulensi/form', [
                'pageTitle' => 'Tambah Notulensi Musyawarah',
                'mode' => 'create',
                'item' => $input,
                'daftarHadir' => $this->rebuildHadirFromInput($input),
                'lampiran' => [],
                'errors' => $e->errors(),
            ]);
        }
    }

    public function detail(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $item = $id > 0 ? Notulensi::findById($id) : null;

        if ($item === null) {
            return $this->notFound($request, 'Notulensi tidak ditemukan.');
        }

        return $this->render($request, 'notulensi/detail', [
            'pageTitle' => 'Detail Notulensi: ' . $item['judul'],
            'item' => $item,
            'daftarHadir' => Notulensi::daftarHadir($id),
            'lampiran' => NotulensiLampiran::findByNotulensiId($id),
            'canWrite' => Access::canPrincipal($principal, 'notulensi', 'U'),
        ]);
    }

    public function formEdit(Request $request): Response
    {
        $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $item = $id > 0 ? Notulensi::findById($id) : null;

        if ($item === null) {
            return $this->notFound($request, 'Notulensi tidak ditemukan.');
        }

        return $this->render($request, 'notulensi/form', [
            'pageTitle' => 'Ubah Notulensi Musyawarah',
            'mode' => 'edit',
            'item' => $item,
            'daftarHadir' => Notulensi::daftarHadir($id),
            'lampiran' => NotulensiLampiran::findByNotulensiId($id),
            'errors' => [],
        ]);
    }

    public function perbarui(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $lama = $id > 0 ? Notulensi::findById($id) : null;

        if ($lama === null) {
            return $this->notFound($request, 'Notulensi tidak ditemukan.');
        }

        $input = $request->allBody();
        $files = NotulensiService::normalisasiMultiFiles($_FILES['lampiran'] ?? null);

        try {
            $this->service->perbarui($id, $input, $files, $principal, $request);
            Flash::add('success', 'Notulensi musyawarah berhasil diperbarui.');
            return Response::redirect('/notulensi/' . $id);
        } catch (ValidasiException $e) {
            return $this->render($request, 'notulensi/form', [
                'pageTitle' => 'Ubah Notulensi Musyawarah',
                'mode' => 'edit',
                'item' => array_merge($lama, $input, ['id' => $id]),
                'daftarHadir' => $this->rebuildHadirFromInput($input),
                'lampiran' => NotulensiLampiran::findByNotulensiId($id),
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
            Flash::add('success', 'Notulensi musyawarah berhasil dihapus.');
        } catch (ValidasiException $e) {
            Flash::add('error', $e->getMessage());
        }

        return Response::redirect('/notulensi');
    }

    public function hapusLampiran(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $lampiranId = $this->intParam($request, 'lampiranId');

        try {
            $this->service->hapusLampiran($id, $lampiranId, $principal, $request);
            Flash::add('success', 'Lampiran berhasil dihapus.');
        } catch (ValidasiException $e) {
            Flash::add('error', $e->getMessage());
        }

        return Response::redirect('/notulensi/' . $id . '/edit');
    }

    public function unduhLampiran(Request $request): Response
    {
        $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $lampiranId = $this->intParam($request, 'lampiranId');

        $lampiran = $lampiranId > 0 ? NotulensiLampiran::findById($lampiranId) : null;
        if ($lampiran === null || (int) $lampiran['notulensi_id'] !== $id) {
            return $this->notFound($request, 'Lampiran tidak ditemukan.');
        }

        $abs = UploadBerkas::pathAman((string) $lampiran['path']);
        if ($abs === null || !is_file($abs)) {
            return $this->notFound($request, 'Berkas lampiran tidak tersedia.');
        }

        $namaAman = str_replace(['"', "\r", "\n"], '', (string) $lampiran['nama_asli']);
        return Response::file(
            (string) file_get_contents($abs),
            (string) $lampiran['mime'],
            200,
            [
                'Cache-Control' => 'private, no-store',
                'Content-Disposition' => 'inline; filename="' . $namaAman . '"',
            ]
        );
    }

    public function eksporPdf(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');

        try {
            $pdf = $this->pdfService->buatPdf($id, $principal, $request);
        } catch (ValidasiException $e) {
            return $this->notFound($request, $e->getMessage());
        }

        return Response::file(
            $pdf,
            'application/pdf',
            200,
            [
                'Cache-Control' => 'private, no-store',
                'Content-Disposition' => 'attachment; filename="notulensi-' . $id . '.pdf"',
            ]
        );
    }

    /**
     * @param array<string, mixed> $input
     * @return list<array<string, mixed>>
     */
    private function rebuildHadirFromInput(array $input): array
    {
        $names = is_array($input['hadir_nama'] ?? null) ? $input['hadir_nama'] : [];
        $jabatans = is_array($input['hadir_jabatan'] ?? null) ? $input['hadir_jabatan'] : [];
        $statuses = is_array($input['hadir_status'] ?? null) ? $input['hadir_status'] : [];
        $kets = is_array($input['hadir_keterangan'] ?? null) ? $input['hadir_keterangan'] : [];

        $rows = [];
        foreach ($names as $idx => $nama) {
            $rows[] = [
                'nama' => (string) $nama,
                'jabatan' => (string) ($jabatans[$idx] ?? ''),
                'status' => (string) ($statuses[$idx] ?? 'hadir'),
                'keterangan' => (string) ($kets[$idx] ?? ''),
            ];
        }
        return $rows;
    }
}
