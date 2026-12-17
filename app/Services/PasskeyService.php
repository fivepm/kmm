<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Models\LoginAttempt;
use App\Models\Passkey;
use App\Models\Peserta;
use App\Models\User;
use lbuchs\WebAuthn\Binary\ByteBuffer;
use lbuchs\WebAuthn\WebAuthn;
use lbuchs\WebAuthn\WebAuthnException;
use Throwable;

final class PasskeyService
{
    public function __construct(private ?LoginThrottle $throttle = null)
    {
        $this->throttle ??= new LoginThrottle();
    }

    /** @return array<int, array<string, mixed>> */
    public function listForPrincipal(array $principal): array
    {
        return Passkey::listForOwner((string) $principal['type'], (int) $principal['id']);
    }

    /**
     * @param array<string, mixed> $principal
     * @return array<string, mixed>
     */
    public function mulaiRegistrasi(array $principal): array
    {
        $this->assertBolehDaftar($principal);

        $ownerType = (string) $principal['type'];
        $ownerId = (int) $principal['id'];

        $existing = Passkey::listForOwner($ownerType, $ownerId);
        $excludeIds = $this->existingCredentialIds($ownerType, $ownerId);

        $webAuthn = $this->makeWebAuthn();
        $userHandle = $ownerType . ':' . $ownerId;
        $userName = $ownerType . '-' . $ownerId;
        $displayName = (string) ($principal['nama'] ?? $userName);

        $createArgs = $webAuthn->getCreateArgs(
            $userHandle,
            $userName,
            $displayName,
            60,
            'required',
            'required',
            null,
            $excludeIds
        );

        $challenge = $webAuthn->getChallenge();
        $this->storeChallenge('register', $challenge, [
            'owner_type' => $ownerType,
            'owner_id' => $ownerId,
            'existing_count' => count($existing),
        ]);

        return [
            'ok' => true,
            'options' => $createArgs,
        ];
    }

