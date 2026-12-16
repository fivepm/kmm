<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Services\Access;
use App\Services\Auth;

final class RoleMiddleware extends BaseMiddleware
{
    public function __construct(private string $resource, private string $action)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        $principal = Auth::principal();

        if ($principal === null) {
            return (new AuthMiddleware())->handle($request, $next);
        }

        if (!Access::canPrincipal($principal, $this->resource, $this->action)) {
            return $this->deny($request, 403, 'Akses Ditolak', 'Anda tidak memiliki akses ke halaman ini.');
        }

        return $next($request);
    }
}
