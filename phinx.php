<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->safeLoad();

$env = static function (string $key, string $default = ''): string {
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    if ($value === false || $value === null || $value === '') {
        return $default;
    }
    return (string) $value;
};

$db = [
    'adapter'   => 'mysql',
    'host'      => $env('DB_HOST', 'localhost'),
    'name'      => $env('DB_NAME', 'kmm'),
    'user'      => $env('DB_USER', 'root'),
    'pass'      => $env('DB_PASS', ''),
    'port'      => (int) $env('DB_PORT', '3306'),
    'charset'   => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
];

return [
    'paths' => [
        'migrations' => __DIR__ . '/db/migrations',
        'seeds'      => __DIR__ . '/db/seeds',
    ],
    'environments' => [
        'default_migration_table' => 'phinxlog',
        'default_environment'     => $env('APP_ENV', 'development') === 'production' ? 'production' : 'development',
        'development' => $db,
        'production'  => $db,
    ],
    'version_order' => 'creation',
];