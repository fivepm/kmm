<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class AuditLog
{
    /** Kunci yang tidak boleh masuk ke data_lama/data_baru. */
    private const SENSITIVE_KEYS = [
        'pin',
        'pin_hash',
        'password',
        'password_hash',
        'token',
        'qr_token',
        'qr_token_hash',
        'raw_token',
        'credential_id',
        'public_key',
        'selector',
        'validator',
        'validator_hash',
        'prev_validator_hash',
        'remember_token',
    ];

    /**
     * Satu-satunya pintu penulisan audit_logs. Wajib dipanggil di dalam
     * transaksi database yang sama dengan aksi yang dicatat.
     */
    public static function catat(
        string $actorType,
        ?int $actorId,
        string $modul,
        string $aksi,
        ?string $entitas = null,
        ?int $entitasId = null,
        ?array $dataLama = null,
        ?array $dataBaru = null,
        ?string $keterangan = null,
        ?string $ip = null,
        ?string $userAgent = null
    ): void {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO audit_logs
                (actor_type, actor_id, modul, aksi, entitas, entitas_id, data_lama, data_baru, keterangan, ip, user_agent, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $stmt->execute([
            $actorType,
            $actorId,
            $modul,
            $aksi,
            $entitas,
            $entitasId,
            self::encodeData($dataLama),
            self::encodeData($dataBaru),
            $keterangan !== null ? mb_substr($keterangan, 0, 255) : null,
            $ip,
            $userAgent !== null && $userAgent !== '' ? mb_substr($userAgent, 0, 255) : null,
            date('Y-m-d H:i:s'),
        ]);
    }

    private static function encodeData(?array $data): ?string
    {
        if ($data === null) {
            return null;
        }

        $safe = self::redact($data);
        return json_encode($safe, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @param array<string, mixed> $data */
    private static function redact(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            $keyLower = strtolower((string) $key);
            if (self::isSensitiveKey($keyLower)) {
                $result[$key] = '[redacted]';
                continue;
            }

            $result[$key] = is_array($value) ? self::redact($value) : $value;
        }

        return $result;
    }

    private static function isSensitiveKey(string $key): bool
    {
        if (in_array($key, self::SENSITIVE_KEYS, true)) {
            return true;
        }

        foreach (self::SENSITIVE_KEYS as $sensitive) {
            if (str_ends_with($key, '_' . $sensitive)) {
                return true;
            }
        }

        return false;
    }
}
