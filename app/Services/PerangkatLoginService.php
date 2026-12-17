<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Models\PerangkatLogin;
use App\Models\Peserta;
use App\Models\Setting;
use App\Models\User;

final class PerangkatLoginService
{
    public static function cookieName(): string
    {
        return (string) Config::get('auth.remember.cookie_name', 'kmm_remember');
    }

    public static function masaBerlakuHari(string $ownerType): int
    {
        $key = $ownerType === 'peserta'
            ? 'ingat_perangkat_peserta_hari'
            : 'ingat_perangkat_user_hari';
        $default = $ownerType === 'peserta'
            ? (int) Config::get('auth.remember.default_peserta_days', 90)
            : (int) Config::get('auth.remember.default_user_days', 30);

        $val = (int) (Setting::get($key, (string) $default) ?? $default);

        return max(1, min(365, $val));
    }

    public function terbitkan(string $ownerType, int $ownerId, Request $request): void
    {
        $days = self::masaBerlakuHari($ownerType);
        $nowTs = time();
        $now = date('Y-m-d H:i:s', $nowTs);
        $expiresTs = $nowTs + ($days * 86400);
        $expiresAt = date('Y-m-d H:i:s', $expiresTs);

        $selector = bin2hex(random_bytes(16));
        $validator = bin2hex(random_bytes(32));
        $validatorHash = hash('sha256', $validator);

        $uaRingkas = self::ringkasUserAgent($request->userAgent());
        $ipSingkat = self::ringkasIp($request->ip());

        Database::transaction(function () use (
            $ownerType,
            $ownerId,
            $selector,
            $validatorHash,
            $uaRingkas,
            $ipSingkat,
            $now,
            $expiresAt,
            $request
        ): void {
            $id = PerangkatLogin::create([
                'owner_type' => $ownerType,
                'owner_id' => $ownerId,
                'selector' => $selector,
                'validator_hash' => $validatorHash,
                'user_agent' => $uaRingkas,
                'ip_singkat' => $ipSingkat,
                'created_at' => $now,
                'last_used_at' => $now,
                'expires_at' => $expiresAt,
                'absolute_expires_at' => $expiresAt,
            ]);

            AuditLog::catat(
                $ownerType,
                $ownerId,
                'auth',
                'perangkat.create',
                'perangkat_login',
                $id,
                null,
                [
                    'user_agent' => $uaRingkas,
                    'ip_singkat' => $ipSingkat,
                    'expires_at' => $expiresAt,
                ],
                'Token ingat perangkat dibuat',
                $request->ip(),
                $request->userAgent()
            );
        });

        self::setCookie($selector . '.' . $validator, $expiresTs);
    }

