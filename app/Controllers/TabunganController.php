<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\TabunganPengajuan;
use App\Models\TabunganTransaksi;
use App\Services\Access;
use App\Services\Scope;
use App\Services\TabunganPengajuanService;
use App\Services\TabunganService;
use App\Services\UploadBerkas;
use App\Services\ValidasiException;

final class TabunganController extends BaseController
{
    private TabunganService $service;
    private TabunganPengajuanService $pengajuanService;

    public function __construct()
    {
        $this->service = new TabunganService();
        $this->pengajuanService = new TabunganPengajuanService();
    }

    public function index(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        if (($principal['type'] ?? '') === 'peserta') {
            $pesertaId = Scope::for($principal)->ownPesertaId() ?? 0;
            $saldo = TabunganTransaksi::saldoPeserta($pesertaId);
            $saldoTersedia = TabunganPengajuan::saldoTersedia($pesertaId);
            $riwayat = TabunganTransaksi::riwayatPeserta($pesertaId);
            $pengajuanList = TabunganPengajuan::listByPeserta($pesertaId);

            return $this->render($request, 'tabungan/peserta', [
                'pageTitle' => 'Tabungan Saya',
                'saldo' => $saldo,
                'saldoTersedia' => $saldoTersedia,
                'riwayat' => $riwayat,
                'pengajuanList' => $pengajuanList,
                'qrisTersedia' => TabunganPengajuanService::isQrisTersedia(),
                'hasMenungguSetor' => TabunganPengajuan::hasMenungguByJenis($pesertaId, 'setor'),
                'hasMenungguTarik' => TabunganPengajuan::hasMenungguByJenis($pesertaId, 'tarik'),
            ], 'layouts/app_bottom_nav');
        }

        $desaId = (int) ($principal['desa_id'] ?? 1);
        $q = trim((string) $request->queryParam('q', ''));
        $page = max(1, (int) $request->queryParam('page', 1));
        $rekap = TabunganTransaksi::rekapPeserta($desaId, $q, $page, 25);
        $canWrite = Access::canPrincipal($principal, 'tabungan', 'C');
        $canReadPengajuan = Access::canPrincipal($principal, 'tabungan_pengajuan', 'R');
        $pengajuanMenungguCount = $canReadPengajuan ? TabunganPengajuan::countMenunggu($desaId) : 0;

        $pesertaList = $canWrite ? TabunganTransaksi::cariPesertaMinimal($desaId, '', 50) : [];

        return $this->render($request, 'tabungan/index', [
            'pageTitle' => 'Tabungan Muda-Mudi',
            'rekap' => $rekap,
            'q' => $q,
            'canWrite' => $canWrite,
            'pesertaList' => $pesertaList,
            'canReadPengajuan' => $canReadPengajuan,
            'pengajuanMenungguCount' => $pengajuanMenungguCount,
        ]);
    }

    public function pengajuan(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $desaId = (int) ($principal['desa_id'] ?? 1);
        $filters = [
            'status' => trim((string) $request->queryParam('status', '')),
            'jenis' => trim((string) $request->queryParam('jenis', '')),
        ];
        $page = max(1, (int) $request->queryParam('page', 1));
        $pengajuan = TabunganPengajuan::listAdmin($desaId, $filters, $page, 25);

        return $this->render($request, 'tabungan/pengajuan', [
            'pageTitle' => 'Pengajuan Tabungan Muda-Mudi',
            'pengajuan' => $pengajuan,
            'filters' => $filters,
            'canApprove' => Access::canPrincipal($principal, 'tabungan_pengajuan', 'U'),
            'menungguCount' => TabunganPengajuan::countMenunggu($desaId),
        ]);
    }

    public function ajukan(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $buktiFile = $request->file('bukti');

        try {
            $this->pengajuanService->ajukan(
                $request->post(),
                $principal,
                $request,
                is_array($buktiFile) ? $buktiFile : null
            );
            Flash::add('success', 'Pengajuan tabungan berhasil dikirim dan menunggu persetujuan bendahara.');
        } catch (ValidasiException $e) {
            Flash::add('error', $e->getMessage());
        }

        return Response::redirect('/tabungan');
    }

    public function batalkanPengajuan(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $ownPesertaId = Scope::for($principal)->ownPesertaId() ?? 0;
        $id = $this->intParam($request, 'id');
        $row = $id > 0 ? TabunganPengajuan::findById($id) : null;

        if ($row === null) {
            return $this->notFound($request, 'Pengajuan tabungan tidak ditemukan.');
        }

        if ((int) $row['peserta_id'] !== $ownPesertaId) {
            return $this->deny($request);
        }

        try {
            $this->pengajuanService->batalkan($id, $principal, $request);
            Flash::add('success', 'Pengajuan tabungan berhasil dibatalkan.');
        } catch (ValidasiException $e) {
            Flash::add('error', $e->getMessage());
        }

        return Response::redirect('/tabungan');
    }

    public function setujuiPengajuan(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $row = $id > 0 ? TabunganPengajuan::findById($id) : null;

        if ($row === null || (int) $row['desa_id'] !== (int) ($principal['desa_id'] ?? 1)) {
            return $this->notFound($request, 'Pengajuan tabungan tidak ditemukan.');
        }

        try {
            $this->pengajuanService->setujui($id, $principal, $request);
            Flash::add('success', 'Pengajuan tabungan berhasil disetujui dan transaksi telah dicatat.');
        } catch (ValidasiException $e) {
            Flash::add('error', $e->getMessage());
        }

        return Response::redirect('/tabungan/pengajuan');
    }

