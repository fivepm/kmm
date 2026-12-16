<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\Event;
use App\Models\Setting;
use App\Services\EventResponseService;
use App\Services\UploadGambar;
use App\Services\ValidasiException;
use DateTimeImmutable;
use DateTimeZone;

final class EventResponseController extends BaseController
{
    public function form(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $pesertaId = (int) ($principal['id'] ?? 0);
        $kelompokId = (int) ($principal['kelompok_id'] ?? 0);
        $eventId = $this->intParam($request, 'id');

        $eventRaw = $eventId > 0 ? Event::findBesarById($eventId) : null;
        if ($eventRaw === null || !in_array((string) $eventRaw['status'], ['terbuka', 'ditutup'], true)) {
            return $this->notFound($request, 'Event besar tidak ditemukan.');
        }

        $event = Event::findBesarUntukPeserta($eventId, $kelompokId, $pesertaId);
        if ($event === null) {
            return $this->deny($request, 'Anda tidak termasuk dalam target event ini.');
        }

        $tz = new DateTimeZone('Asia/Jakarta');
        $now = new DateTimeImmutable('now', $tz);
        $deadline = !empty($event['deadline_form']) ? new DateTimeImmutable((string) $event['deadline_form'], $tz) : null;
        $bisaEdit = ($event['status'] ?? '') === 'terbuka' && ($deadline === null || $now <= $deadline);

        return $this->render($request, 'peserta/event_besar_form', [
            'pageTitle' => (string) $event['judul'],
            'event' => $event,
            'bisaEdit' => $bisaEdit,
            'qrisTersedia' => UploadGambar::pathAman(Setting::get('qris_path')) !== null,
            'errors' => [],
        ], 'layouts/app_bottom_nav');
    }

    public function simpan(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $pesertaId = (int) ($principal['id'] ?? 0);
        $kelompokId = (int) ($principal['kelompok_id'] ?? 0);
        $eventId = $this->intParam($request, 'id');

        $eventRaw = $eventId > 0 ? Event::findBesarById($eventId) : null;
        if ($eventRaw === null) {
            return $this->notFound($request, 'Event besar tidak ditemukan.');
        }

        $event = Event::findBesarUntukPeserta($eventId, $kelompokId, $pesertaId);
        if ($event === null) {
            return $this->deny($request, 'Anda tidak termasuk dalam target event ini.');
        }

        try {
            (new EventResponseService())->simpanRespons($eventId, $request->post(), $principal, $request);
            Flash::success('Respons event besar berhasil disimpan.');

            return Response::redirect('/event/besar/' . $eventId . '/form');
        } catch (ValidasiException $exception) {
            $post = $request->post();
            $event['response'] = [
                'kehadiran' => (string) ($post['kehadiran'] ?? ''),
                'alasan_izin' => (string) ($post['alasan_izin'] ?? ''),
                'nominal_shodaqoh' => (int) ($post['nominal_shodaqoh'] ?? 0),
                'metode_shodaqoh' => (string) ($post['metode_shodaqoh'] ?? ''),
                'jawaban_tambahan' => json_encode(is_array($post['jawaban'] ?? null) ? $post['jawaban'] : [], JSON_UNESCAPED_UNICODE),
            ];

            return $this->render($request, 'peserta/event_besar_form', [
                'pageTitle' => (string) $event['judul'],
                'event' => $event,
                'bisaEdit' => ($event['status'] ?? '') === 'terbuka',
                'qrisTersedia' => UploadGambar::pathAman(Setting::get('qris_path')) !== null,
                'errors' => $exception->errors(),
                'pesanGalat' => $exception->getMessage(),
            ], 'layouts/app_bottom_nav');
        }
    }
}
