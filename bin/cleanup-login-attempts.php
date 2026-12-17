<?php

declare(strict_types=1);

use App\Core\Config;
use App\Models\LoginAttempt;
use App\Models\PerangkatLogin;

require dirname(__DIR__) . '/vendor/autoload.php';

Config::load(dirname(__DIR__));
date_default_timezone_set((string) Config::get('app.timezone', 'Asia/Jakarta'));

$days = 30;
$deleted = LoginAttempt::cleanupOlderThan($days);
$now = date('Y-m-d H:i:s');
$revokedCutoff = date('Y-m-d H:i:s', time() - ($days * 86400));
$deletedPerangkat = PerangkatLogin::cleanup($now, $revokedCutoff);

echo sprintf(
    "[%s] login_attempts dibersihkan (> %d hari): %d baris; perangkat_login dibersihkan: %d baris\n",
    $now,
    $days,
    $deleted,
    $deletedPerangkat
);
