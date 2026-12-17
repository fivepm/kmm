<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Models\TabunganPengajuan;
use App\Services\Access;
use App\Services\Menu;
use App\Services\Scope;

final class DashboardController extends BaseController
{
    public function index(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $role = (string) ($principal['role'] ?? '');
        $scope = Scope::for($principal);

        if ($scope->isDesa()) {
            $scopeLabel = 'Seluruh kelompok';
        } elseif ($scope->isKelompokScoped()) {
            $scopeLabel = 'Kelompok: ' . (string) ($principal['kelompok_nama'] ?? '-');
        } else {
            $scopeLabel = 'Data pribadi';
        }

        $modules = Config::get('modules', []);
        $quickLinks = [];

        foreach (Menu::leafLinks(Menu::forRole($role)) as $leaf) {
            $route = $leaf['route'];
            if (in_array($route, ['/dashboard', '/profil', '/passkey'], true)) {
                continue;
            }

            $module = is_array($modules[$route] ?? null) ? $modules[$route] : [];
            $quickLinks[] = [
                'label' => $leaf['label'],
                'route' => $route,
                'icon' => (string) ($module['icon'] ?? 'file-text'),
                'description' => (string) ($module['description'] ?? ''),
                'phase' => (int) ($module['phase'] ?? 0),
            ];

            if (count($quickLinks) >= 6) {
                break;
            }
        }

        $stats = [];
        $desaId = (int) ($principal['desa_id'] ?? 1);
        $pdo = Database::pdo();

        if (Access::canPrincipal($principal, 'peserta', 'R')) {
            [$scopeSql, $scopeParams] = $scope->constrain('p.kelompok_id');
            $st = $pdo->prepare("SELECT COUNT(*) FROM peserta p JOIN kelompok k ON k.id = p.kelompok_id WHERE k.desa_id = ? AND p.aktif = 1 AND {$scopeSql}");
            $st->execute(array_merge([$desaId], $scopeParams));
            $stats[] = ['label' => 'Muda-Mudi Aktif', 'value' => (int) $st->fetchColumn(), 'icon' => 'users', 'active' => true];
        }
        if (Access::canPrincipal($principal, 'kelompok', 'R')) {
            [$scopeSql, $scopeParams] = $scope->constrain('id');
            $st = $pdo->prepare("SELECT COUNT(*) FROM kelompok WHERE desa_id = ? AND aktif = 1 AND {$scopeSql}");
            $st->execute(array_merge([$desaId], $scopeParams));
            $stats[] = ['label' => 'Kelompok Aktif', 'value' => (int) $st->fetchColumn(), 'icon' => 'layers', 'active' => false];
        }
        if (Access::canPrincipal($principal, 'event', 'R')) {
            $st = $pdo->prepare("SELECT COUNT(*) FROM events WHERE desa_id = ? AND status = 'terbuka'");
            $st->execute([$desaId]);
            $stats[] = ['label' => 'Event Terbuka', 'value' => (int) $st->fetchColumn(), 'icon' => 'calendar', 'active' => true];
        }
        if (Access::canPrincipal($principal, 'tabungan_pengajuan', 'R')) {
            $stats[] = ['label' => 'Pengajuan Tabungan', 'value' => TabunganPengajuan::countMenunggu($desaId), 'icon' => 'piggy-bank', 'active' => false];
        }

        return $this->render($request, 'dashboard/index', [
            'pageTitle' => 'Dashboard',
            'scopeLabel' => $scopeLabel,
            'roleLabel' => Access::roleLabel($role),
            'isPembina' => Access::isPembinaRole($role),
            'quickLinks' => $quickLinks,
            'stats' => $stats,
        ]);
    }
}
