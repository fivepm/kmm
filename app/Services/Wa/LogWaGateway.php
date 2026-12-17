<?php

declare(strict_types=1);

namespace App\Services\Wa;

use App\Services\NomorWa;
use App\Services\ValidasiException;

final class LogWaGateway implements WaGateway
{
    private string $logPath;

    public function __construct(?string $logPath = null)
    {
        $this->logPath = $logPath ?? dirname(__DIR__, 3) . '/storage/logs/wa.log';
    }

    public function name(): string
    {
        return 'log';
    }

    public function send(string $nomor, string $pesan): WaSendResult
    {
        try {
            $tujuan = NomorWa::normalisasi($nomor, 'Nomor tujuan');
        } catch (ValidasiException $e) {
            return WaSendResult::permanentFailure($e->getMessage());
        }

        if ($tujuan === null) {
            return WaSendResult::permanentFailure('Nomor tujuan kosong.');
        }

        $dir = dirname($this->logPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $messageId = 'log-' . bin2hex(random_bytes(6));
        $baris = sprintf(
            "[%s] [wa-log] id=%s tujuan=%s panjang=%d\n",
            date('Y-m-d H:i:s'),
            $messageId,
            $tujuan,
            mb_strlen($pesan)
        );
        @file_put_contents($this->logPath, $baris, FILE_APPEND | LOCK_EX);

        return WaSendResult::ok($messageId, 200);
    }
}
