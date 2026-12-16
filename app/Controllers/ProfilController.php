<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Models\FotoRequest;
use App\Models\Peserta;
use App\Models\Presensi;
use App\Services\Access;

final class ProfilController extends BaseController
{
    public function show(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $isPeserta = ($principal['type'] ?? '') === 'peserta';
        $pesertaId = $isPeserta ? (int) $principal['id'] : 0;
        $peserta = $pesertaId > 0 ? Peserta::findById($pesertaId) : null;

        return $this->render($request, 'profile/show', [
            'pageTitle' => 'Profil',
            'roleLabel' => Access::roleLabel((string) $principal['role']),
            'peserta' => $peserta,
            'permohonan' => $pesertaId > 0 ? FotoRequest::menungguPeserta($pesertaId) : null,
            'riwayatFoto' => $pesertaId > 0 ? FotoRequest::riwayatPeserta($pesertaId) : [],
            'rekapPresensi' => $pesertaId > 0 ? Presensi::rekapPeserta($pesertaId, 10) : null,
        ]);
    }
}
