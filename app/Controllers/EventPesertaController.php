<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Models\Event;

final class EventPesertaController extends BaseController
{
    public function index(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $pesertaId = (int) ($principal['id'] ?? 0);
        $kelompokId = (int) ($principal['kelompok_id'] ?? 0);

        return $this->render($request, 'peserta/event', [
            'pageTitle' => 'Event Pengajian',
            'events' => Event::daftarUntukPeserta($kelompokId, $pesertaId),
            'eventsBesar' => Event::daftarBesarUntukPeserta($kelompokId, $pesertaId),
        ], 'layouts/app_bottom_nav');
    }
}
