<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\Setting;
use App\Services\Access;
use App\Services\FotoService;
use App\Services\PengaturanService;
use App\Services\UploadGambar;
use App\Services\ValidasiException;

final class PengaturanController extends BaseController
{
    public function situs(Request $request): Response
    {
        return $this->renderSitus($request);
    }

    public function simpanNama(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        try {
            (new PengaturanService())->simpanNama((string) $request->input('nama_web', ''), $principal, $request);
        } catch (ValidasiException $exception) {
            return $this->renderSitus($request, $exception->errors(), $exception->getMessage());
        }

        Flash::success('Nama web diperbarui.');

        return Response::redirect('/pengaturan/situs');
    }

    public function simpanLogo(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        try {
            (new PengaturanService())->simpanLogo((array) $request->file('logo'), $principal, $request);
        } catch (ValidasiException $exception) {
            return $this->renderSitus($request, $exception->errors(), $exception->getMessage());
        }

        Flash::success('Logo web diperbarui.');

        return Response::redirect('/pengaturan/situs');
    }

    public function qris(Request $request): Response
    {
        return $this->renderQris($request);
    }

    public function simpanQris(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        try {
            (new PengaturanService())->simpanQris((array) $request->file('qris'), $principal, $request);
        } catch (ValidasiException $exception) {
            return $this->renderQris($request, $exception->errors(), $exception->getMessage());
        }

        Flash::success('Gambar QRIS diperbarui.');

        return Response::redirect('/pengaturan/qris');
    }

    /** Logo tampil di halaman login, jadi harus bisa diakses tanpa login. */
    public function logo(Request $request): Response
    {
        $path = UploadGambar::pathAman(Setting::get('logo_path'));

        if ($path === null) {
            return $this->notFound($request, 'Logo belum diatur.');
        }

        return Response::file(
            (string) file_get_contents($path),
            FotoService::mimeDariPath($path),
            200,
            ['Cache-Control' => 'public, max-age=3600']
        );
    }

    /**
     * @param array<string, string> $errors
     */
    private function renderSitus(Request $request, array $errors = [], ?string $pesanGalat = null): Response
    {
        $principal = $this->requirePrincipal();

        return $this->render($request, 'pengaturan/situs', [
            'pageTitle' => 'Nama & Logo Web',
            'namaWeb' => (string) (Setting::get('nama_web') ?? ''),
            'logoPath' => Setting::get('logo_path'),
            'errors' => $errors,
            'pesanGalat' => $pesanGalat,
            'bisaUbah' => Access::canPrincipal($principal, 'pengaturan_situs', 'U'),
        ]);
    }

    /**
     * @param array<string, string> $errors
     */
    private function renderQris(Request $request, array $errors = [], ?string $pesanGalat = null): Response
    {
        $principal = $this->requirePrincipal();

        return $this->render($request, 'pengaturan/qris', [
            'pageTitle' => 'QRIS',
            'qrisPath' => Setting::get('qris_path'),
            'errors' => $errors,
            'pesanGalat' => $pesanGalat,
            'bisaUbah' => Access::canPrincipal($principal, 'pengaturan_situs', 'U'),
        ]);
    }
}
