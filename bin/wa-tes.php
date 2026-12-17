<?php

declare(strict_types=1);

use App\Core\Config;
use App\Services\NomorWa;
use App\Services\ValidasiException;
use App\Services\Wa\WaGatewayFactory;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Skrip ini hanya dapat dijalankan melalui CLI.\n";
    exit(1);
}

require dirname(__DIR__) . '/vendor/autoload.php';

Config::load(dirname(__DIR__));
date_default_timezone_set((string) Config::get('app.timezone', 'Asia/Jakarta'));

$argvList = $_SERVER['argv'] ?? [];
$nomorMentah = (string) ($argvList[1] ?? '');
$pesan = (string) ($argvList[2] ?? '');

if ($nomorMentah === '' || trim($pesan) === '') {
    fwrite(STDERR, "Pemakaian: php bin/wa-tes.php <nomor> \"<pesan>\"\n");
    exit(1);
}

try {
    $tujuan = NomorWa::normalisasi($nomorMentah, 'Nomor tujuan');
} catch (ValidasiException $e) {
    fwrite(STDERR, "Galat nomor: " . $e->getMessage() . "\n");
    exit(1);
}

if ($tujuan === null) {
    fwrite(STDERR, "Nomor tujuan tidak boleh kosong.\n");
    exit(1);
}

$gateway = WaGatewayFactory::make();
echo "Adapter aktif : " . $gateway->name() . "\n";
echo "Nomor tujuan  : " . $tujuan . "\n";
echo "Panjang pesan : " . mb_strlen($pesan) . " karakter\n";
echo "Ketik 'ya' untuk mengirim tepat satu pesan percobaan: ";

$konfirmasi = strtolower(trim((string) fgets(STDIN)));
if ($konfirmasi !== 'ya') {
    echo "Pengiriman dibatalkan.\n";
    exit(0);
}

$hasil = $gateway->send($tujuan, $pesan);
if ($hasil->sukses) {
    echo sprintf(
        "[BERHASIL] HTTP=%d message_id=%s\n",
        $hasil->httpStatus ?? 200,
        $hasil->providerMessageId ?? '(tidak ada)'
    );
    exit(0);
}

fwrite(
    STDERR,
    sprintf(
        "[GAGAL] HTTP=%s retryable=%s config_error=%s galat=%s\n",
        $hasil->httpStatus !== null ? (string) $hasil->httpStatus : '-',
        $hasil->retryable ? 'ya' : 'tidak',
        $hasil->configError ? 'ya' : 'tidak',
        $hasil->error ?? 'Tidak diketahui'
    )
);
exit(1);
