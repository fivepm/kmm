<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\Event;
use App\Models\EventSesi;
use App\Models\Peserta;
use App\Models\Presensi;
use App\Services\Access;
use App\Services\FotoService;
use App\Services\PresensiService;
use App\Services\Scope;
use App\Services\UploadGambar;

final class PresensiController extends BaseController
{
    public function index(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $scope = Scope::for($principal);
        $bisaScan = Access::canPrincipal($principal, 'presensi', 'C');

        $sesiAktif = $bisaScan ? EventSesi::sesiDalamJendelaPresensi() : [];
        $events = Event::semuaNonDraft($scope);

        foreach ($events as &$ev) {
            $ev['rekap'] = Presensi::rekapRingkasEvent((int) $ev['id'], $scope);
            if (($ev['jenis'] ?? '') === 'besar') {
                $ev['sesi_list'] = Presensi::rekapPerSesiEvent((int) $ev['id'], $scope);
            }
        }
        unset($ev);

        return $this->render($request, 'presensi/index', [
            'pageTitle' => 'Presensi',
            'bisaScan' => $bisaScan,
            'sesiAktif' => $sesiAktif,
            'events' => $events,
        ]);
    }

    public function scanPage(Request $request): Response
    {
        $sesiId = $this->intParam($request, 'id');
        $sesi = $sesiId > 0 ? EventSesi::findById($sesiId) : null;

        if ($sesi === null || ($sesi['event_status'] ?? '') !== 'terbuka') {
            Flash::error('Sesi presensi tidak ditemukan atau event tidak terbuka.');

            return Response::redirect('/presensi');
        }

        $jendela = EventSesi::evaluasiJendela($sesi);
        if (!in_array($jendela['status'], ['hadir', 'terlambat'], true)) {
            $pesan = $jendela['status'] === 'belum_dibuka'
                ? 'Sesi presensi belum dibuka. Dibuka ' . $jendela['buka_menit'] . ' menit sebelum mulai.'
                : 'Sesi presensi sudah berakhir.';
            Flash::warning($pesan);

            return Response::redirect('/presensi');
        }

        return $this->render($request, 'presensi/scan', [
            'pageTitle' => 'Scan Presensi — ' . (string) $sesi['event_judul'],
            'sesi' => $sesi,
            'jendela' => $jendela,
        ]);
    }

    public function scanSubmit(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $sesiId = $this->intParam($request, 'id');
        $qrToken = (string) $request->input('qr_token', '');

        $result = (new PresensiService())->scanQr($sesiId, $qrToken, $principal, $request);

        return Response::json($result);
    }

    public function manualSubmit(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $sesiId = $this->intParam($request, 'id');
        $pesertaId = (int) $request->input('peserta_id', 0);
        $catatan = (string) $request->input('catatan', '');

        $result = (new PresensiService())->catatManual($sesiId, $pesertaId, $catatan, $principal, $request);

        if ($request->expectsJson()) {
            return Response::json($result);
        }

        if ($result['status'] === 'success') {
            Flash::success($result['message']);
        } else {
            Flash::error($result['message']);
        }

        return Response::redirect('/presensi/scan/' . $sesiId);
    }

    public function cariPeserta(Request $request): Response
    {
        $sesiId = $this->intParam($request, 'id');
        $sesi = $sesiId > 0 ? EventSesi::findById($sesiId) : null;

        if ($sesi === null || ($sesi['event_status'] ?? '') !== 'terbuka') {
            return Response::json(['items' => []]);
        }

        $jendela = EventSesi::evaluasiJendela($sesi);
        if (!in_array($jendela['status'], ['hadir', 'terlambat'], true)) {
            return Response::json(['items' => []]);
        }

        $q = (string) $request->queryParam('q', '');

        return Response::json([
            'items' => Presensi::cariPesertaTargetSesi($sesi, $q, 15),
        ]);
    }

    public function foto(Request $request): Response
    {
        $id = $this->intParam($request, 'id');
        $peserta = $id > 0 ? Peserta::findById($id) : null;

        if ($peserta === null) {
            return $this->notFound($request, 'Peserta tidak ditemukan.');
        }

        $path = UploadGambar::pathAman((string) $peserta['foto_path']);
        if ($path === null) {
            return $this->notFound($request, 'Foto tidak tersedia.');
        }

        return Response::file(
            (string) file_get_contents($path),
            FotoService::mimeDariPath($path),
            200,
            [
                'Cache-Control' => 'private, no-store',
                'Content-Disposition' => 'inline; filename="foto-scan.jpg"',
            ]
        );
    }

    public function rekap(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $scope = Scope::for($principal);
        $eventId = (int) $request->queryParam('event_id', 0);

        if ($eventId <= 0) {
            return Response::redirect('/presensi');
        }

        $event = Event::findRutinById($eventId);
        if ($event === null) {
            return $this->notFound($request);
        }

        if (!Event::bolehDiaksesScope($event, $scope)) {
            return $this->deny($request);
        }

        $sesiList = Presensi::rekapPerSesiEvent($eventId, $scope);
        $sesiId = (int) $request->queryParam('sesi_id', (int) ($event['sesi_id'] ?? 0));
        $statusFilter = (string) $request->queryParam('status', '');

        $detail = $sesiId > 0 ? Presensi::daftarSesi($sesiId, $scope, $statusFilter) : [];

        return $this->render($request, 'presensi/rekap', [
            'pageTitle' => 'Rekap Presensi — ' . (string) $event['judul'],
            'event' => $event,
            'ringkas' => Presensi::rekapRingkasEvent($eventId, $scope),
            'sesiList' => $sesiList,
            'sesiId' => $sesiId,
            'statusFilter' => $statusFilter,
            'detail' => $detail,
        ]);
    }
}
