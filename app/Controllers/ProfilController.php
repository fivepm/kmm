<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\FotoRequest;
use App\Models\Peserta;
use App\Models\Presensi;
use App\Services\Access;
use App\Services\QrCode;

final class ProfilController extends BaseController
{
    public function show(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $isPeserta = ($principal['type'] ?? '') === 'peserta';
        $pesertaId = $isPeserta ? (int) $principal['id'] : 0;
        $peserta = $pesertaId > 0 ? Peserta::findById($pesertaId) : null;
        $rawQr = $isPeserta ? Session::get('peserta_qr_raw') : null;

        return $this->render($request, 'profile/show', [
            'pageTitle' => 'Profil',
            'roleLabel' => Access::roleLabel((string) $principal['role']),
            'peserta' => $peserta,
            'permohonan' => $pesertaId > 0 ? FotoRequest::menungguPeserta($pesertaId) : null,
            'riwayatFoto' => $pesertaId > 0 ? FotoRequest::riwayatPeserta($pesertaId) : [],
            'rekapPresensi' => $pesertaId > 0 ? Presensi::rekapPeserta($pesertaId, 10) : null,
            'qrTersedia' => is_string($rawQr) && $rawQr !== '',
        ]);
    }

    public function qrImage(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        if (($principal['type'] ?? '') !== 'peserta') {
            return $this->deny($request);
        }

        $rawQr = Session::get('peserta_qr_raw');
        if (!is_string($rawQr) || $rawQr === '') {
            return $this->notFound($request, 'QR tidak tersedia pada sesi ini.');
        }

        return Response::file(
            QrCode::png($rawQr, 360),
            'image/png',
            200,
            [
                'Cache-Control' => 'private, no-store',
                'Content-Disposition' => 'inline; filename="qr-peserta.png"',
            ]
        );
    }
}
