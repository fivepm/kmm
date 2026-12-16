<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\Setting;
use App\Services\Auth;
use App\Services\ValidasiException;
use RuntimeException;

abstract class BaseController
{
    /** @return array<string, mixed> */
    protected function prepareView(Request $request, array $data = []): array
    {
        $principal = Auth::principal();
        $settings = Setting::all();

        if (!isset($settings['nama_web']) || $settings['nama_web'] === null || $settings['nama_web'] === '') {
            $settings['nama_web'] = (string) Config::get('app.name', 'KMM');
        }

        $shared = [
            'principal' => $principal,
            'settings' => $settings,
            'flashes' => Flash::pull(),
            'csrfToken' => Csrf::token(),
            'currentPath' => $request->path(),
        ];

        View::share($shared);

        return array_merge($shared, $data);
    }

    /** @param array<string, mixed> $data */
    protected function render(Request $request, string $view, array $data = [], ?string $layout = null): Response
    {
        $prepared = $this->prepareView($request, $data);

        if ($layout === null) {
            $principal = $prepared['principal'] ?? null;
            $layout = (is_array($principal) && ($principal['type'] ?? '') === 'peserta')
                ? 'layouts/app_bottom_nav'
                : 'layouts/app_sidebar';
        }

        return Response::html(View::render($view, $prepared, $layout));
    }

    /** @return array<string, mixed> */
    protected function requirePrincipal(): array
    {
        $principal = Auth::principal();

        if ($principal === null) {
            throw new RuntimeException('Prinsipal tidak terautentikasi.');
        }

        return $principal;
    }

    /** Respons 403 yang konsisten untuk HTML maupun JSON. */
    protected function deny(Request $request, string $message = 'Anda tidak memiliki akses ke data ini.'): Response
    {
        if ($request->expectsJson()) {
            return Response::json(['status' => 'error', 'code' => 'forbidden', 'message' => $message], 403);
        }

        return Response::html(View::errorPage(403, 'Akses Ditolak', $message), 403);
    }

    /** Respons 404 yang konsisten untuk HTML maupun JSON. */
    protected function notFound(Request $request, string $message = 'Data tidak ditemukan.'): Response
    {
        if ($request->expectsJson()) {
            return Response::json(['status' => 'error', 'code' => 'not_found', 'message' => $message], 404);
        }

        return Response::html(View::errorPage(404, 'Data Tidak Ditemukan', $message), 404);
    }

    protected function intParam(Request $request, string $name, int $default = 0): int
    {
        $value = $request->param($name, $default);

        return is_scalar($value) && ctype_digit((string) $value) ? (int) $value : $default;
    }

    /** Validasi pada service melempar exception; pengguna melihat halaman 422. */
    protected function validasiErrorResponse(Request $request, ValidasiException $exception): Response
    {
        if ($request->expectsJson()) {
            return Response::json([
                'status' => 'error',
                'code' => 'validasi',
                'message' => $exception->getMessage(),
                'errors' => $exception->errors(),
            ], 422);
        }

        return Response::html(View::errorPage(422, 'Data Tidak Valid', $exception->getMessage()), 422);
    }
}
