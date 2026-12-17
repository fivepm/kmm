<?php

declare(strict_types=1);

use App\Core\Config;
use App\Services\WaPengingatService;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Skrip ini hanya dapat dijalankan melalui CLI.\n";
    exit(1);
}

require dirname(__DIR__) . '/vendor/autoload.php';

Config::load(dirname(__DIR__));
date_default_timezone_set((string) Config::get('app.timezone', 'Asia/Jakarta'));

$hasil = (new WaPengingatService())->prosesHarian();

echo sprintf(
    "[%s] Pengingat event: %d, Pengingat deadline form: %d\n",
    date('Y-m-d H:i:s'),
    $hasil['event_antre'],
    $hasil['form_antre']
);
