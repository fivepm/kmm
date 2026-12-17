<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\AuthService;
use App\Services\PasskeyService;

final class AuthController extends BaseController
{
    public function showLogin(Request $request): Response
    {
        $data = $this->prepareView($request, [
            'pageTitle' => 'Masuk',
            'bodyClass' => 'page-auth',
        ]);

        return Response::html(View::render('auth/login', $data, 'layouts/auth'));
    }

    public function showPin(Request $request): Response
    {
        return Response::redirect('/login');
    }

    public function qr(Request $request): Response
    {
        $service = new AuthService();
        $result = $service->submitQr((string) $request->input('token', ''), $request);

        if ($result['ok']) {
            $next = (string) ($result['next'] ?? 'beranda');

            if ($next === 'pin' || $next === 'buat_pin') {
                return Response::json([
                    'status' => 'success',
                    'code' => 'qr_valid',
                    'message' => (string) $result['message'],
                    'next' => $next,
                ]);
            }

            return Response::json([
                'status' => 'success',
                'code' => 'qr_valid',
                'message' => (string) $result['message'],
                'next' => 'beranda',
                'redirect' => (string) ($result['redirect'] ?? '/beranda'),
            ]);
        }

        return Response::json([
            'status' => 'error',
            'code' => (string) $result['code'],
            'message' => (string) $result['message'],
        ], $this->errorStatus((string) $result['code']));
    }

    public function buatPin(Request $request): Response
    {
        $service = new AuthService();
        $result = $service->buatPin(
            (string) $request->input('pin', ''),
            (string) $request->input('pin_konfirmasi', ''),
            $request
        );

        if ($result['ok']) {
            return Response::json([
                'status' => 'success',
                'code' => 'login',
                'message' => (string) $result['message'],
                'next' => 'dashboard',
                'redirect' => (string) ($result['redirect'] ?? '/dashboard'),
            ]);
        }

        $payload = [
            'status' => 'error',
            'code' => (string) $result['code'],
            'message' => (string) $result['message'],
        ];

        if (isset($result['next'])) {
            $payload['next'] = (string) $result['next'];
        }

        return Response::json($payload, $this->errorStatus((string) $result['code']));
    }

    public function pin(Request $request): Response
    {
        $service = new AuthService();
        $result = $service->submitPin((string) $request->input('pin', ''), $request);

        if ($result['ok']) {
            return Response::json([
                'status' => 'success',
                'code' => 'login',
                'message' => (string) $result['message'],
                'next' => 'dashboard',
                'redirect' => (string) ($result['redirect'] ?? '/dashboard'),
            ]);
        }

        $payload = [
            'status' => 'error',
            'code' => (string) $result['code'],
            'message' => (string) $result['message'],
            'reset_pin' => (bool) ($result['reset_pin'] ?? false),
        ];

        if (isset($result['attempts_left'])) {
            $payload['attempts_left'] = (int) $result['attempts_left'];
        }

        if (isset($result['locked_until'])) {
            $payload['locked_until'] = (string) $result['locked_until'];
        }

        return Response::json($payload, $this->errorStatus((string) $result['code']));
    }

    public function logout(Request $request): Response
    {
        $service = new AuthService();
        $service->logout($request);
        Flash::success('Anda telah keluar.');

        return Response::redirect('/login');
    }

    public function verifikasiPin(Request $request): Response
    {
        $principal = $this->requirePrincipal();
        $result = (new AuthService())->verifikasiPinUlang(
            (string) $request->input('pin', ''),
            $principal,
            $request
        );

        if ($result['ok']) {
            return Response::json([
                'status' => 'success',
                'code' => (string) $result['code'],
                'message' => (string) $result['message'],
            ]);
        }

        $payload = [
            'status' => 'error',
            'code' => (string) $result['code'],
            'message' => (string) $result['message'],
        ];

        if (isset($result['attempts_left'])) {
            $payload['attempts_left'] = (int) $result['attempts_left'];
        }

        return Response::json($payload, $this->errorStatus((string) $result['code']));
    }

    public function passkeyOptions(Request $request): Response
    {
        $result = (new PasskeyService())->mulaiLogin($request);
        if ($result['ok']) {
            return Response::json([
                'status' => 'success',
                'ok' => true,
                'options' => $result['options'],
            ]);
        }

        return Response::json([
            'status' => 'error',
            'ok' => false,
            'code' => (string) $result['code'],
            'message' => (string) $result['message'],
        ], $this->errorStatus((string) $result['code']));
    }

    public function passkeyVerify(Request $request): Response
    {
        $result = (new PasskeyService())->selesaikanLogin($request->json(), $request);
        if ($result['ok']) {
            return Response::json([
                'status' => 'success',
                'ok' => true,
                'code' => (string) $result['code'],
                'message' => (string) $result['message'],
                'redirect' => (string) $result['redirect'],
            ]);
        }

        return Response::json([
            'status' => 'error',
            'ok' => false,
            'code' => (string) $result['code'],
            'message' => (string) $result['message'],
        ], $this->errorStatus((string) $result['code']));
    }

    private function errorStatus(string $code): int
    {
        return match ($code) {
            'rate_limited' => 429,
            'akun_terkunci' => 423,
            'forbidden' => 403,
            default => 422,
        };
    }
}
