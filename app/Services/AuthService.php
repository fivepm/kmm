<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Models\LoginAttempt;
use App\Models\Peserta;
use App\Models\User;

final class AuthService
{
    public function __construct(private ?LoginThrottle $throttle = null)
    {
        $this->throttle ??= new LoginThrottle();
    }

    /**
     * @return array<string, mixed>
     */
    public function submitQr(string $rawToken, Request $request): array
    {
        $rawToken = trim($rawToken);
        $hash = QrToken::hash($rawToken);
        $ip = $request->ip();

        if ($rawToken === '') {
            $this->throttle->recordFailure($ip, null);
            return $this->error('qr_invalid', 'QR tidak dikenali atau akun tidak aktif.');
        }

        if ($this->throttle->tooManyFailures($ip)) {
            return $this->error('rate_limited', 'Terlalu banyak percobaan. Coba lagi beberapa saat lagi.');
        }

        $peserta = Peserta::findByQrHash($hash);
        if ($peserta !== null) {
            if ((int) $peserta['aktif'] !== 1) {
                $this->throttle->recordFailure($ip, $hash);
                return $this->error('qr_invalid', 'QR tidak dikenali atau akun tidak aktif.');
            }

            $principal = Auth::fromPesertaRow($peserta);
            $now = date('Y-m-d H:i:s');

            Database::transaction(function () use ($peserta, $ip, $request, $now): void {
                LoginAttempt::record($ip, (string) $peserta['qr_token_hash'], true);
                AuditLog::catat(
                    'peserta',
                    (int) $peserta['id'],
                    'auth',
                    'login',
                    'peserta',
                    (int) $peserta['id'],
                    null,
                    ['login_at' => $now],
                    'Login peserta via QR berhasil',
                    $ip,
                    $request->userAgent()
                );
            });

            Auth::start($principal);
            \App\Core\Session::put('peserta_qr_raw', $rawToken);
            (new PerangkatLoginService())->terbitkan('peserta', (int) $peserta['id'], $request);

            return [
                'ok' => true,
                'code' => 'qr_valid',
                'message' => 'Login berhasil.',
                'next' => 'beranda',
                'redirect' => '/beranda',
            ];
        }

        $user = User::findByQrHash($hash);
        if ($user !== null) {
            if ((int) $user['aktif'] !== 1 || !User::hasValidScope($user)) {
                $this->throttle->recordFailure($ip, $hash);
                return $this->error('qr_invalid', 'QR tidak dikenali atau akun tidak aktif.');
            }

            $pendingKey = (string) Config::get('auth.pending_key', '_auth_pending');
            Session::put($pendingKey, [
                'user_id' => (int) $user['id'],
                'qr_hash' => $hash,
                'expires_at' => time() + (int) Config::get('auth.pending_ttl', 300),
            ]);

            $belumPunyaPin = $user['pin_hash'] === null || (string) $user['pin_hash'] === '';

            return [
                'ok' => true,
                'code' => 'qr_valid',
                'message' => $belumPunyaPin
                    ? 'QR valid. Buat PIN Anda untuk masuk pertama kali.'
                    : 'QR valid. Masukkan PIN Anda.',
                'next' => $belumPunyaPin ? 'buat_pin' : 'pin',
            ];
        }

        $this->throttle->recordFailure($ip, $hash);
        return $this->error('qr_invalid', 'QR tidak dikenali atau akun tidak aktif.');
    }

