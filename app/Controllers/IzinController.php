<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\Event;
use App\Models\Izin;
use App\Services\Access;
use App\Services\IzinService;
use App\Services\Scope;
use App\Services\ValidasiException;

final class IzinController extends BaseController
{
    public function index(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        if (($principal['type'] ?? '') === 'peserta') {
            $pesertaId = (int) $principal['id'];
            $kelompokId = (int) ($principal['kelompok_id'] ?? 0);

            return $this->render($request, 'izin/peserta', [
                'pageTitle' => 'Perizinan',
                'eventTersedia' => Izin::eventRutinTersediaUntukIzin($kelompokId, $pesertaId),
                'riwayat' => Izin::daftarPeserta($pesertaId),
            ], 'layouts/app_bottom_nav');
        }

        $scope = Scope::for($principal);
        $filter = [
            'status' => (string) $request->queryParam('status', ''),
            'event_id' => (string) $request->queryParam('event_id', ''),
        ];

        return $this->render($request, 'izin/index', [
            'pageTitle' => 'Perizinan',
            'rows' => Izin::semua($scope, $filter),
            'events' => Event::semuaRutin($scope),
            'filter' => $filter,
            'bisaProses' => Access::canPrincipal($principal, 'izin', 'U'),
        ]);
    }

    public function store(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $eventId = (int) $request->input('event_id', 0);
        $alasan = (string) $request->input('alasan', '');

        try {
            (new IzinService())->ajukan($eventId, $alasan, $principal, $request);
            Flash::success('Permohonan izin berhasil dikirim dan menunggu persetujuan.');
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());
        }

        return Response::redirect('/izin');
    }

    public function setujui(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');

        try {
            (new IzinService())->setujui($id, $principal, $request);
            Flash::success('Izin disetujui dan tercatat pada presensi peserta.');
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());
        }

        return Response::redirect('/izin');
    }

    public function tolak(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $alasan = (string) $request->input('alasan_penolakan', '');

        try {
            (new IzinService())->tolak($id, $alasan, $principal, $request);
            Flash::success('Permohonan izin ditolak.');
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());
        }

        return Response::redirect('/izin');
    }
}
