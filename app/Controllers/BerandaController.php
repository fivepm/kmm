<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Models\Event;

/**
 * Beranda peserta (layout navbar bawah). Bukan modul data peserta.
 */
final class BerandaController extends BaseController
{
    public function beranda(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $pesertaId = (int) ($principal['id'] ?? 0);
        $kelompokId = (int) ($principal['kelompok_id'] ?? 0);

        $modules = Config::get('modules', []);
        $routes = [
            ['route' => '/event', 'label' => 'Event', 'icon' => 'calendar', 'desc' => 'Jadwal pengajian dan event besar'],
            ['route' => '/izin', 'label' => 'Izin', 'icon' => 'file-text', 'desc' => 'Ajukan izin ketidakhadiran'],
            ['route' => '/tabungan', 'label' => 'Tabungan', 'icon' => 'piggy-bank', 'desc' => 'Saldo dan riwayat tabungan Anda'],
            ['route' => '/profil', 'label' => 'Profil/QR', 'icon' => 'qr-code', 'desc' => 'Data pribadi dan QR pribadi'],
        ];

        $quickLinks = [];
        foreach ($routes as $item) {
            $module = is_array($modules[$item['route']] ?? null) ? $modules[$item['route']] : [];
            $quickLinks[] = [
                'route' => $item['route'],
                'label' => $item['label'],
                'icon' => $item['icon'],
                'desc' => (string) ($module['description'] ?? $item['desc']),
            ];
        }

        return $this->render($request, 'peserta/beranda', [
            'pageTitle' => 'Beranda',
            'quickLinks' => $quickLinks,
            'eventMendatang' => Event::mendatangUntukPeserta($kelompokId, $pesertaId, 5),
        ], 'layouts/app_bottom_nav');
    }
}
