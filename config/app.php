<?php

declare(strict_types=1);

use App\Core\Env;

$appEnv = Env::get('APP_ENV', 'production');

return [
    'env' => $appEnv,
    'url' => rtrim(Env::get('APP_URL', 'http://localhost'), '/'),
    'timezone' => 'Asia/Jakarta',
    'name' => 'KMM',
    'debug' => $appEnv === 'development',
    'session' => [
        'name' => 'kmm_session',
        'httponly' => true,
        'secure' => $appEnv !== 'development',
        'samesite' => 'Lax',
        'lifetime' => 0,
    ],
];
