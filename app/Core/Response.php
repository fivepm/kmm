<?php

declare(strict_types=1);

namespace App\Core;

final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        private int $status = 200,
        private array $headers = [],
        private string $body = ''
    ) {
        $this->headers = array_merge(self::defaultSecurityHeaders(), $this->headers);
    }

    /** @return array<string, string> */
    public static function defaultSecurityHeaders(): array
    {
        return [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(self), microphone=(), geolocation=()',
            'Content-Security-Policy' => "default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; worker-src 'self'; manifest-src 'self'",
        ];
    }

    /** @param array<string, string> $headers */
    public static function html(string $body, int $status = 200, array $headers = []): self
    {
        return new self($status, array_merge(['Content-Type' => 'text/html; charset=UTF-8'], $headers), $body);
    }

    /** @param array<string, mixed> $data */
    public static function json(array $data, int $status = 200): self
    {
        $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return new self($status, ['Content-Type' => 'application/json; charset=UTF-8'], $body ?: '{}');
    }

    public static function redirect(string $location, int $status = 302): self
    {
        return new self($status, ['Location' => $location], '');
    }

    /**
     * Respons berkas biner (foto, logo, QRIS) dari storage privat.
     *
     * @param array<string, string> $headers
     */
    public static function file(string $body, string $contentType, int $status = 200, array $headers = []): self
    {
        return new self($status, array_merge([
            'Content-Type' => $contentType,
            'Content-Length' => (string) strlen($body),
            'X-Content-Type-Options' => 'nosniff',
        ], $headers), $body);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function send(): void
    {
        http_response_code($this->status);

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        echo $this->body;
    }
}
