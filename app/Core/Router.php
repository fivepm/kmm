<?php

declare(strict_types=1);

namespace App\Core;

use App\Middleware\AuthMiddleware;
use App\Middleware\BaseMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\GuestMiddleware;
use App\Middleware\MiddlewareInterface;
use App\Middleware\ReadOnlyPembinaMiddleware;
use App\Middleware\RoleMiddleware;
use RuntimeException;

final class Router
{
    /** @var array<int, array<string, mixed>> */
    private array $routes = [];

    /** @param array<int, mixed> $handler */
    public function add(string $method, string $path, array $handler, array $middleware = [], array $options = []): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'path' => Request::normalizePath($path),
            'handler' => $handler,
            'middleware' => $middleware,
            'options' => $options,
        ];
    }

    /**
     * @param array<int, mixed> $handler
     * @param array<int, string> $middleware
     * @param array<string, mixed> $options
     */
    public function get(string $path, array $handler, array $middleware = [], array $options = []): void
    {
        $this->add('GET', $path, $handler, $middleware, $options);
    }

    /**
     * @param array<int, mixed> $handler
     * @param array<int, string> $middleware
     * @param array<string, mixed> $options
     */
    public function post(string $path, array $handler, array $middleware = [], array $options = []): void
    {
        $this->add('POST', $path, $handler, $middleware, $options);
    }

    public function dispatch(Request $request): Response
    {
        $route = $this->match($request);

        if ($route === null) {
            if ($request->expectsJson()) {
                return Response::json([
                    'status' => 'error',
                    'code' => 'not_found',
                    'message' => 'Halaman tidak ditemukan.',
                ], 404);
            }

            return Response::html(
                View::errorPage(404, 'Halaman Tidak Ditemukan', 'Halaman yang Anda cari tidak tersedia.'),
                404
            );
        }

        $middleware = $this->buildMiddleware($request, $route);
        $handler = $route['handler'];

        $core = function (Request $req) use ($handler): Response {
            if (is_array($handler) && isset($handler[0], $handler[1]) && is_string($handler[0])) {
                $class = $handler[0];
                $method = (string) $handler[1];
                /** @var object $controller */
                $controller = new $class();
                $result = $controller->$method($req);
            } elseif (is_callable($handler)) {
                $result = $handler($req);
            } else {
                throw new RuntimeException('Handler route tidak valid.');
            }

            if (!$result instanceof Response) {
                throw new RuntimeException('Controller harus mengembalikan Response.');
            }

            return $result;
        };

        $pipeline = $core;
        foreach (array_reverse($middleware) as $mw) {
            $next = $pipeline;
            $pipeline = static fn (Request $req): Response => $mw->handle($req, $next);
        }

        return $pipeline($request);
    }

    /** @return array<string, mixed>|null */
    private function match(Request $request): ?array
    {
        foreach ($this->routes as $route) {
            if ($route['method'] === $request->method() && $route['path'] === $request->path()) {
                return $route;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $route
     * @return array<int, MiddlewareInterface>
     */
    private function buildMiddleware(Request $request, array $route): array
    {
        $specs = $route['middleware'];

        if (!$request->isSafeMethod() && !in_array('csrf', $specs, true)) {
            array_unshift($specs, 'csrf');
        }

        $hasAuth = false;
        foreach ($specs as $spec) {
            if ($spec === 'auth' || str_starts_with((string) $spec, 'auth:')) {
                $hasAuth = true;
                break;
            }
        }

        if ($hasAuth && empty($route['options']['allow_pembina_write']) && !in_array('readonly', $specs, true)) {
            $specs[] = 'readonly';
        }

        return array_map(fn (string $spec): MiddlewareInterface => $this->makeMiddleware($spec), $specs);
    }

    private function makeMiddleware(string $spec): MiddlewareInterface
    {
        if ($spec === 'guest') {
            return new GuestMiddleware();
        }

        if ($spec === 'auth') {
            return new AuthMiddleware();
        }

        if (str_starts_with($spec, 'auth:')) {
            return new AuthMiddleware(substr($spec, 5));
        }

        if (str_starts_with($spec, 'can:')) {
            [$resource, $action] = array_pad(explode(',', substr($spec, 4), 2), 2, '');
            return new RoleMiddleware($resource, $action);
        }

        if ($spec === 'csrf') {
            return new CsrfMiddleware();
        }

        if ($spec === 'readonly') {
            return new ReadOnlyPembinaMiddleware();
        }

        throw new RuntimeException('Middleware tidak dikenal: ' . $spec);
    }
}
