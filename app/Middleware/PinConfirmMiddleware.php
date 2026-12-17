<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Services\Auth;

final class PinConfirmMiddleware extends BaseMiddleware
{
    public function handle(Request $request, callable $next): Response
    {
        if (!Auth::needsPinReverification()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return Response::json([
                'status' => 'error',
                'code' => 'pin_required',
                'message' => 'Konfirmasi PIN diperlukan untuk melanjutkan aksi sensitif.',
            ], 403);
        }

        Flash::warning('Konfirmasi PIN diperlukan karena sesi berasal dari ingat perangkat.');
        $referer = (string) ($request->header('Referer') ?? '');
        $target = '/dashboard';
        if ($referer !== '') {
            $path = parse_url($referer, PHP_URL_PATH);
            if (is_string($path) && str_starts_with($path, '/') && !str_starts_with($path, '//')) {
                $target = $path;
            }
        }

        return Response::redirect($target);
    }
}
