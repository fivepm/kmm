<?php

declare(strict_types=1);

namespace App\Core;

final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            $config = Config::get('app.session', []);
            session_name((string) ($config['name'] ?? 'kmm_session'));
            session_set_cookie_params([
                'lifetime' => (int) ($config['lifetime'] ?? 0),
                'path' => '/',
                'domain' => '',
                'secure' => (bool) ($config['secure'] ?? true),
                'httponly' => (bool) ($config['httponly'] ?? true),
                'samesite' => (string) ($config['samesite'] ?? 'Lax'),
            ]);
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
        }

        session_start();
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::start();
        return $_SESSION[$key] ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        self::start();
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        self::start();
        unset($_SESSION[$key]);
    }

    public static function regenerate(): void
    {
        self::start();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function destroy(): void
    {
        self::start();
        $_SESSION = [];

        if (PHP_SAPI !== 'cli' && !headers_sent() && ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'] ?: '/',
                'domain' => $params['domain'] ?? '',
                'secure' => (bool) ($params['secure'] ?? true),
                'httponly' => (bool) ($params['httponly'] ?? true),
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public static function id(): string
    {
        self::start();
        return (string) session_id();
    }

    /** Untuk pengujian: kosongkan isi sesi tanpa mengubah konfigurasi cookie. */
    public static function clear(): void
    {
        self::start();
        $_SESSION = [];
    }
}
