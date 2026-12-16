<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Services\Access;
use App\Services\Scope;

final class PlaceholderController extends BaseController
{
    public function show(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $path = $request->path();
        $role = (string) ($principal['role'] ?? '');
        $scope = Scope::for($principal);
        $modules = Config::get('modules', []);
        $module = is_array($modules[$path] ?? null) ? $modules[$path] : [];

        $scopeLabel = match (true) {
            $scope->isDesa() => 'Seluruh kelompok',
            $scope->isKelompokScoped() => 'Kelompok: ' . (string) ($principal['kelompok_nama'] ?? '-'),
            default => 'Data pribadi',
        };

        return $this->render($request, 'dashboard/placeholder', [
            'pageTitle' => (string) ($module['title'] ?? 'Modul'),
            'moduleTitle' => (string) ($module['title'] ?? 'Modul'),
            'module' => $module,
            'roleLabel' => Access::roleLabel($role),
            'scopeLabel' => $scopeLabel,
            'isPembina' => Access::isPembinaRole($role),
        ]);
    }
}
