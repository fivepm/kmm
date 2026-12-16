<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\FotoRequest;
use App\Models\Peserta;
use App\Services\Access;
use App\Services\FotoRequestService;
use App\Services\Scope;
use App\Services\ValidasiException;

final class FotoRequestController extends BaseController
{
    public function index(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $scope = Scope::for($principal);

        if (($principal['type'] ?? '') === 'peserta') {
            $pesertaId = (int) ($scope->ownPesertaId() ?? 0);
            $peserta = $pesertaId > 0 ? Peserta::findById($pesertaId) : null;

            return $this->render($request, 'foto/peserta', [
                'pageTitle' => 'Foto Saya',
                'peserta' => $peserta,
                'permohonan' => $pesertaId > 0 ? FotoRequest::menungguPeserta($pesertaId) : null,
                'riwayat' => $pesertaId > 0 ? FotoRequest::riwayatPeserta($pesertaId) : [],
            ]);
        }

        return $this->render($request, 'foto/index', [
            'pageTitle' => 'Permohonan Foto',
            'rows' => FotoRequest::daftarMenunggu($scope->kelompokIds()),
            'bisaProses' => Access::canPrincipal($principal, 'foto_peserta', 'U'),
        ]);
    }

    public function submit(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        try {
            (new FotoRequestService())->ajukan($request->file('foto'), $principal, $request);
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());

            return Response::redirect('/foto');
        }

        Flash::success('Permohonan pergantian foto dikirim. Foto lama tetap berlaku sampai disetujui.');

        return Response::redirect('/foto');
    }

    public function setujui(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');

        try {
            (new FotoRequestService())->setujui($id, $principal, $request);
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());

            return Response::redirect('/foto');
        }

        Flash::success('Permohonan foto disetujui. Foto peserta sudah diperbarui.');

        return Response::redirect('/foto');
    }

    public function tolak(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');

        try {
            (new FotoRequestService())->tolak($id, (string) $request->input('alasan', ''), $principal, $request);
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());

            return Response::redirect('/foto');
        }

        Flash::success('Permohonan foto ditolak dan peserta akan diberi tahu alasannya.');

        return Response::redirect('/foto');
    }
}