    /**
     * @return array<string, mixed>
     */
    public function submitPin(string $pin, Request $request): array
    {
        $ip = $request->ip();
        $pendingKey = (string) Config::get('auth.pending_key', '_auth_pending');
        $pending = Session::get($pendingKey);

        if (!is_array($pending) || !isset($pending['user_id'], $pending['expires_at'], $pending['qr_hash'])) {
            return $this->error('pending_expired', 'Sesi login kedaluwarsa. Silakan pindai QR kembali.');
        }

        if (time() > (int) $pending['expires_at']) {
            Session::forget($pendingKey);
            return $this->error('pending_expired', 'Sesi login kedaluwarsa. Silakan pindai QR kembali.');
        }

        $pinLength = (int) Config::get('auth.pin_length', 6);
        if (!preg_match('/^\d{' . $pinLength . '}$/', $pin)) {
            return $this->error('pin_format', 'PIN harus ' . $pinLength . ' digit angka.');
        }

        if ($this->throttle->tooManyFailures($ip)) {
            return $this->error('rate_limited', 'Terlalu banyak percobaan. Coba lagi beberapa saat lagi.');
        }

        $user = User::findById((int) $pending['user_id']);
        if ($user === null || (int) $user['aktif'] !== 1 || !User::hasValidScope($user)) {
            Session::forget($pendingKey);
            return $this->error('qr_invalid', 'QR tidak dikenali atau akun tidak aktif.');
        }

        if ($user['pin_hash'] === null || (string) $user['pin_hash'] === '') {
            return [
                'ok' => false,
                'code' => 'pin_belum_dibuat',
                'message' => 'Akun ini belum memiliki PIN. Buat PIN terlebih dahulu.',
                'next' => 'buat_pin',
            ];
        }

        $nowTs = time();
        $lockedUntilTs = $user['locked_until'] !== null ? strtotime((string) $user['locked_until']) : null;

        if ($lockedUntilTs !== null && $lockedUntilTs > $nowTs) {
            return $this->lockedError($lockedUntilTs);
        }

        if ($lockedUntilTs !== null && $lockedUntilTs <= $nowTs) {
            User::resetLock((int) $user['id']);
            $user['failed_pin_attempts'] = 0;
            $user['locked_until'] = null;
        }

        if (!password_verify($pin, (string) $user['pin_hash'])) {
            $attempts = (int) $user['failed_pin_attempts'] + 1;
            $maxAttempts = (int) Config::get('auth.max_pin_attempts', 5);
            $lockedUntil = null;

            if ($attempts >= $maxAttempts) {
                $lockedUntilTs = $nowTs + ((int) Config::get('auth.lock_minutes', 15) * 60);
                $lockedUntil = date('Y-m-d H:i:s', $lockedUntilTs);
            }

            Database::transaction(function () use ($user, $attempts, $lockedUntil, $ip, $pending): void {
                User::updateFailedPin((int) $user['id'], $attempts, $lockedUntil);
                LoginAttempt::record($ip, (string) $pending['qr_hash'], false);
            });

            if ($lockedUntil !== null) {
                return $this->lockedError($lockedUntilTs);
            }

            $remaining = max(0, $maxAttempts - $attempts);
            return [
                'ok' => false,
                'code' => 'pin_salah',
                'message' => 'PIN salah. Sisa percobaan: ' . $remaining . '.',
                'attempts_left' => $remaining,
            ];
        }

        $principal = Auth::fromUserRow($user);
        $loginAt = date('Y-m-d H:i:s');

        Database::transaction(function () use ($user, $ip, $pending, $request, $loginAt): void {
            User::markLoginSuccess((int) $user['id'], $loginAt);
            LoginAttempt::record($ip, (string) $pending['qr_hash'], true);
            AuditLog::catat(
                'user',
                (int) $user['id'],
                'auth',
                'login',
                'users',
                (int) $user['id'],
                null,
                ['last_login_at' => $loginAt],
                'Login berhasil',
                $ip,
                $request->userAgent()
            );
        });

        Session::forget($pendingKey);
        Auth::start($principal, true);
        (new PerangkatLoginService())->terbitkan('user', (int) $user['id'], $request);

        return [
            'ok' => true,
            'code' => 'login',
            'message' => 'Login berhasil.',
            'next' => 'dashboard',
            'redirect' => '/dashboard',
        ];
    }

