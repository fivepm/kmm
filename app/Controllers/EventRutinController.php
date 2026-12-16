<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\Event;
use App\Models\Kelompok;
use App\Models\Presensi;
use App\Services\Access;
use App\Services\EventRutinService;
use App\Services\Scope;
use App\Services\ValidasiException;

final class EventRutinController extends BaseController
{
    public function index(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $scope = Scope::for($principal);

        $filter = [
            'status' => (string) $request->queryParam('status', ''),
            'q' => (string) $request->queryParam('q', ''),
        ];

        return $this->render($request, 'event/rutin_index', [
            'pageTitle' => 'Jadwal Pengajian Rutin',
            'rows' => Event::semuaRutin($scope, $filter),
            'filter' => $filter,
            'bisaTulis' => Access::canPrincipal($principal, 'event', 'C'),
            'bisaUbah' => Access::canPrincipal($principal, 'event', 'U'),
            'bisaPresensi' => Access::canPrincipal($principal, 'presensi', 'R'),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->render($request, 'event/rutin_form', [
            'pageTitle' => 'Tambah Jadwal Pengajian Rutin',
            'mode' => 'create',
            'row' => [
                'judul' => '',
                'mulai_at' => '',
                'selesai_at' => '',
                'lokasi' => '',
                'deskripsi' => '',
                'target' => 'semua',
                'kelompok_ids' => [],
            ],
            'kelompokOpsi' => Kelompok::opsi(),
            'errors' => [],
        ]);
    }

    public function store(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        try {
            $id = (new EventRutinService())->buat($request->post(), $principal, $request);
        } catch (ValidasiException $exception) {
            return $this->render($request, 'event/rutin_form', [
                'pageTitle' => 'Tambah Jadwal Pengajian Rutin',
                'mode' => 'create',
                'row' => [
                    'judul' => (string) $request->input('judul', ''),
                    'mulai_at' => (string) $request->input('mulai_at', ''),
                    'selesai_at' => (string) $request->input('selesai_at', ''),
                    'lokasi' => (string) $request->input('lokasi', ''),
                    'deskripsi' => (string) $request->input('deskripsi', ''),
                    'target' => (string) $request->input('target', 'semua'),
                    'kelompok_ids' => array_map('intval', (array) ($request->post()['kelompok_ids'] ?? [])),
                ],
                'kelompokOpsi' => Kelompok::opsi(),
                'errors' => $exception->errors(),
                'pesanGalat' => $exception->getMessage(),
            ]);
        }

        Flash::success('Jadwal pengajian rutin disimpan sebagai draft. Klik Buka agar tampil di peserta.');

        return Response::redirect('/event/rutin/' . $id);
    }

    public function show(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $scope = Scope::for($principal);
        $id = $this->intParam($request, 'id');
        $event = $id > 0 ? Event::findRutinById($id) : null;

        if ($event === null) {
            return $this->notFound($request);
        }

        if (!Event::bolehDiaksesScope($event, $scope)) {
            return $this->deny($request);
        }

        return $this->render($request, 'event/rutin_show', [
            'pageTitle' => (string) $event['judul'],
            'event' => $event,
            'kelompokList' => Event::kelompokList($id),
            'terkunci' => Event::sudahAdaPresensiAtauIzin($id),
            'rekap' => Presensi::rekapRingkasEvent($id, $scope),
            'bisaUbah' => Access::canPrincipal($principal, 'event', 'U'),
            'bisaPresensi' => Access::canPrincipal($principal, 'presensi', 'R'),
        ]);
    }

    public function edit(Request $request): Response
    {
        $id = $this->intParam($request, 'id');
        $row = $id > 0 ? Event::findRutinById($id) : null;

        if ($row === null) {
            return $this->notFound($request);
        }

        if (Event::sudahAdaPresensiAtauIzin($id)) {
            Flash::warning('Jadwal sudah memiliki data presensi atau izin sehingga tidak dapat diubah. Anda hanya dapat menutup status event.');

            return Response::redirect('/event/rutin/' . $id);
        }

        return $this->render($request, 'event/rutin_form', [
            'pageTitle' => 'Ubah Jadwal Pengajian Rutin',
            'mode' => 'edit',
            'row' => $row,
            'kelompokOpsi' => Kelompok::opsi(),
            'errors' => [],
        ]);
    }

    public function update(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $lama = $id > 0 ? Event::findRutinById($id) : null;

        if ($lama === null) {
            return $this->notFound($request);
        }

        try {
            (new EventRutinService())->ubah($id, $request->post(), $principal, $request);
        } catch (ValidasiException $exception) {
            if (Event::sudahAdaPresensiAtauIzin($id)) {
                Flash::error($exception->getMessage());

                return Response::redirect('/event/rutin/' . $id);
            }

            $row = array_merge($lama, $request->post());
            $row['kelompok_ids'] = array_map('intval', (array) ($request->post()['kelompok_ids'] ?? []));

            return $this->render($request, 'event/rutin_form', [
                'pageTitle' => 'Ubah Jadwal Pengajian Rutin',
                'mode' => 'edit',
                'row' => $row,
                'kelompokOpsi' => Kelompok::opsi(),
                'errors' => $exception->errors(),
                'pesanGalat' => $exception->getMessage(),
            ]);
        }

        Flash::success('Jadwal pengajian rutin diperbarui.');

        return Response::redirect('/event/rutin/' . $id);
    }

    public function status(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $event = $id > 0 ? Event::findRutinById($id) : null;

        if ($event === null) {
            return $this->notFound($request);
        }

        $statusBaru = (string) $request->input('status', '');

        try {
            (new EventRutinService())->ubahStatus($id, $statusBaru, $principal, $request);
            $label = match ($statusBaru) {
                'terbuka' => 'dibuka untuk peserta dan presensi',
                'ditutup' => 'ditutup',
                default => 'dikembalikan ke draft',
            };
            Flash::success('Jadwal pengajian rutin berhasil ' . $label . '.');
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());
        }

        return Response::redirect('/event/rutin/' . $id);
    }
}
