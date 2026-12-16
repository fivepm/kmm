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
}
