<?php

declare(strict_types=1);

namespace App\Core;

final class Csrf
{
    public static function token(): string
    {
        $key = (string) Config::get('auth.csrf_key', '_csrf_token');
        $token = Session::get($key);

        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            Session::put($key, $token);
        }

        return $token;
    }

    public static function regenerate(): string
    {
        $key = (string) Config::get('auth.csrf_key', '_csrf_token');
        $token = bin2hex(random_bytes(32));
        Session::put($key, $token);
        return $token;
    }

    public static function validate(?string $token): bool
    {
        $stored = self::token();

        return is_string($token) && $token !== '' && hash_equals($stored, $token);
    }
}
