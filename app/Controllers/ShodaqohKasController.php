<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\Setting;
use App\Models\ShodaqohKas;
use App\Services\Access;
use App\Services\Scope;
use App\Services\ShodaqohKasService;
use App\Services\ValidasiException;

final class ShodaqohKasController extends BaseController
{
    private ShodaqohKasService $service;

    public function __construct()
    {
        $this->service = new ShodaqohKasService();
    }

    public function index(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $desaId = (int) ($principal['desa_id'] ?? 1);
        $filters = [
            'status' => trim((string) $request->query('status', '')),
            'metode' => trim((string) $request->query('metode', '')),
            'q' => trim((string) $request->query('q', '')),
        ];
        $page = max(1, (int) $request->query('page', 1));
        $daftar = ShodaqohKas::paginate($desaId, $filters, $page, 20);
        $ringkasan = ShodaqohKas::ringkasan($desaId);
        $canWrite = Access::canPrincipal($principal, 'shodaqoh_kas', 'C');

        $pesertaList = $canWrite ? ShodaqohKas::cariPesertaMinimal($desaId, '', 50) : [];

        return $this->render($request, 'shodaqoh/index', [
            'pageTitle' => 'Shodaqoh Kas Desa',
            'daftar' => $daftar,
            'ringkasan' => $ringkasan,
            'filters' => $filters,
            'canWrite' => $canWrite,
            'canConfirm' => Access::canPrincipal($principal, 'shodaqoh_kas', 'U'),
            'pesertaList' => $pesertaList,
        ]);
    }

    public function simpan(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $input = $request->allBody();

        if (!Access::canPrincipal($principal, 'shodaqoh_kas', 'C')) {
            return $this->deny($request);
        }

        try {
            $this->service->inputLangsungBendahara($input, $principal, $request);
            Flash::add('success', 'Shodaqoh kas berhasil dicatat, dikonfirmasi, dan masuk ke kas desa.');
        } catch (ValidasiException $e) {
            Flash::add('error', $e->getMessage());
        }

        return Response::redirect('/shodaqoh');
    }

    public function konfirmasi(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');

        try {
            $hasil = $this->service->prosesKonfirmasi($id, 'dikonfirmasi', $principal, $request);
            if ($hasil === 'sudah_dikonfirmasi') {
                Flash::add('info', 'Shodaqoh kas ini sudah dikonfirmasi sebelumnya.');
            } else {
                Flash::add('success', 'Shodaqoh kas dikonfirmasi dan tercatat sebagai pemasukan kas desa.');
            }
        } catch (ValidasiException $e) {
            Flash::add('error', $e->getMessage());
        }

        return Response::redirect('/shodaqoh');
    }

    public function tolak(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');

        try {
            $this->service->prosesKonfirmasi($id, 'ditolak', $principal, $request);
            Flash::add('success', 'Pengajuan shodaqoh kas ditolak.');
        } catch (ValidasiException $e) {
            Flash::add('error', $e->getMessage());
        }

        return Response::redirect('/shodaqoh');
    }

    public function cariPeserta(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        if (($principal['type'] ?? '') !== 'user' || !Access::canPrincipal($principal, 'shodaqoh_kas', 'C')) {
            return $this->deny($request);
        }

        $desaId = (int) ($principal['desa_id'] ?? 1);
        $q = trim((string) $request->query('q', ''));
        $items = ShodaqohKas::cariPesertaMinimal($desaId, $q, 25);

        return Response::json(['items' => $items]);
    }
}
