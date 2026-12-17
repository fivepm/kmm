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
            'modul' => trim((string) $request->queryParam('modul', '')),
            'aksi' => trim((string) $request->queryParam('aksi', '')),
            'pelaku' => trim((string) $request->queryParam('pelaku', '')),
            'dari' => trim((string) $request->queryParam('dari', '')),
            'sampai' => trim((string) $request->queryParam('sampai', '')),
        ];
        $page = max(1, (int) $request->queryParam('page', 1));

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
