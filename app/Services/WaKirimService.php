<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Env;
use App\Models\Setting;
use App\Models\WaOutbox;
use App\Services\Wa\WaGateway;
use DateTimeImmutable;
use DateTimeZone;

final class WaKirimService
{
    private const MAX_PERCOBAAN = 3;
    private const STUCK_MINUTES = 5;

    private string $errorLogPath;

    public function __construct(?string $errorLogPath = null)
    {
        $this->errorLogPath = $errorLogPath ?? dirname(__DIR__, 2) . '/storage/logs/wa-error.log';
    }

    /**
     * Memproses satu batch pesan dari wa_outbox.
     *
     * @return array{dipulihkan: int, diklaim: int, terkirim: int, diulang: int, gagal: int, dihentikan_konfigurasi: bool}
     */
    public function prosesBatch(
        WaGateway $gateway,
        ?int $batchSize = null,
        ?int $jedaMin = null,
        ?int $jedaMax = null,
        int $maxExecutionSeconds = 48,
        ?DateTimeImmutable $now = null
    ): array {
        $tz = new DateTimeZone('Asia/Jakarta');
        $now = $now ?? new DateTimeImmutable('now', $tz);
        $nowStr = $now->format('Y-m-d H:i:s');

        $batch = $batchSize ?? max(1, min(50, (int) Env::get('WA_BATCH', '10')));
        $minDelay = $jedaMin ?? max(0, min(30, (int) Env::get('WA_JEDA_MIN', '3')));
        $maxDelay = $jedaMax ?? max($minDelay, min(60, (int) Env::get('WA_JEDA_MAX', '6')));

        $dipulihkan = WaOutbox::recoverStuck(self::STUCK_MINUTES, $nowStr);
        $rows = WaOutbox::claimBatch($batch, $nowStr);

        $stats = [
            'dipulihkan' => $dipulihkan,
            'diklaim' => count($rows),
            'terkirim' => 0,
            'diulang' => 0,
            'gagal' => 0,
            'dihentikan_konfigurasi' => false,
        ];

        $startTime = microtime(true);
        $totalRows = count($rows);

        foreach ($rows as $idx => $row) {
            $id = (int) $row['id'];

            if ((microtime(true) - $startTime) >= $maxExecutionSeconds) {
                for ($j = $idx; $j < $totalRows; $j++) {
                    WaOutbox::releaseToQueue((int) $rows[$j]['id'], null, $nowStr);
                }
                break;
            }

            $result = $gateway->send((string) $row['tujuan'], (string) $row['pesan']);

            if ($result->sukses) {
                WaOutbox::markSent($id, $result->providerMessageId, $nowStr);
                if (Setting::get('wa_config_error') !== null) {
                    Setting::simpan('wa_config_error', null, null);
                }
                $stats['terkirim']++;
            } elseif ($result->configError) {
                $errMsg = (string) ($result->error ?? 'Galat konfigurasi gateway.');
                WaOutbox::releaseToQueue($id, $errMsg, $nowStr);

                for ($j = $idx + 1; $j < $totalRows; $j++) {
                    WaOutbox::releaseToQueue((int) $rows[$j]['id'], null, $nowStr);
                }

                Setting::simpan('wa_config_error', $errMsg, null);
                $this->logError($id, $result->httpStatus, $errMsg);
                $stats['dihentikan_konfigurasi'] = true;
                break;
            } elseif ($result->retryable) {
                $percobaanBaru = (int) $row['percobaan'] + 1;
                $errMsg = (string) ($result->error ?? 'Galat sementara pengiriman.');
                $this->logError($id, $result->httpStatus, $errMsg);

                if ($percobaanBaru >= self::MAX_PERCOBAAN) {
                    WaOutbox::markFailed($id, $percobaanBaru, $errMsg, $nowStr);
                    $stats['gagal']++;
                } else {
                    $delaySec = $percobaanBaru === 1 ? 60 : 300;
                    if ($result->retryAfterSeconds !== null) {
                        $delaySec = max($delaySec, $result->retryAfterSeconds);
                    }
                    $jadwalBerikut = $now->modify('+' . $delaySec . ' seconds')->format('Y-m-d H:i:s');
                    WaOutbox::markRetry($id, $percobaanBaru, $jadwalBerikut, $errMsg, $nowStr);
                    $stats['diulang']++;
                }
            } else {
                $percobaanBaru = (int) $row['percobaan'] + 1;
                $errMsg = (string) ($result->error ?? 'Galat permanen pengiriman.');
                $this->logError($id, $result->httpStatus, $errMsg);
                WaOutbox::markFailed($id, $percobaanBaru, $errMsg, $nowStr);
                $stats['gagal']++;
            }

            if ($idx < $totalRows - 1 && $maxDelay > 0) {
                $sisaWaktu = $maxExecutionSeconds - (microtime(true) - $startTime);
                $jeda = random_int($minDelay, $maxDelay);
                if ($jeda > 0 && $sisaWaktu > $jeda) {
                    sleep($jeda);
                }
            }
        }

        return $stats;
    }

    private function logError(int $outboxId, ?int $httpStatus, string $error): void
    {
        $dir = dirname($this->errorLogPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $line = sprintf(
            "[%s] outbox_id=%d http=%s error=%s\n",
            date('Y-m-d H:i:s'),
            $outboxId,
            $httpStatus !== null ? (string) $httpStatus : '-',
            mb_substr($error, 0, 200)
        );
        @file_put_contents($this->errorLogPath, $line, FILE_APPEND | LOCK_EX);
    }
}