    /**
     * @param array<string, mixed> $principal
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function selesaikanRegistrasi(array $principal, array $payload, Request $request): array
    {
        $this->assertBolehDaftar($principal);

        $ownerType = (string) $principal['type'];
        $ownerId = (int) $principal['id'];

        $stored = $this->consumeChallenge('register');
        if (
            $stored === null
            || ($stored['meta']['owner_type'] ?? '') !== $ownerType
            || (int) ($stored['meta']['owner_id'] ?? 0) !== $ownerId
        ) {
            throw ValidasiException::satu('Tantangan registrasi tidak valid atau sudah kedaluwarsa. Muat ulang dan coba lagi.');
        }

        $clientDataB64 = (string) ($payload['clientDataJSON'] ?? '');
        $attestationB64 = (string) ($payload['attestationObject'] ?? '');
        if ($clientDataB64 === '' || $attestationB64 === '') {
            throw ValidasiException::satu('Data kredensial passkey tidak lengkap.');
        }

        $clientDataJSON = $this->base64UrlDecode($clientDataB64);
        $attestationObject = $this->base64UrlDecode($attestationB64);
        if ($clientDataJSON === '' || $attestationObject === '') {
            throw ValidasiException::satu('Format data kredensial passkey tidak valid.');
        }

        $this->assertExactOrigin($clientDataJSON);

        try {
            $webAuthn = $this->makeWebAuthn();
            $data = $webAuthn->processCreate(
                $clientDataJSON,
                $attestationObject,
                $stored['challenge'],
                true,
                true,
                false,
                false
            );
        } catch (WebAuthnException $e) {
            throw ValidasiException::satu('Verifikasi passkey gagal: ' . $this->ringkasPesanWebAuthn($e->getMessage()));
        }

        $credentialId = (string) ($data->credentialId ?? '');
        $publicKey = (string) ($data->credentialPublicKey ?? '');
        if ($credentialId === '' || $publicKey === '') {
            throw ValidasiException::satu('Kredensial passkey tidak lengkap.');
        }

        if (Passkey::findByCredentialId($credentialId) !== null) {
            throw ValidasiException::satu('Passkey ini sudah terdaftar pada sistem.');
        }

        $namaPerangkat = trim((string) ($payload['nama_perangkat'] ?? ''));
        if ($namaPerangkat === '') {
            $namaPerangkat = 'Perangkat Passkey';
        }
        $namaPerangkat = mb_substr($namaPerangkat, 0, 100);

        $transports = null;
        if (isset($payload['transports']) && is_array($payload['transports'])) {
            $filtered = array_values(array_filter(array_map(
                static fn (mixed $t): string => preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $t) ?? '',
                $payload['transports']
            )));
            if ($filtered !== []) {
                $transports = mb_substr(implode(',', $filtered), 0, 100);
            }
        }

        $signCount = max(0, (int) ($data->signatureCounter ?? 0));

        $passkeyId = Database::transaction(function () use (
            $ownerType,
            $ownerId,
            $credentialId,
            $publicKey,
            $signCount,
            $transports,
            $namaPerangkat,
            $request
        ): int {
            $id = Passkey::create([
                'owner_type' => $ownerType,
                'owner_id' => $ownerId,
                'credential_id' => $credentialId,
                'public_key' => $publicKey,
                'sign_count' => $signCount,
                'transports' => $transports,
                'nama_perangkat' => $namaPerangkat,
            ]);

            AuditLog::catat(
                $ownerType,
                $ownerId,
                'passkey',
                'passkey.register',
                'passkeys',
                $id,
                null,
                [
                    'nama_perangkat' => $namaPerangkat,
                    'transports' => $transports,
                ],
                'Mendaftarkan passkey: ' . $namaPerangkat,
                $request->ip(),
                $request->userAgent()
            );

            return $id;
        });

        return [
            'ok' => true,
            'id' => $passkeyId,
            'message' => 'Passkey berhasil didaftarkan.',
        ];
    }

    /** @param array<string, mixed> $principal */
    public function hapus(int $id, array $principal, Request $request): void
    {
        $ownerType = (string) $principal['type'];
        $ownerId = (int) $principal['id'];

        $existing = Passkey::findByIdForOwner($id, $ownerType, $ownerId);
        if ($existing === null) {
            throw new AccessDeniedException('Passkey tidak ditemukan atau bukan milik Anda.');
        }

        Database::transaction(function () use ($id, $ownerType, $ownerId, $existing, $request): void {
            Passkey::deleteOwned($id, $ownerType, $ownerId);

            AuditLog::catat(
                $ownerType,
                $ownerId,
                'passkey',
                'passkey.delete',
                'passkeys',
                $id,
                ['nama_perangkat' => $existing['nama_perangkat']],
                null,
                'Menghapus passkey: ' . ($existing['nama_perangkat'] ?? 'Perangkat'),
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /** @return array<string, mixed> */
    public function mulaiLogin(Request $request): array
    {
        $ip = $request->ip();
        if ($this->throttle->tooManyFailures($ip)) {
            return $this->error('rate_limited', 'Terlalu banyak percobaan login. Coba lagi beberapa saat lagi.');
        }

        $webAuthn = $this->makeWebAuthn();
        $getArgs = $webAuthn->getGetArgs([], 60, true, true, true, true, true, 'required');

        $this->storeChallenge('login', $webAuthn->getChallenge());

        return [
            'ok' => true,
            'options' => $getArgs,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function selesaikanLogin(array $payload, Request $request): array
    {
        $ip = $request->ip();
        if ($this->throttle->tooManyFailures($ip)) {
            return $this->error('rate_limited', 'Terlalu banyak percobaan login. Coba lagi beberapa saat lagi.');
        }

        $stored = $this->consumeChallenge('login');
        if ($stored === null) {
            $this->throttle->recordFailure($ip, null);
            return $this->error('challenge_expired', 'Tantangan login passkey kedaluwarsa atau tidak valid. Coba lagi.');
        }

        $credentialIdB64 = (string) ($payload['id'] ?? $payload['rawId'] ?? '');
        $clientDataB64 = (string) ($payload['clientDataJSON'] ?? '');
        $authDataB64 = (string) ($payload['authenticatorData'] ?? '');
        $signatureB64 = (string) ($payload['signature'] ?? '');

        if ($credentialIdB64 === '' || $clientDataB64 === '' || $authDataB64 === '' || $signatureB64 === '') {
            $this->throttle->recordFailure($ip, null);
            return $this->error('passkey_invalid', 'Data autentikasi passkey tidak lengkap.');
        }

        $credentialId = $this->base64UrlDecode($credentialIdB64);
        $clientDataJSON = $this->base64UrlDecode($clientDataB64);
        $authenticatorData = $this->base64UrlDecode($authDataB64);
        $signature = $this->base64UrlDecode($signatureB64);

        if ($credentialId === '' || $clientDataJSON === '' || $authenticatorData === '' || $signature === '') {
            $this->throttle->recordFailure($ip, null);
            return $this->error('passkey_invalid', 'Format autentikasi passkey tidak valid.');
        }

        $credHash = hash('sha256', $credentialId);

        $passkey = Passkey::findByCredentialId($credentialId);
        if ($passkey === null) {
            $this->throttle->recordFailure($ip, $credHash);
            return $this->error('passkey_invalid', 'Passkey tidak dikenali atau akun tidak aktif.');
        }

        try {
            $this->assertExactOrigin($clientDataJSON);

            $webAuthn = $this->makeWebAuthn();
            $webAuthn->processGet(
                $clientDataJSON,
                $authenticatorData,
                $signature,
                (string) $passkey['public_key'],
                $stored['challenge'],
                (int) $passkey['sign_count'],
                true,
                true
            );
        } catch (Throwable $e) {
            $this->throttle->recordFailure($ip, $credHash);
            return $this->error('passkey_invalid', 'Verifikasi passkey gagal.');
        }

        $newSignCount = (int) ($webAuthn->getSignatureCounter() ?? 0);
        $prevSignCount = (int) $passkey['sign_count'];
        if ($prevSignCount > 0 && $newSignCount <= $prevSignCount) {
            $this->throttle->recordFailure($ip, $credHash);
            return $this->error('passkey_invalid', 'Penghitung keamanan passkey tidak valid.');
        }

        $ownerType = (string) $passkey['owner_type'];
        $ownerId = (int) $passkey['owner_id'];
        $principal = $this->resolveActivePrincipal($ownerType, $ownerId);

        if ($principal === null) {
            $this->throttle->recordFailure($ip, $credHash);
            return $this->error('passkey_invalid', 'Passkey tidak dikenali atau akun tidak aktif.');
        }

        $now = date('Y-m-d H:i:s');
        Database::transaction(function () use ($passkey, $newSignCount, $ip, $credHash, $ownerType, $ownerId, $now, $request): void {
            Passkey::updateSignCount((int) $passkey['id'], max($prevSignCount, $newSignCount));
            LoginAttempt::record($ip, $credHash, true);

            AuditLog::catat(
                $ownerType,
                $ownerId,
                'auth',
                'login.passkey',
                $ownerType === 'peserta' ? 'peserta' : 'users',
                $ownerId,
                null,
                [
                    'login_at' => $now,
                    'passkey_id' => (int) $passkey['id'],
                ],
                'Login via passkey berhasil',
                $ip,
                $request->userAgent()
            );
        });

        Auth::start($principal);
        Session::forget('peserta_qr_raw');
        (new PerangkatLoginService())->terbitkan($ownerType, $ownerId, $request);

        $redirect = $ownerType === 'peserta' ? '/beranda' : '/dashboard';

        return [
            'ok' => true,
            'code' => 'passkey_valid',
            'message' => 'Login berhasil.',
            'redirect' => $redirect,
        ];
    }

    /**
     * Cabut seluruh passkey milik akun (mis. saat reset PIN atau regenerasi QR).
     */
    public static function cabutSemua(
        string $ownerType,
        int $ownerId,
        string $actorType,
        int $actorId,
        string $alasan,
        Request $request
    ): int {
        $jumlah = Passkey::deleteAllForOwner($ownerType, $ownerId);
        if ($jumlah > 0) {
            AuditLog::catat(
                $actorType,
                $actorId,
                'passkey',
                'passkey.revoke_all',
                $ownerType === 'peserta' ? 'peserta' : 'users',
                $ownerId,
                ['jumlah_passkey' => $jumlah],
                ['jumlah_passkey' => 0],
                $alasan,
                $request->ip(),
                $request->userAgent()
            );

            PerangkatLoginService::cabutSemua(
                $ownerType,
                $ownerId,
                $actorType,
                $actorId,
                $alasan,
                $request
            );
        }

        return $jumlah;
    }

    /** @param array<string, mixed> $principal */
    private function assertBolehDaftar(array $principal): void
    {
        if (($principal['type'] ?? '') === 'user') {
            $user = User::findById((int) $principal['id']);
            if ($user === null || (int) $user['aktif'] !== 1 || !User::hasValidScope($user)) {
                throw new AccessDeniedException('Akun tidak aktif.');
            }
            if ($user['pin_hash'] === null || (string) $user['pin_hash'] === '') {
                throw ValidasiException::satu('Buat PIN terlebih dahulu sebelum mendaftarkan passkey.');
            }
            return;
        }

        if (($principal['type'] ?? '') === 'peserta') {
            $peserta = Peserta::findById((int) $principal['id']);
            if ($peserta === null || (int) $peserta['aktif'] !== 1) {
                throw new AccessDeniedException('Akun peserta tidak aktif.');
            }
            return;
        }

        throw new AccessDeniedException('Jenis akun tidak dikenali.');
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

    /** @return array<int, string> */
    private function existingCredentialIds(string $ownerType, int $ownerId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT credential_id FROM passkeys WHERE owner_type = ? AND owner_id = ?'
        );
        $stmt->execute([$ownerType, $ownerId]);

        return array_values(array_filter(array_map(
            static fn (array $row): string => (string) $row['credential_id'],
            $stmt->fetchAll()
        )));
    }

    private function makeWebAuthn(): WebAuthn
    {
        $rpId = (string) Config::get('auth.webauthn.rp_id', 'localhost');
        $rpName = (string) Config::get('auth.webauthn.rp_name', 'Aplikasi KMM');
        $origin = (string) Config::get('auth.webauthn.origin', 'http://localhost');

        if ($rpId !== 'localhost' && !str_starts_with($origin, 'https://')) {
            throw ValidasiException::satu('WebAuthn memerlukan origin HTTPS pada domain produksi.');
        }

        return new WebAuthn($rpName, $rpId, ['none', 'packed', 'apple', 'android-key', 'fido-u2f', 'tpm'], true);
    }

    private function assertExactOrigin(string $clientDataJSON): void
    {
        $decoded = json_decode($clientDataJSON, true);
        if (!is_array($decoded) || !isset($decoded['origin']) || !is_string($decoded['origin'])) {
            throw ValidasiException::satu('Origin passkey tidak valid.');
        }

        $expected = rtrim((string) Config::get('auth.webauthn.origin', 'http://localhost'), '/');
        $actual = rtrim($decoded['origin'], '/');

        if (!hash_equals($expected, $actual)) {
            throw ValidasiException::satu('Origin passkey tidak sesuai konfigurasi aplikasi.');
        }
    }

    /** @param array<string, mixed> $meta */
    private function storeChallenge(string $purpose, ByteBuffer $challenge, array $meta = []): void
    {
        $key = (string) Config::get('auth.webauthn.challenge_key', '_webauthn_challenge');
        $ttl = (int) Config::get('auth.webauthn.challenge_ttl', 300);

        Session::put($key, [
            'purpose' => $purpose,
            'challenge' => base64_encode($challenge->getBinaryString()),
            'expires_at' => time() + $ttl,
            'meta' => $meta,
        ]);
    }

    /** @return array{challenge: ByteBuffer, meta: array<string, mixed>}|null */
    private function consumeChallenge(string $purpose): ?array
    {
        $key = (string) Config::get('auth.webauthn.challenge_key', '_webauthn_challenge');
        $data = Session::get($key);
        Session::forget($key);

        if (!is_array($data)) {
            return null;
        }

        if (($data['purpose'] ?? '') !== $purpose) {
            return null;
        }

        if (time() > (int) ($data['expires_at'] ?? 0)) {
            return null;
        }

        $raw = base64_decode((string) ($data['challenge'] ?? ''), true);
        if ($raw === false || $raw === '') {
            return null;
        }

        return [
            'challenge' => new ByteBuffer($raw),
            'meta' => is_array($data['meta'] ?? null) ? $data['meta'] : [],
        ];
    }

    private function base64UrlDecode(string $value): string
    {
        $value = strtr($value, '-_', '+/');
        $pad = strlen($value) % 4;
        if ($pad !== 0) {
            $value .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode($value, true);

        return $decoded === false ? '' : $decoded;
    }

    private function ringkasPesanWebAuthn(string $msg): string
    {
        if (str_contains($msg, 'user verification')) {
            return 'verifikasi biometrik/PIN perangkat wajib aktif.';
        }
        if (str_contains($msg, 'origin')) {
            return 'origin tidak sesuai.';
        }
        if (str_contains($msg, 'rpId')) {
            return 'domain RP ID tidak sesuai.';
        }
        return 'data kredensial tidak valid.';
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
