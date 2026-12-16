<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Services\Access;
use App\Services\Auth;

final class ReadOnlyPembinaMiddleware extends BaseMiddleware
{
    public function handle(Request $request, callable $next): Response
    {
        $principal = Auth::principal();

        if ($principal !== null
            && $principal['type'] === 'user'
            && Access::isPembinaRole((string) $principal['role'])
            && !$request->isSafeMethod()
        ) {
            return $this->deny($request, 403, 'Akses Ditolak', 'Pembina hanya memiliki akses baca.');
        }

        return $next($request);
    }
}