    /**
     * PIN dibuat sendiri oleh pengguna saat login pertama (setelah QR valid)
     * atau setelah ketua desa mereset PIN.
     *
     * @return array<string, mixed>
     */
    public function buatPin(string $pin, string $konfirmasi, Request $request): array
    {
        $ip = $request->ip();
        $pendingKey = (string) Config::get('auth.pending_key', '_auth_pending');
        $pending = Session::get($pendingKey);

        if (!is_array($pending) || !isset($pending['user_id'], $pending['expires_at'], $pending['qr_hash'])) {
            return $this->error('pending_expired', 'Sesi login kedaluwarsa. Silakan pindai QR kembali.');
        }

        if (time() > (int) $pending['expires_at']) {
            Session::forget($pendingKey);
            return $this->error('pending_expired', 'Sesi login kedaluwarsa. Silakan pindai QR kembali.');
        }

        $pinLength = (int) Config::get('auth.pin_length', 6);
        if (preg_match('/^\d{' . $pinLength . '}$/', $pin) !== 1) {
            return $this->error('pin_format', 'PIN harus ' . $pinLength . ' digit angka.');
        }

        if ($pin !== $konfirmasi) {
            return $this->error('pin_konfirmasi', 'Konfirmasi PIN tidak sama. Ulangi.');
        }

        if ($this->throttle->tooManyFailures($ip)) {
            return $this->error('rate_limited', 'Terlalu banyak percobaan. Coba lagi beberapa saat lagi.');
        }

        $user = User::findById((int) $pending['user_id']);
        if ($user === null || (int) $user['aktif'] !== 1 || !User::hasValidScope($user)) {
            Session::forget($pendingKey);
            return $this->error('qr_invalid', 'QR tidak dikenali atau akun tidak aktif.');
        }

        // Akun yang sudah punya PIN tidak boleh menimpanya hanya dengan QR.
        if ($user['pin_hash'] !== null && (string) $user['pin_hash'] !== '') {
            Session::forget($pendingKey);
            return $this->error('pin_sudah_ada', 'Akun ini sudah memiliki PIN. Masukkan PIN Anda.');
        }

        $principal = Auth::fromUserRow($user);
        $loginAt = date('Y-m-d H:i:s');

        Database::transaction(function () use ($user, $pin, $ip, $pending, $request, $loginAt): void {
            User::setPinHash((int) $user['id'], password_hash($pin, PASSWORD_DEFAULT));
            User::markLoginSuccess((int) $user['id'], $loginAt);
            LoginAttempt::record($ip, (string) $pending['qr_hash'], true);
            AuditLog::catat(
                'user',
                (int) $user['id'],
                'akun',
                'pin.buat',
                'users',
                (int) $user['id'],
                null,
                ['pin_dibuat' => true],
                'PIN dibuat sendiri oleh pengguna saat login',
                $ip,
                $request->userAgent()
            );
        });

        Session::forget($pendingKey);
        Auth::start($principal, true);
        (new PerangkatLoginService())->terbitkan('user', (int) $user['id'], $request);

        return [
            'ok' => true,
            'code' => 'login',
            'message' => 'PIN berhasil dibuat. Selamat datang.',
            'next' => 'dashboard',
            'redirect' => '/dashboard',
        ];
    }

    public function logout(Request $request): void
    {
        $principal = Auth::principal();

        if ($principal !== null) {
            $actorType = $principal['type'] === 'peserta' ? 'peserta' : 'user';
            $entitas = $actorType === 'peserta' ? 'peserta' : 'users';

            (new PerangkatLoginService())->cabutSaatIni($actorType, (int) $principal['id'], $request);

            Database::transaction(function () use ($principal, $actorType, $entitas, $request): void {
                AuditLog::catat(
                    $actorType,
                    (int) $principal['id'],
                    'auth',
                    'logout',
                    $entitas,
                    (int) $principal['id'],
                    null,
                    null,
                    'Logout',
                    $request->ip(),
                    $request->userAgent()
                );
            });
        } else {
            PerangkatLoginService::clearCookie();
        }

        Auth::logout();
    }

