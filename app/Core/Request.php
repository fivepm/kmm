<?php

declare(strict_types=1);

namespace App\Core;

final class Request
{
    /** @var array<string, mixed>|null */
    private ?array $jsonCache = null;

    /** @var array<string, string> */
    private array $params = [];

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, string> $headers
     * @param array<string, mixed> $cookies
     * @param array<string, mixed> $files
     */
    public function __construct(
        private string $method,
        private string $path,
        private array $query = [],
        private array $post = [],
        private array $headers = [],
        private string $rawBody = '',
        private string $ip = '127.0.0.1',
        private string $userAgent = '',
        private array $cookies = [],
        private array $files = []
    ) {
        $this->method = strtoupper($method);
        $this->path = self::normalizePath($path);

        $normalizedHeaders = [];
        foreach ($headers as $name => $value) {
            $normalizedHeaders[strtolower((string) $name)] = (string) $value;
        }
        $this->headers = $normalizedHeaders;
    }

    public static function fromGlobals(): self
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $path = is_string($uri) ? $uri : '/';

        $headers = [];
        if (function_exists('getallheaders')) {
            $rawHeaders = getallheaders();
            if (is_array($rawHeaders)) {
                $headers = $rawHeaders;
            }
        }

        foreach ($_SERVER as $key => $value) {
            if (str_starts_with((string) $key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr((string) $key, 5)));
                if (!array_key_exists($name, array_change_key_case($headers, CASE_LOWER))) {
                    $headers[$name] = (string) $value;
                }
            }
        }

        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }

        return new self(
            (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            $path,
            $_GET,
            $_POST,
            $headers,
            (string) file_get_contents('php://input'),
            (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'),
            (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
            $_COOKIE,
            $_FILES
        );
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, string> $headers
     */
    public static function create(
        string $method,
        string $path,
        array $input = [],
        array $headers = [],
        string $ip = '127.0.0.1',
        string $userAgent = 'TestAgent',
        array $files = []
    ): self {
        $method = strtoupper($method);
        $query = [];
        $post = [];
        $rawBody = '';

        if (in_array($method, ['GET', 'HEAD'], true)) {
            $query = $input;
        } else {
            $post = $input;
            $rawBody = json_encode($input, JSON_UNESCAPED_UNICODE) ?: '';
        }

        return new self($method, $path, $query, $post, $headers, $rawBody, $ip, $userAgent, [], $files);
    }

    public static function normalizePath(string $path): string
    {
        $trimmed = trim($path, '/');
        return $trimmed === '' ? '/' : '/' . $trimmed;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    /** @return array<string, string> */
    public function params(): array
    {
        return $this->params;
    }

    public function param(string $key, mixed $default = null): mixed
    {
        return $this->params[$key] ?? $default;
    }

    /** @param array<string, string> $params */
    public function withRouteParams(array $params): self
    {
        $clone = clone $this;
        $clone->params = $params;

        return $clone;
    }

    /** @return array<string, mixed> */
    public function query(): array
    {
        return $this->query;
    }

    public function queryParam(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /** @return array<string, mixed> */
    public function post(): array
    {
        return $this->post;
    }

    /** @return array<string, mixed> */
    public function json(): array
    {
        if ($this->jsonCache !== null) {
            return $this->jsonCache;
        }

        if ($this->rawBody === '') {
            return $this->jsonCache = [];
        }

        $decoded = json_decode($this->rawBody, true);
        return $this->jsonCache = is_array($decoded) ? $decoded : [];
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->post)) {
            return $this->post[$key];
        }

        $json = $this->json();
        if (array_key_exists($key, $json)) {
            return $json[$key];
        }

        return $this->query[$key] ?? $default;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function ip(): string
    {
        return $this->ip;
    }

    public function userAgent(): string
    {
        return $this->userAgent;
    }

    public function cookie(string $key, mixed $default = null): mixed
    {
        return $this->cookies[$key] ?? $default;
    }

    public function file(string $key): mixed
    {
        return $this->files[$key] ?? null;
    }

    public function isAjax(): bool
    {
        return strtolower((string) $this->header('x-requested-with', '')) === 'xmlhttprequest';
    }

    public function expectsJson(): bool
    {
        if ($this->isAjax()) {
            return true;
        }

        $accept = strtolower((string) $this->header('accept', ''));
        if (str_contains($accept, 'application/json')) {
            return true;
        }

        $contentType = strtolower((string) $this->header('content-type', ''));
        return str_contains($contentType, 'application/json');
    }

    public function isSafeMethod(): bool
    {
        return in_array($this->method, ['GET', 'HEAD', 'OPTIONS'], true);
    }
}
