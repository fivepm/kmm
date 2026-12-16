<?php

declare(strict_types=1);

namespace App\Core;

final class Flash
{
    public static function add(string $type, string $message): void
    {
        $key = (string) Config::get('auth.flash_key', '_flash');
        $all = Session::get($key, []);
        if (!is_array($all)) {
            $all = [];
        }
        $all[] = ['type' => $type, 'message' => $message];
        Session::put($key, $all);
    }

    public static function success(string $message): void
    {
        self::add('success', $message);
    }

    public static function error(string $message): void
    {
        self::add('error', $message);
    }

    public static function warning(string $message): void
    {
        self::add('warning', $message);
    }

    public static function info(string $message): void
    {
        self::add('info', $message);
    }

    /** @return array<int, array{type: string, message: string}> */
    public static function pull(): array
    {
        $key = (string) Config::get('auth.flash_key', '_flash');
        $all = Session::get($key, []);
        Session::forget($key);

        if (!is_array($all)) {
            return [];
        }

        return array_values($all);
    }
}