    public function tolakPengajuan(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $row = $id > 0 ? TabunganPengajuan::findById($id) : null;

        if ($row === null || (int) $row['desa_id'] !== (int) ($principal['desa_id'] ?? 1)) {
            return $this->notFound($request, 'Pengajuan tabungan tidak ditemukan.');
        }

        try {
            $this->pengajuanService->tolak($id, $request->post(), $principal, $request);
            Flash::add('success', 'Pengajuan tabungan berhasil ditolak.');
        } catch (ValidasiException $e) {
            Flash::add('error', $e->getMessage());
        }

        return Response::redirect('/tabungan/pengajuan');
    }

    public function buktiPengajuan(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $row = $id > 0 ? TabunganPengajuan::findById($id) : null;

        if ($row === null) {
            return $this->notFound($request, 'Pengajuan tabungan tidak ditemukan.');
        }

        if (($principal['type'] ?? '') === 'peserta') {
            $ownId = Scope::for($principal)->ownPesertaId() ?? 0;
            if ((int) $row['peserta_id'] !== $ownId) {
                return $this->deny($request);
            }
        } elseif ((int) $row['desa_id'] !== (int) ($principal['desa_id'] ?? 1)) {
            return $this->deny($request);
        }

        if (empty($row['bukti_path'])) {
            return $this->notFound($request, 'Bukti transfer tidak tersedia.');
        }

        $abs = UploadBerkas::pathAman((string) $row['bukti_path']);
        if ($abs === null || !is_file($abs)) {
            return $this->notFound($request, 'Berkas bukti tidak ditemukan.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) ($finfo->file($abs) ?: 'application/octet-stream');

        return Response::file(
            (string) file_get_contents($abs),
            $mime,
            200,
            [
                'Cache-Control' => 'private, no-store',
                'Content-Disposition' => 'inline; filename="bukti-tabungan-' . $id . '.' . pathinfo($abs, PATHINFO_EXTENSION) . '"',
            ]
        );
    }

    public function riwayat(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        if (($principal['type'] ?? '') === 'peserta') {
            $ownId = Scope::for($principal)->ownPesertaId() ?? 0;
            $targetId = $this->intParam($request, 'pesertaId');
            if ($targetId !== $ownId) {
                return $this->deny($request);
            }
            return Response::redirect('/tabungan');
        }

        $desaId = (int) ($principal['desa_id'] ?? 1);
        $pesertaId = $this->intParam($request, 'pesertaId');
        $peserta = TabunganTransaksi::infoPesertaMinimal($pesertaId, $desaId);
        if ($peserta === null) {
            return $this->notFound($request, 'Peserta tidak ditemukan.');
        }

        $saldo = TabunganTransaksi::saldoPeserta($pesertaId);
        $riwayat = TabunganTransaksi::riwayatPeserta($pesertaId);
        $canWrite = Access::canPrincipal($principal, 'tabungan', 'C');

        return $this->render($request, 'tabungan/riwayat', [
            'pageTitle' => 'Riwayat Tabungan: ' . $peserta['nama'],
            'peserta' => $peserta,
            'saldo' => $saldo,
            'riwayat' => $riwayat,
            'canWrite' => $canWrite,
        ]);
    }

    public function simpan(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $input = $request->post();
        $pesertaId = (int) ($input['peserta_id'] ?? 0);

        try {
            $this->service->catat($input, $principal, $request);
            Flash::add('success', 'Transaksi tabungan berhasil dicatat.');
        } catch (ValidasiException $e) {
            Flash::add('error', $e->getMessage());
        }

        $redirect = (string) $request->input('redirect_to', '');
        if ($redirect === 'riwayat' && $pesertaId > 0) {
            return Response::redirect('/tabungan/peserta/' . $pesertaId);
        }

        return Response::redirect('/tabungan');
    }

    public function perbarui(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $transaksi = $id > 0 ? TabunganTransaksi::findById($id) : null;

        if ($transaksi === null) {
            return $this->notFound($request, 'Transaksi tabungan tidak ditemukan.');
        }

        try {
            $this->service->perbarui($id, $request->post(), $principal, $request);
            Flash::add('success', 'Transaksi tabungan berhasil diperbarui.');
        } catch (ValidasiException $e) {
            Flash::add('error', $e->getMessage());
        }

        return Response::redirect('/tabungan/peserta/' . (int) $transaksi['peserta_id']);
    }

    public function hapus(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $transaksi = $id > 0 ? TabunganTransaksi::findById($id) : null;

        if ($transaksi === null) {
            return $this->notFound($request, 'Transaksi tabungan tidak ditemukan.');
        }

        try {
            $this->service->hapus($id, $principal, $request);
            Flash::add('success', 'Transaksi tabungan berhasil dihapus.');
        } catch (ValidasiException $e) {
            Flash::add('error', $e->getMessage());
        }

        return Response::redirect('/tabungan/peserta/' . (int) $transaksi['peserta_id']);
    }

    public function cariPeserta(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        if (($principal['type'] ?? '') !== 'user' || !Access::canPrincipal($principal, 'tabungan', 'R')) {
            return $this->deny($request);
        }

        $desaId = (int) ($principal['desa_id'] ?? 1);
        $q = trim((string) $request->queryParam('q', ''));
        $items = TabunganTransaksi::cariPesertaMinimal($desaId, $q, 25);

        return Response::json(['items' => $items]);
    }
}
