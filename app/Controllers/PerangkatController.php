<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Services\Access;
use App\Services\AccessDeniedException;
use App\Services\Auth;
use App\Services\PerangkatLoginService;

final class PerangkatController extends BaseController
{
    public function index(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $service = new PerangkatLoginService();

        return $this->render($request, 'perangkat/index', [
            'pageTitle' => 'Perangkat Saya',
            'perangkatList' => $service->listAktif($principal),
            'currentSelector' => PerangkatLoginService::currentSelector($request),
            'isReadOnlyPembina' => Access::isPembinaRole((string) ($principal['role'] ?? '')),
        ]);
    }

    public function cabut(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = (int) $request->param('id', 0);

        try {
            (new PerangkatLoginService())->cabutSatu($id, $principal, $request);
            Flash::success('Perangkat berhasil dicabut.');
        } catch (AccessDeniedException $e) {
            if ($request->expectsJson()) {
                return Response::json([
                    'status' => 'error',
                    'code' => 'forbidden',
                    'message' => $e->getMessage(),
                ], 403);
            }

            Flash::error($e->getMessage());
            return Response::redirect('/perangkat');
        }

        return Response::redirect('/perangkat');
    }

    public function cabutSemua(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $ownerType = (string) $principal['type'];
        $ownerId = (int) $principal['id'];

        \App\Core\Database::transaction(function () use ($ownerType, $ownerId, $request): void {
            PerangkatLoginService::cabutSemua(
                $ownerType,
                $ownerId,
                $ownerType,
                $ownerId,
                'Pengguna keluar dari semua perangkat',
                $request,
                true
            );
        });

        Auth::logout();
        Flash::success('Anda telah keluar dari semua perangkat.');

        return Response::redirect('/login');
    }
}
