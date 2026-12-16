<?php

declare(strict_types=1);

use App\Core\Config;
use App\Models\LoginAttempt;

require dirname(__DIR__) . '/vendor/autoload.php';

Config::load(dirname(__DIR__));
date_default_timezone_set((string) Config::get('app.timezone', 'Asia/Jakarta'));

$days = 30;
$deleted = LoginAttempt::cleanupOlderThan($days);

echo sprintf(
    "[%s] login_attempts dibersihkan (> %d hari): %d baris\n",
    date('Y-m-d H:i:s'),
    $days,
    $deleted
);
