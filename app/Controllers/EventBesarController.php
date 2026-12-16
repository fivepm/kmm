<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\Event;
use App\Models\EventResponse;
use App\Models\Kelompok;
use App\Models\Presensi;
use App\Services\Access;
use App\Services\EventBesarService;
use App\Services\EventRekapExportService;
use App\Services\EventResponseService;
use App\Services\FotoService;
use App\Services\Scope;
use App\Services\UploadGambar;
use App\Services\ValidasiException;

final class EventBesarController extends BaseController
{
    public function index(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $scope = Scope::for($principal);

        $filter = [
            'status' => (string) $request->queryParam('status', ''),
            'q' => (string) $request->queryParam('q', ''),
        ];

        return $this->render($request, 'event/besar_index', [
            'pageTitle' => 'Event Besar',
            'rows' => Event::semuaBesar($scope, $filter),
            'filter' => $filter,
            'bisaTulis' => Access::canPrincipal($principal, 'event', 'C'),
            'bisaUbah' => Access::canPrincipal($principal, 'event', 'U'),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->render($request, 'event/besar_form', [
            'pageTitle' => 'Tambah Event Besar',
            'mode' => 'create',
            'terkunciSebagian' => false,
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
            $id = (new EventBesarService())->buat($request->post(), $principal, $request);
        } catch (ValidasiException $exception) {
            $post = $request->post();
            return $this->render($request, 'event/besar_form', [
                'pageTitle' => 'Tambah Event Besar',
                'mode' => 'create',
                'terkunciSebagian' => false,
                'row' => [
                    'judul' => (string) ($post['judul'] ?? ''),
                    'mulai_at' => (string) ($post['mulai_at'] ?? ''),
                    'selesai_at' => (string) ($post['selesai_at'] ?? ''),
                    'lokasi' => (string) ($post['lokasi'] ?? ''),
                    'deskripsi' => (string) ($post['deskripsi'] ?? ''),
                    'target' => (string) ($post['target'] ?? 'semua'),
                    'kelompok_ids' => array_map('intval', (array) ($post['kelompok_ids'] ?? [])),
                ],
                'kelompokOpsi' => Kelompok::opsi(),
                'errors' => $exception->errors(),
                'pesanGalat' => $exception->getMessage(),
            ]);
        }

        Flash::success('Event besar dibuat sebagai draft. Silakan klik "Buat Form" untuk mengatur form pendaftaran & shodaqoh.');

        return Response::redirect('/event/besar/' . $id);
    }

    public function show(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $scope = Scope::for($principal);
        $id = $this->intParam($request, 'id');
        $event = $id > 0 ? Event::findBesarById($id) : null;

        if ($event === null) {
            return $this->notFound($request);
        }

        if (!Event::bolehDiaksesScope($event, $scope)) {
            return $this->deny($request);
        }

        $bisaLihatRespons = Access::canPrincipal($principal, 'event_responses', 'R');
        $filterResp = [
            'kehadiran' => (string) $request->queryParam('kehadiran', ''),
            'status_konfirmasi' => (string) $request->queryParam('status_konfirmasi', ''),
            'q' => (string) $request->queryParam('q', ''),
        ];

        $sudahAdaRespons = Event::sudahAdaRespons($id);
        $adalahPembuat = (int) $event['created_by'] === (int) $principal['id'];

        return $this->render($request, 'event/besar_show', [
            'pageTitle' => (string) $event['judul'],
            'event' => $event,
            'kelompokList' => Event::kelompokList($id),
            'sesiRekap' => Presensi::rekapPerSesiEvent($id, $scope),
            'rekapRespons' => $bisaLihatRespons ? EventResponse::rekapEvent($id, (string) $event['target'], $scope) : null,
            'responses' => $bisaLihatRespons ? EventResponse::daftarByEvent($id, $scope, $filterResp) : [],
            'filterResp' => $filterResp,
            'sudahAdaRespons' => $sudahAdaRespons,
            'bisaUbah' => Access::canPrincipal($principal, 'event', 'U'),
            'bisaHapus' => Access::canPrincipal($principal, 'event', 'D') && !$sudahAdaRespons && !Event::sudahAdaPresensiAtauIzin($id),
            'bisaAturFormFields' => Access::canPrincipal($principal, 'event', 'U') && $adalahPembuat && !$sudahAdaRespons,
            'adalahPembuat' => $adalahPembuat,
            'bisaLihatRespons' => $bisaLihatRespons,
            'bisaKonfirmasiShodaqoh' => Access::canPrincipal($principal, 'event_responses', 'U'),
            'bisaPresensi' => Access::canPrincipal($principal, 'presensi', 'R'),
        ]);
    }

    public function edit(Request $request): Response
    {
        $id = $this->intParam($request, 'id');
        $row = $id > 0 ? Event::findBesarById($id) : null;

        if ($row === null) {
            return $this->notFound($request);
        }

        return $this->render($request, 'event/besar_form', [
            'pageTitle' => 'Ubah Event Besar',
            'mode' => 'edit',
            'terkunciSebagian' => Event::sudahAdaRespons($id),
            'row' => $row,
            'kelompokOpsi' => Kelompok::opsi(),
            'errors' => [],
        ]);
    }

    public function update(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $row = $id > 0 ? Event::findBesarById($id) : null;

        if ($row === null) {
            return $this->notFound($request);
        }

        try {
            (new EventBesarService())->ubah($id, $request->post(), $principal, $request);
        } catch (ValidasiException $exception) {
            $post = $request->post();
            return $this->render($request, 'event/besar_form', [
                'pageTitle' => 'Ubah Event Besar',
                'mode' => 'edit',
                'terkunciSebagian' => Event::sudahAdaRespons($id),
                'row' => array_merge($row, [
                    'judul' => (string) ($post['judul'] ?? ''),
                    'lokasi' => (string) ($post['lokasi'] ?? ''),
                    'deskripsi' => (string) ($post['deskripsi'] ?? ''),
                    'deadline_form' => (string) ($post['deadline_form'] ?? ''),
                    'nominal_shodaqoh_min' => (string) ($post['nominal_shodaqoh_min'] ?? $row['nominal_shodaqoh_min']),
                    'target' => (string) ($post['target'] ?? $row['target']),
                    'kelompok_ids' => array_map('intval', (array) ($post['kelompok_ids'] ?? ($row['kelompok_ids'] ?? []))),
                ]),
                'kelompokOpsi' => Kelompok::opsi(),
                'errors' => $exception->errors(),
                'pesanGalat' => $exception->getMessage(),
            ]);
        }

        Flash::success('Data event besar berhasil diperbarui.');

        return Response::redirect('/event/besar/' . $id);
    }

    public function status(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $status = (string) $request->input('status', '');

        try {
            (new EventBesarService())->ubahStatus($id, $status, $principal, $request);
            Flash::success('Status event besar diperbarui menjadi ' . $status . '.');
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());
        }

        return Response::redirect('/event/besar/' . $id);
    }

    public function hapus(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');

        try {
            (new EventBesarService())->hapus($id, $principal, $request);
            Flash::success('Event besar berhasil dihapus.');
            return Response::redirect('/event/besar');
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());
            return Response::redirect('/event/besar/' . $id);
        }
    }

    public function tambahSesi(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');

        try {
            (new EventBesarService())->tambahSesi($id, $request->post(), $principal, $request);
            Flash::success('Sesi presensi baru berhasil ditambahkan.');
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());
        }

        return Response::redirect('/event/besar/' . $id);
    }

