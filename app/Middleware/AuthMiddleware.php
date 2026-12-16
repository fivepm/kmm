<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Services\Auth;

final class AuthMiddleware extends BaseMiddleware
{
    public function __construct(private ?string $type = null)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        $principal = Auth::principal();

        if ($principal === null) {
            if ($request->expectsJson()) {
                return Response::json([
                    'status' => 'error',
                    'code' => 'unauthenticated',
                    'message' => 'Silakan login terlebih dahulu.',
                ], 401);
            }

            return Response::redirect('/login');
        }

        if ($this->type !== null && $principal['type'] !== $this->type) {
            return $this->deny($request, 403, 'Akses Ditolak', 'Anda tidak memiliki akses ke halaman ini.');
        }

        return $next($request);
    }
}
