<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

final class App
{
    private Router $router;

    public function __construct(private string $root)
    {
        Config::load($root);
        date_default_timezone_set((string) Config::get('app.timezone', 'Asia/Jakarta'));
        if (!Config::get('app.debug')) {
            ini_set('display_errors', '0');
            ini_set('display_startup_errors', '0');
        }
        Session::start();

        $this->router = new Router();
        $routes = require $root . '/config/routes.php';
        $routes($this->router);
    }

    public function handle(Request $request): Response
    {
        if ($request->expectsJson()) {
            ini_set('display_errors', '0');
        }

        try {
            return $this->router->dispatch($request);
        } catch (Throwable $exception) {
            $this->logException($exception);
            $message = Config::get('app.debug')
                ? $exception->getMessage()
                : 'Terjadi kesalahan pada server.';

            if ($request->expectsJson()) {
                return Response::json([
                    'status' => 'error',
                    'code' => 'server_error',
                    'message' => $message,
                ], 500);
            }

            return Response::html(View::errorPage(500, 'Kesalahan Server', $message), 500);
        }
    }

    private function logException(Throwable $exception): void
    {
        $dir = $this->root . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $line = sprintf(
            "[%s] %s: %s in %s:%d\n",
            date('Y-m-d H:i:s'),
            $exception::class,
            $exception->getMessage(),
            $exception->getFile(),
            $exception->getLine()
        );

        @file_put_contents($dir . '/app.log', $line, FILE_APPEND | LOCK_EX);
    }
}