    /**
     * Verifikasi PIN ulang untuk aksi sensitif saat sesi berasal dari token ingat perangkat.
     *
     * @param array<string, mixed> $principal
     * @return array<string, mixed>
     */
    public function verifikasiPinUlang(string $pin, array $principal, Request $request): array
    {
        if (($principal['type'] ?? '') !== 'user') {
            return $this->error('forbidden', 'Verifikasi PIN hanya berlaku untuk akun non-peserta.');
        }

        $ip = $request->ip();
        if ($this->throttle->tooManyFailures($ip)) {
            return $this->error('rate_limited', 'Terlalu banyak percobaan. Coba lagi beberapa saat lagi.');
        }

        $pinLength = (int) Config::get('auth.pin_length', 6);
        if (preg_match('/^\d{' . $pinLength . '}$/', $pin) !== 1) {
            return $this->error('pin_format', 'PIN harus ' . $pinLength . ' digit angka.');
        }

        $user = User::findById((int) $principal['id']);
        if ($user === null || (int) $user['aktif'] !== 1 || !User::hasValidScope($user)) {
            return $this->error('akun_nonaktif', 'Akun tidak aktif.');
        }

        if ($user['pin_hash'] === null || (string) $user['pin_hash'] === '') {
            return $this->error('pin_belum_dibuat', 'Akun ini belum memiliki PIN.');
        }

        $nowTs = time();
        $lockedUntilTs = $user['locked_until'] !== null ? strtotime((string) $user['locked_until']) : null;
        if ($lockedUntilTs !== null && $lockedUntilTs > $nowTs) {
            return $this->lockedError($lockedUntilTs);
        }

        if ($lockedUntilTs !== null && $lockedUntilTs <= $nowTs) {
            User::resetLock((int) $user['id']);
            $user['failed_pin_attempts'] = 0;
        }

        if (!password_verify($pin, (string) $user['pin_hash'])) {
            $attempts = (int) $user['failed_pin_attempts'] + 1;
            $maxAttempts = (int) Config::get('auth.max_pin_attempts', 5);
            $lockedUntil = null;

            if ($attempts >= $maxAttempts) {
                $lockedUntilTs = $nowTs + ((int) Config::get('auth.lock_minutes', 15) * 60);
                $lockedUntil = date('Y-m-d H:i:s', $lockedUntilTs);
            }

            Database::transaction(function () use ($user, $attempts, $lockedUntil, $ip): void {
                User::updateFailedPin((int) $user['id'], $attempts, $lockedUntil);
                LoginAttempt::record($ip, (string) $user['qr_token_hash'], false);
            });

            if ($lockedUntil !== null) {
                return $this->lockedError($lockedUntilTs);
            }

            $remaining = max(0, $maxAttempts - $attempts);
            return [
                'ok' => false,
                'code' => 'pin_salah',
                'message' => 'PIN salah. Sisa percobaan: ' . $remaining . '.',
                'attempts_left' => $remaining,
            ];
        }

        Database::transaction(function () use ($user, $ip, $request): void {
            User::resetLock((int) $user['id']);
            AuditLog::catat(
                'user',
                (int) $user['id'],
                'auth',
                'pin.reverify',
                'users',
                (int) $user['id'],
                null,
                ['verified_at' => date('Y-m-d H:i:s')],
                'Verifikasi PIN ulang untuk aksi sensitif berhasil',
                $ip,
                $request->userAgent()
            );
        });

        Auth::markPinVerified();

        return [
            'ok' => true,
            'code' => 'pin_verified',
            'message' => 'PIN terverifikasi.',
        ];
    }

    /** @return array<string, mixed> */
    private function lockedError(int $lockedUntilTs): array
    {
        $until = date('Y-m-d H:i:s', $lockedUntilTs);
        $maxAttempts = (int) Config::get('auth.max_pin_attempts', 5);
        return [
            'ok' => false,
            'code' => 'akun_terkunci',
            'message' => 'Akun terkunci sementara karena ' . $maxAttempts . ' kali PIN salah. Hubungi Ketua KMM Desa untuk reset PIN.',
            'reset_pin' => true,
            'locked_until' => $until,
        ];
    }

    /** @return array<string, mixed> */
    private function error(string $code, string $message): array
    {
        return [
            'ok' => false,
            'code' => $code,
            'message' => $message,
        ];
    }
}
