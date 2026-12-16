<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;

final class CsrfMiddleware extends BaseMiddleware
{
    public function handle(Request $request, callable $next): Response
    {
        if ($request->isSafeMethod()) {
            return $next($request);
        }

        $token = $request->header('x-csrf-token');
        if ($token === null || $token === '') {
            $input = $request->input('_token');
            $token = is_string($input) ? $input : null;
        }

        if (!Csrf::validate($token)) {
            return $this->deny(
                $request,
                403,
                'Akses Ditolak',
                'Sesi keamanan tidak valid. Muat ulang halaman lalu coba lagi.',
                'csrf_invalid'
            );
        }

        return $next($request);
    }
}
