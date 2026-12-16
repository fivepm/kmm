<?php

declare(strict_types=1);

use App\Core\Config;
use App\Services\PresensiTutupService;

require dirname(__DIR__) . '/vendor/autoload.php';

Config::load(dirname(__DIR__));
date_default_timezone_set((string) Config::get('app.timezone', 'Asia/Jakarta'));

$hasil = (new PresensiTutupService())->prosesSemua();

echo sprintf(
    "[%s] Sesi diproses: %d, Alpa dibuat: %d\n",
    date('Y-m-d H:i:s'),
    $hasil['sesi_diproses'],
    $hasil['alpa_dibuat']
);