    /**
     * Memulihkan sesi dari cookie ingat perangkat bila valid.
     *
     * @return array{principal: array<string, mixed>, perangkat_id: int}|null
     */
    public function cobaMasukDariCookie(?Request $request = null): ?array
    {
        $rawCookie = $this->readRawCookie($request);
        if ($rawCookie === null) {
            return null;
        }

        $parsed = $this->parseCookie($rawCookie);
        if ($parsed === null) {
            self::clearCookie();
            return null;
        }

        [$selector, $validator] = $parsed;
        $row = PerangkatLogin::findBySelector($selector);
        if ($row === null) {
            self::clearCookie();
            return null;
        }

        $nowTs = time();
        $now = date('Y-m-d H:i:s', $nowTs);

        if ($row['revoked_at'] !== null) {
            self::clearCookie();
            return null;
        }

        $expiresTs = strtotime((string) $row['expires_at']);
        $absExpiresTs = strtotime((string) $row['absolute_expires_at']);
        if ($expiresTs === false || $absExpiresTs === false || $expiresTs <= $nowTs || $absExpiresTs <= $nowTs) {
            self::clearCookie();
            return null;
        }

        $ownerType = (string) $row['owner_type'];
        $ownerId = (int) $row['owner_id'];
        $principal = $this->resolveActivePrincipal($ownerType, $ownerId);
        if ($principal === null) {
            self::clearCookie();
            return null;
        }

        $incomingHash = hash('sha256', $validator);
        $ip = $request?->ip() ?? (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        $ua = $request?->userAgent() ?? (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $ipSingkat = self::ringkasIp($ip);

        if (hash_equals((string) $row['validator_hash'], $incomingHash)) {
            $newValidator = bin2hex(random_bytes(32));
            $newHash = hash('sha256', $newValidator);
            $days = self::masaBerlakuHari($ownerType);
            $newExpiresTs = min($nowTs + ($days * 86400), $absExpiresTs);
            $newExpiresAt = date('Y-m-d H:i:s', $newExpiresTs);

            Database::transaction(function () use (
                $row,
                $newHash,
                $now,
                $newExpiresAt,
                $ownerType,
                $ownerId,
                $ipSingkat,
                $ip,
                $ua
            ): void {
                PerangkatLogin::rotateValidator(
                    (int) $row['id'],
                    $newHash,
                    (string) $row['validator_hash'],
                    $now,
                    $newExpiresAt
                );

                AuditLog::catat(
                    $ownerType,
                    $ownerId,
                    'auth',
                    'perangkat.use',
                    'perangkat_login',
                    (int) $row['id'],
                    null,
                    [
                        'user_agent' => $row['user_agent'],
                        'ip_singkat' => $ipSingkat,
                    ],
                    'Sesi dipulihkan dari ingat perangkat',
                    $ip,
                    $ua
                );
            });

            self::setCookie($selector . '.' . $newValidator, $newExpiresTs);

            return [
                'principal' => $principal,
                'perangkat_id' => (int) $row['id'],
            ];
        }

        $prevHash = $row['prev_validator_hash'] !== null ? (string) $row['prev_validator_hash'] : '';
        $rotatedAt = $row['rotated_at'] !== null ? strtotime((string) $row['rotated_at']) : false;
        $graceSeconds = (int) Config::get('auth.remember.grace_seconds', 60);

        if (
            $prevHash !== ''
            && $rotatedAt !== false
            && ($nowTs - $rotatedAt) <= $graceSeconds
            && hash_equals($prevHash, $incomingHash)
        ) {
            PerangkatLogin::touchLastUsed((int) $row['id'], $now);

            return [
                'principal' => $principal,
                'perangkat_id' => (int) $row['id'],
            ];
        }

        Database::transaction(function () use ($ownerType, $ownerId, $row, $now, $ip, $ua): void {
            $revokedCount = PerangkatLogin::revokeAllForOwner($ownerType, $ownerId, $now);

            AuditLog::catat(
                $ownerType,
                $ownerId,
                'auth',
                'perangkat.reuse_detected',
                'perangkat_login',
                (int) $row['id'],
                null,
                ['jumlah_dicabut' => $revokedCount],
                'Terdeteksi pemakaian ulang token perangkat lama; seluruh perangkat dicabut',
                $ip,
                $ua
            );
        });

        self::clearCookie();

        return null;
    }

    public function cabutSaatIni(string $ownerType, int $ownerId, Request $request): void
    {
        $selector = self::currentSelector($request);
        if ($selector !== null) {
            $now = date('Y-m-d H:i:s');
            Database::transaction(function () use ($selector, $ownerType, $ownerId, $now, $request): void {
                $revokedId = PerangkatLogin::revokeBySelector($selector, $ownerType, $ownerId, $now);
                if ($revokedId !== null) {
                    AuditLog::catat(
                        $ownerType,
                        $ownerId,
                        'auth',
                        'perangkat.revoke',
                        'perangkat_login',
                        $revokedId,
                        null,
                        ['revoked_at' => $now],
                        'Perangkat dicabut saat logout',
                        $request->ip(),
                        $request->userAgent()
                    );
                }
            });
        }

        self::clearCookie();
    }

    /**
     * @param array<string, mixed> $principal
     * @return array<int, array<string, mixed>>
     */
    public function listAktif(array $principal): array
    {
        return PerangkatLogin::listAktifForOwner(
            (string) $principal['type'],
            (int) $principal['id'],
            date('Y-m-d H:i:s')
        );
    }

    /** @param array<string, mixed> $principal */
    public function cabutSatu(int $id, array $principal, Request $request): void
    {
        $ownerType = (string) $principal['type'];
        $ownerId = (int) $principal['id'];

        $row = PerangkatLogin::findByIdForOwner($id, $ownerType, $ownerId);
        if ($row === null || $row['revoked_at'] !== null) {
            throw new AccessDeniedException('Perangkat tidak ditemukan atau bukan milik Anda.');
        }

        $now = date('Y-m-d H:i:s');
        Database::transaction(function () use ($id, $ownerType, $ownerId, $row, $now, $request): void {
            PerangkatLogin::revokeById($id, $now);

            AuditLog::catat(
                $ownerType,
                $ownerId,
                'auth',
                'perangkat.revoke',
                'perangkat_login',
                $id,
                ['user_agent' => $row['user_agent'], 'ip_singkat' => $row['ip_singkat']],
                ['revoked_at' => $now],
                'Perangkat dicabut oleh pemilik',
                $request->ip(),
                $request->userAgent()
            );
        });

        $currentSelector = self::currentSelector($request);
        if ($currentSelector !== null && hash_equals((string) $row['selector'], $currentSelector)) {
            self::clearCookie();
        }
    }

    public static function cabutSemua(
        string $ownerType,
        int $ownerId,
        string $actorType,
        int $actorId,
        string $alasan,
        ?Request $request = null,
        bool $clearCookie = false
    ): int {
        $now = date('Y-m-d H:i:s');
        $jumlah = PerangkatLogin::revokeAllForOwner($ownerType, $ownerId, $now);

        if ($jumlah > 0) {
            AuditLog::catat(
                $actorType,
                $actorId,
                'auth',
                'perangkat.revoke_all',
                $ownerType === 'peserta' ? 'peserta' : 'users',
                $ownerId,
                ['jumlah_perangkat' => $jumlah],
                ['jumlah_perangkat' => 0],
                $alasan,
                $request?->ip(),
                $request?->userAgent()
            );
        }

        if ($clearCookie) {
            self::clearCookie();
        }

        return $jumlah;
    }

    public static function currentSelector(?Request $request = null): ?string
    {
        $name = self::cookieName();
        $raw = $request?->cookie($name) ?? ($_COOKIE[$name] ?? null);
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $parts = explode('.', $raw, 2);
        if (count($parts) !== 2 || preg_match('/^[a-f0-9]{32}$/', $parts[0]) !== 1) {
            return null;
        }

        return $parts[0];
    }

    public static function ringkasUserAgent(?string $ua): string
    {
        $ua = trim((string) $ua);
        if ($ua === '') {
            return 'Perangkat tidak diketahui';
        }

        $os = 'Perangkat Lain';
        if (stripos($ua, 'Android') !== false) {
            $os = 'Android';
        } elseif (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false) {
            $os = 'iOS';
        } elseif (stripos($ua, 'Windows') !== false) {
            $os = 'Windows';
        } elseif (stripos($ua, 'Mac OS') !== false || stripos($ua, 'Macintosh') !== false) {
            $os = 'macOS';
        } elseif (stripos($ua, 'Linux') !== false) {
            $os = 'Linux';
        }

        $browser = 'Browser';
        if (stripos($ua, 'Edg/') !== false) {
            $browser = 'Edge';
        } elseif (stripos($ua, 'OPR/') !== false || stripos($ua, 'Opera') !== false) {
            $browser = 'Opera';
        } elseif (stripos($ua, 'Chrome/') !== false && stripos($ua, 'Chromium') === false) {
            $browser = 'Chrome';
        } elseif (stripos($ua, 'Firefox/') !== false) {
            $browser = 'Firefox';
        } elseif (stripos($ua, 'Safari/') !== false && stripos($ua, 'Chrome/') === false) {
            $browser = 'Safari';
        }

        return mb_substr($browser . ' di ' . $os, 0, 255);
    }

    public static function ringkasIp(?string $ip): ?string
    {
        $ip = trim((string) $ip);
        if ($ip === '') {
            return null;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);
            return $parts[0] . '.' . $parts[1] . '.' . $parts[2] . '.0/24';
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = inet_pton($ip);
            if ($packed !== false) {
                $masked = substr($packed, 0, 6) . str_repeat("\0", 10);
                $formatted = inet_ntop($masked);
                if ($formatted !== false) {
                    return $formatted . '/48';
                }
            }
        }

        return mb_substr($ip, 0, 45);
    }

    private function readRawCookie(?Request $request): ?string
    {
        $name = self::cookieName();
        $raw = $request?->cookie($name) ?? ($_COOKIE[$name] ?? null);

        return is_string($raw) && $raw !== '' ? $raw : null;
    }

    /** @return array{0: string, 1: string}|null */
    private function parseCookie(string $raw): ?array
    {
        $parts = explode('.', $raw);
        if (count($parts) !== 2) {
            return null;
        }

        [$selector, $validator] = $parts;
        if (
            preg_match('/^[a-f0-9]{32}$/', $selector) !== 1
            || preg_match('/^[a-f0-9]{64}$/', $validator) !== 1
        ) {
            return null;
        }

        return [$selector, $validator];
    }

    /** @return array<string, mixed>|null */
    private function resolveActivePrincipal(string $ownerType, int $ownerId): ?array
    {
        if ($ownerType === 'user') {
            $row = User::findById($ownerId);
            if ($row === null || (int) $row['aktif'] !== 1 || !User::hasValidScope($row)) {
                return null;
            }
            return Auth::fromUserRow($row);
        }

        if ($ownerType === 'peserta') {
            $row = Peserta::findById($ownerId);
            if ($row === null || (int) $row['aktif'] !== 1) {
                return null;
            }
            return Auth::fromPesertaRow($row);
        }

        return null;
    }

    private static function setCookie(string $value, int $expiresTs): void
    {
        $name = self::cookieName();
        $_COOKIE[$name] = $value;

        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            $sessionConfig = Config::get('app.session', []);
            setcookie($name, $value, [
                'expires' => $expiresTs,
                'path' => '/',
                'domain' => '',
                'secure' => (bool) ($sessionConfig['secure'] ?? true),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }

    public static function clearCookie(): void
    {
        $name = self::cookieName();
        unset($_COOKIE[$name]);

        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            $sessionConfig = Config::get('app.session', []);
            setcookie($name, '', [
                'expires' => time() - 42000,
                'path' => '/',
                'domain' => '',
                'secure' => (bool) ($sessionConfig['secure'] ?? true),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }
}
