<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;

abstract class BaseMiddleware implements MiddlewareInterface
{
    protected function deny(Request $request, int $status, string $title, string $message, string $code = 'forbidden'): Response
    {
        if ($request->expectsJson()) {
            return Response::json([
                'status' => 'error',
                'code' => $code,
                'message' => $message,
            ], $status);
        }

        return Response::html(View::errorPage($status, $title, $message), $status);
    }
}
