<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\TabunganTransaksi;
use App\Services\Access;
use App\Services\Scope;
use App\Services\TabunganService;
use App\Services\ValidasiException;

final class TabunganController extends BaseController
{
    private TabunganService $service;

    public function __construct()
    {
        $this->service = new TabunganService();
    }

    public function index(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        if (($principal['type'] ?? '') === 'peserta') {
            $pesertaId = Scope::for($principal)->ownPesertaId() ?? 0;
            $saldo = TabunganTransaksi::saldoPeserta($pesertaId);
            $riwayat = TabunganTransaksi::riwayatPeserta($pesertaId);

            return $this->render($request, 'tabungan/peserta', [
                'pageTitle' => 'Tabungan Saya',
                'saldo' => $saldo,
                'riwayat' => $riwayat,
            ], 'layouts/app_bottom_nav');
        }

        $desaId = (int) ($principal['desa_id'] ?? 1);
        $q = trim((string) $request->queryParam('q', ''));
        $page = max(1, (int) $request->queryParam('page', 1));
        $rekap = TabunganTransaksi::rekapPeserta($desaId, $q, $page, 25);
        $canWrite = Access::canPrincipal($principal, 'tabungan', 'C');

        $pesertaList = $canWrite ? TabunganTransaksi::cariPesertaMinimal($desaId, '', 50) : [];

        return $this->render($request, 'tabungan/index', [
            'pageTitle' => 'Tabungan Peserta',
            'rekap' => $rekap,
            'q' => $q,
            'canWrite' => $canWrite,
            'pesertaList' => $pesertaList,
        ]);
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
        $input = $request->allBody();
        $pesertaId = (int) ($input['peserta_id'] ?? 0);

        try {
            $this->service->catat($input, $principal, $request);
            Flash::add('success', 'Transaksi tabungan berhasil dicatat.');
        } catch (ValidasiException $e) {
            Flash::add('error', $e->getMessage());
        }

        $redirect = $request->body('redirect_to', '');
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
            $this->service->perbarui($id, $request->allBody(), $principal, $request);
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
