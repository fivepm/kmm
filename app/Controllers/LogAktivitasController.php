<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Models\AuditLogModel;

final class LogAktivitasController extends BaseController
{
    public function index(Request $request): Response
    {
        $this->requirePrincipal();

        $filters = [
            'modul' => trim((string) $request->query('modul', '')),
            'aksi' => trim((string) $request->query('aksi', '')),
            'pelaku' => trim((string) $request->query('pelaku', '')),
            'dari' => trim((string) $request->query('dari', '')),
            'sampai' => trim((string) $request->query('sampai', '')),
        ];
        $page = max(1, (int) $request->query('page', 1));

        $daftar = AuditLogModel::paginate($filters, $page, 25);
        $modulList = AuditLogModel::daftarModul();

        return $this->render($request, 'log/index', [
            'pageTitle' => 'Log Aktivitas',
            'daftar' => $daftar,
            'filters' => $filters,
            'modulList' => $modulList,
        ]);
    }
}
