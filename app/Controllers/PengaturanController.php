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

    public function simpanIngatPerangkat(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        try {
            (new PengaturanService())->simpanIngatPerangkat(
                (int) $request->input('ingat_perangkat_peserta_hari', 0),
                (int) $request->input('ingat_perangkat_user_hari', 0),
                $principal,
                $request
            );
        } catch (ValidasiException $exception) {
            return $this->renderSitus($request, $exception->errors(), $exception->getMessage());
        }

        Flash::success('Masa berlaku ingat perangkat diperbarui.');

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

        $size = (int) $request->queryParam('size', 0);
        if (in_array($size, [192, 512], true) && function_exists('imagecreatefrompng')) {
            $resized = $this->renderLogoPersegi($path, $size);
            if ($resized !== null) {
                return Response::file(
                    $resized,
                    'image/png',
                    200,
                    ['Cache-Control' => 'public, max-age=3600']
                );
            }
        }

        return Response::file(
            (string) file_get_contents($path),
            FotoService::mimeDariPath($path),
            200,
            ['Cache-Control' => 'public, max-age=3600']
        );
    }

    public function manifest(Request $request): Response
    {
        $settings = Setting::all();
        $appName = trim((string) ($settings['nama_web'] ?? ''));
        if ($appName === '') {
            $appName = 'Aplikasi Manajemen KMM';
        }

        $logoPath = (string) ($settings['logo_path'] ?? '');
        if ($logoPath !== '' && UploadGambar::pathAman($logoPath) !== null) {
            $v = substr(sha1($logoPath), 0, 8);
            $icons = [
                [
                    'src' => '/logo?v=' . $v . '&size=192',
                    'sizes' => '192x192',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src' => '/logo?v=' . $v . '&size=512',
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
            ];
        } else {
            $icons = [
                [
                    'src' => '/assets/icons/icon-192.png',
                    'sizes' => '192x192',
                    'type' => 'image/png',
                    'purpose' => 'any maskable',
                ],
                [
                    'src' => '/assets/icons/icon-512.png',
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'any maskable',
                ],
            ];
        }

        $payload = json_encode([
            'name' => $appName,
            'short_name' => mb_substr($appName, 0, 20),
            'description' => 'Sistem Manajemen KMM Desa & Kelompok',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => '#F8F7FC',
            'theme_color' => '#7C3AED',
            'lang' => 'id',
            'icons' => $icons,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return new Response(
            200,
            ['Content-Type' => 'application/manifest+json; charset=UTF-8'],
            $payload ?: '{}'
        );
    }

    private function renderLogoPersegi(string $path, int $size): ?string
    {
        $info = @getimagesize($path);
        if (!is_array($info) || $info[0] <= 0 || $info[1] <= 0) {
            return null;
        }

        $src = @imagecreatefrompng($path);
        if ($src === false) {
            return null;
        }

        $dst = imagecreatetruecolor($size, $size);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $size, $size, $transparent);
        imagealphablending($dst, true);

        $sw = (int) $info[0];
        $sh = (int) $info[1];
        $scale = min($size / $sw, $size / $sh);
        $dw = max(1, (int) round($sw * $scale));
        $dh = max(1, (int) round($sh * $scale));
        $dx = (int) floor(($size - $dw) / 2);
        $dy = (int) floor(($size - $dh) / 2);

        imagecopyresampled($dst, $src, $dx, $dy, 0, 0, $dw, $dh, $sw, $sh);

        ob_start();
        imagepng($dst);
        $png = (string) ob_get_clean();

        imagedestroy($src);
        imagedestroy($dst);

        return $png !== '' ? $png : null;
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
            'ingatPerangkatPesertaHari' => (int) (Setting::get('ingat_perangkat_peserta_hari', '90') ?? 90),
            'ingatPerangkatUserHari' => (int) (Setting::get('ingat_perangkat_user_hari', '30') ?? 30),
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
