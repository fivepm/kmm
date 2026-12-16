<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Models\FotoRequest;
use App\Models\Peserta;
use App\Models\Setting;
use App\Services\Access;
use App\Services\FotoService;
use App\Services\Scope;
use App\Services\UploadGambar;

/**
 * Penyajian berkas privat (foto peserta, QRIS) dengan pemeriksaan hak akses.
 */
final class FotoController extends BaseController
{
    public function peserta(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = $this->intParam($request, 'id');

        $peserta = $id > 0 ? Peserta::findById($id) : null;
        if ($peserta === null) {
            return $this->notFound($request, 'Peserta tidak ditemukan.');
        }

        if (($principal['type'] ?? '') === 'peserta') {
            if (Scope::for($principal)->ownPesertaId() !== $id) {
                return $this->deny($request);
            }
        } else {
            if (!Access::canPrincipal($principal, 'foto_peserta', 'R')) {
                return $this->deny($request);
            }

            if (!Scope::for($principal)->allowsKelompok((int) $peserta['kelompok_id'])) {
                return $this->deny($request);
            }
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
                'Content-Disposition' => 'inline; filename="foto-peserta.jpg"',
            ]
        );
    }

    public function permohonan(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        if (!Access::canPrincipal($principal, 'foto_peserta', 'U')) {
            return $this->deny($request);
        }

        $id = $this->intParam($request, 'id');
        $permohonan = $id > 0 ? FotoRequest::findById($id) : null;

        if ($permohonan === null) {
            return $this->notFound($request, 'Permohonan tidak ditemukan.');
        }

        if (!Scope::for($principal)->allowsKelompok((int) $permohonan['kelompok_id'])) {
            return $this->deny($request);
        }

        $path = UploadGambar::pathAman((string) $permohonan['foto_baru_path']);
        if ($path === null) {
            return $this->notFound($request, 'Berkas foto tidak tersedia.');
        }

        return Response::file(
            (string) file_get_contents($path),
            FotoService::mimeDariPath($path),
            200,
            ['Cache-Control' => 'private, no-store']
        );
    }

    public function qris(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        if (!Access::canPrincipal($principal, 'pengaturan_situs', 'R')) {
            return $this->deny($request);
        }

        $path = UploadGambar::pathAman(Setting::get('qris_path'));
        if ($path === null) {
            return $this->notFound($request, 'QRIS belum diatur.');
        }

        return Response::file(
            (string) file_get_contents($path),
            FotoService::mimeDariPath($path),
            200,
            ['Cache-Control' => 'private, no-store']
        );
    }
}
