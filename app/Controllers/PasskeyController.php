<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Services\Access;
use App\Services\AccessDeniedException;
use App\Services\PasskeyService;
use App\Services\ValidasiException;

final class PasskeyController extends BaseController
{
    public function index(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $service = new PasskeyService();

        return $this->render($request, 'passkey/index', [
            'pageTitle' => 'Passkey (Biometrik)',
            'passkeys' => $service->listForPrincipal($principal),
            'isReadOnlyPembina' => Access::isPembinaRole((string) ($principal['role'] ?? '')),
        ]);
    }

    public function registerOptions(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        try {
            $result = (new PasskeyService())->mulaiRegistrasi($principal);
            return Response::json($result);
        } catch (ValidasiException $e) {
            return Response::json([
                'ok' => false,
                'code' => 'validation_error',
                'message' => $e->firstMessage(),
            ], 422);
        } catch (AccessDeniedException $e) {
            return Response::json([
                'ok' => false,
                'code' => 'forbidden',
                'message' => $e->getMessage(),
            ], 403);
        }
    }

    public function registerVerify(Request $request): Response
    {
        $principal = $this->requirePrincipal();

        try {
            $result = (new PasskeyService())->selesaikanRegistrasi($principal, $request->json(), $request);
            return Response::json($result);
        } catch (ValidasiException $e) {
            return Response::json([
                'ok' => false,
                'code' => 'validation_error',
                'message' => $e->firstMessage(),
            ], 422);
        } catch (AccessDeniedException $e) {
            return Response::json([
                'ok' => false,
                'code' => 'forbidden',
                'message' => $e->getMessage(),
            ], 403);
        }
    }

    public function destroy(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $id = (int) $request->param('id', 0);

        try {
            (new PasskeyService())->hapus($id, $principal, $request);
            Flash::add('success', 'Passkey berhasil dihapus.');
        } catch (AccessDeniedException $e) {
            if ($request->expectsJson()) {
                return Response::json([
                    'ok' => false,
                    'code' => 'forbidden',
                    'message' => $e->getMessage(),
                ], 403);
            }
            Flash::add('error', $e->getMessage());
            return Response::redirect('/passkey');
        }

        return Response::redirect('/passkey');
    }
}