    public function ubahSesi(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $sesiId = $this->intParam($request, 'sesiId');

        try {
            (new EventBesarService())->ubahSesi($id, $sesiId, $request->post(), $principal, $request);
            Flash::success('Sesi presensi berhasil diperbarui.');
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());
        }

        return Response::redirect('/event/besar/' . $id);
    }

    public function hapusSesi(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $sesiId = $this->intParam($request, 'sesiId');

        try {
            (new EventBesarService())->hapusSesi($id, $sesiId, $principal, $request);
            Flash::success('Sesi presensi berhasil dihapus.');
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());
        }

        return Response::redirect('/event/besar/' . $id);
    }

    public function formBuilder(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $event = $id > 0 ? Event::findBesarById($id) : null;

        if ($event === null) {
            return $this->notFound($request);
        }

        if ((int) $event['created_by'] !== (int) $principal['id']) {
            return $this->deny($request, 'Hanya pembuat event yang dapat mengatur form event.');
        }

        return $this->render($request, 'event/besar_form_builder', [
            'pageTitle' => 'Buat & Atur Form — ' . (string) $event['judul'],
            'event' => $event,
            'sudahAdaRespons' => Event::sudahAdaRespons($id),
        ]);
    }

    public function simpanFormFields(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $event = $id > 0 ? Event::findBesarById($id) : null;

        if ($event === null) {
            return $this->notFound($request);
        }

        if ((int) $event['created_by'] !== (int) $principal['id']) {
            return $this->deny($request, 'Hanya pembuat event yang dapat mengatur form event.');
        }

        try {
            (new EventBesarService())->simpanFormBuilder($id, $request->post(), $principal, $request);
            Flash::success('Pengaturan form event besar berhasil disimpan.');
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());
            return Response::redirect('/event/besar/' . $id . '/form-builder');
        }

        return Response::redirect('/event/besar/' . $id);
    }

    public function berkas(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $scope = Scope::for($principal);
        $eventId = $this->intParam($request, 'id');
        $responseId = $this->intParam($request, 'responseId');
        $fieldId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $request->param('fieldId', ''));

        $resp = $responseId > 0 ? EventResponse::findById($responseId) : null;
        if ($resp === null || (int) $resp['event_id'] !== $eventId) {
            return $this->notFound($request, 'Berkas tidak ditemukan.');
        }

        if ($scope->ownPesertaId() !== null) {
            if ((int) $resp['peserta_id'] !== $scope->ownPesertaId()) {
                return $this->deny($request);
            }
        } elseif (!$scope->allowsKelompok((int) $resp['kelompok_id'])) {
            return $this->deny($request);
        }

        $jawaban = json_decode((string) ($resp['jawaban_tambahan'] ?? '{}'), true);
        $relPath = is_array($jawaban) && isset($jawaban[$fieldId]) ? (string) $jawaban[$fieldId] : '';
        $absPath = UploadGambar::pathAman($relPath);
        if ($absPath === null) {
            return $this->notFound($request, 'Berkas tidak tersedia.');
        }

        $mime = FotoService::mimeDariPath($absPath);
        if (str_ends_with(strtolower($absPath), '.pdf')) {
            $mime = 'application/pdf';
        }

        return Response::file(
            (string) file_get_contents($absPath),
            $mime,
            200,
            ['Cache-Control' => 'private, no-store']
        );
    }

    public function ekspor(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $scope = Scope::for($principal);
        $id = $this->intParam($request, 'id');
        $event = $id > 0 ? Event::findBesarById($id) : null;

        if ($event === null) {
            return $this->notFound($request);
        }

        if (!Event::bolehDiaksesScope($event, $scope)) {
            return $this->deny($request);
        }

        $csv = (new EventRekapExportService())->buatCsv($id, $scope, $principal, $request);
        $slug = preg_replace('/[^a-zA-Z0-9_-]+/', '-', (string) $event['judul']) ?: 'event-besar';
        $filename = 'rekap-' . strtolower(trim($slug, '-')) . '-' . date('Ymd') . '.csv';

        return Response::file(
            $csv,
            'text/csv; charset=UTF-8',
            200,
            [
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }

    public function konfirmasiShodaqoh(Request $request): Response
    {
        return $this->prosesShodaqoh($request, 'dikonfirmasi');
    }

    public function tolakShodaqoh(Request $request): Response
    {
        return $this->prosesShodaqoh($request, 'ditolak');
    }

    private function prosesShodaqoh(Request $request, string $statusBaru): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');
        $responseId = $this->intParam($request, 'responseId');

        try {
            (new EventResponseService())->konfirmasiShodaqoh($id, $responseId, $statusBaru, $principal, $request);
            Flash::success('Status shodaqoh berhasil diubah menjadi ' . $statusBaru . '.');
        } catch (ValidasiException $exception) {
            Flash::error($exception->getMessage());
        }

        return Response::redirect('/event/besar/' . $id);
    }
}
