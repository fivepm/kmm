<?php

declare(strict_types=1);

use App\Core\Config;
use App\Services\Wa\WaGatewayFactory;
use App\Services\WaKirimService;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Skrip ini hanya dapat dijalankan melalui CLI.\n";
    exit(1);
}

require dirname(__DIR__) . '/vendor/autoload.php';

Config::load(dirname(__DIR__));
date_default_timezone_set((string) Config::get('app.timezone', 'Asia/Jakarta'));

$gateway = WaGatewayFactory::make();
$hasil = (new WaKirimService())->prosesBatch($gateway);

echo sprintf(
    "[%s] provider=%s dipulihkan=%d diklaim=%d terkirim=%d diulang=%d gagal=%d stop_cfg=%s\n",
    date('Y-m-d H:i:s'),
    $gateway->name(),
    $hasil['dipulihkan'],
    $hasil['diklaim'],
    $hasil['terkirim'],
    $hasil['diulang'],
    $hasil['gagal'],
    $hasil['dihentikan_konfigurasi'] ? 'ya' : 'tidak'
);
