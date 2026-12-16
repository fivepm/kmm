<?php

declare(strict_types=1);

namespace App\Core;

final class Config
{
    /** @var array<string, mixed> */
    private static array $items = [];

    private static bool $loaded = false;

    public static function load(string $root): void
    {
        if (!self::$loaded && class_exists(\Dotenv\Dotenv::class)) {
            \Dotenv\Dotenv::createImmutable($root)->safeLoad();
        }

        self::$items = [
            'app' => require $root . '/config/app.php',
            'database' => require $root . '/config/database.php',
            'auth' => require $root . '/config/auth.php',
            'permissions' => require $root . '/config/permissions.php',
            'menu' => require $root . '/config/menu.php',
            'modules' => require $root . '/config/modules.php',
        ];
        self::$loaded = true;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$items;

        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }
}
