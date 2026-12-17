<?php

declare(strict_types=1);

use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Models\LoginAttempt;
use App\Models\Passkey;
use App\Models\User;
use App\Services\Access;
use App\Services\AkunService;
use App\Services\PasskeyService;
use App\Services\PesertaService;
use App\Services\ValidasiException;

function postWithCsrf(string $path, array $data = [], array $headers = []): \App\Core\Response
{
    $headers = array_merge([
        'Accept' => 'text/html',
        'X-CSRF-Token' => \App\Core\Csrf::token(),
    ], $headers);

    return app()->handle(Request::create('POST', $path, $data, $headers, '127.0.0.1', 'TestAgent/1.0'));
}

function getPage(string $path): \App\Core\Response
{
    return getHtml($path);
}

function challengeB64u(array $res): string
{
    return b64uEncode($res['options']->publicKey->challenge->getBinaryString());
}

function b64uEncode(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function b64uDecode(string $str): string
{
    $b64 = strtr($str, '-_', '+/');
    $pad = strlen($b64) % 4;
    if ($pad !== 0) {
        $b64 .= str_repeat('=', 4 - $pad);
    }
    return (string) base64_decode($b64, true);
}

function cborUint(int $major, int $val): string
{
    $prefix = $major << 5;
    if ($val < 24) {
        return chr($prefix | $val);
    }
    if ($val < 256) {
        return chr($prefix | 24) . chr($val);
    }
    if ($val < 65536) {
        return chr($prefix | 25) . pack('n', $val);
    }
    return chr($prefix | 26) . pack('N', $val);
}

function cborBytes(string $s): string
{
    return cborUint(2, strlen($s)) . $s;
}

function cborText(string $s): string
{
    return cborUint(3, strlen($s)) . $s;
}

function cborInt(int $val): string
{
    if ($val >= 0) {
        return cborUint(0, $val);
    }
    return cborUint(1, -1 - $val);
}

/**
 * Buat pasangan kunci ECDSA P-256 nyata untuk simulasi authenticator WebAuthn di tes.
 *
 * @return array{privateKey: OpenSSLAsymmetricKey, credentialId: string, coseKey: string}
 */
function createVirtualAuthenticator(): array
{
    $config = [
        'curve_name' => 'prime256v1',
        'private_key_type' => OPENSSL_KEYTYPE_EC,
    ];
    $priv = @openssl_pkey_new($config);
    if ($priv === false) {
        $candidates = [
            dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf',
            dirname(PHP_BINARY) . '/openssl.cnf',
        ];
        foreach ($candidates as $cand) {
            if (is_file($cand)) {
                $config['config'] = $cand;
                $priv = @openssl_pkey_new($config);
                if ($priv !== false) {
                    break;
                }
            }
        }
    }
    if ($priv === false) {
        $tmpCnf = sys_get_temp_dir() . '/kmm_test_openssl.cnf';
        if (!is_file($tmpCnf)) {
            file_put_contents($tmpCnf, "[req]\ndistinguished_name = req_distinguished_name\n[req_distinguished_name]\n");
        }
        $config['config'] = $tmpCnf;
        $priv = openssl_pkey_new($config);
    }
    assertTrue($priv !== false, 'Gagal membuat kunci EC P-256 untuk tes WebAuthn');
    $details = openssl_pkey_get_details($priv);
    assertTrue(is_array($details) && isset($details['ec']['x'], $details['ec']['y']), 'Detail EC tidak lengkap');

    $x = str_pad((string) $details['ec']['x'], 32, "\x00", STR_PAD_LEFT);
    $y = str_pad((string) $details['ec']['y'], 32, "\x00", STR_PAD_LEFT);

    // COSE_Key map (5 entries): 1:2 (EC2), 3:-7 (ES256), -1:1 (P-256), -2:x, -3:y
    $coseKey = chr((5 << 5) | 5)
        . cborInt(1) . cborInt(2)
        . cborInt(3) . cborInt(-7)
        . cborInt(-1) . cborInt(1)
        . cborInt(-2) . cborBytes($x)
        . cborInt(-3) . cborBytes($y);

    return [
        'privateKey' => $priv,
        'credentialId' => random_bytes(32),
        'coseKey' => $coseKey,
    ];
}

/**
 * Bangun payload registrasi WebAuthn nyata (attestationObject fmt=none + clientDataJSON).
 *
 * @param array{privateKey: OpenSSLAsymmetricKey, credentialId: string, coseKey: string} $auth
 * @return array<string, mixed>
 */
function buildRegisterPayload(
    array $auth,
    string $challengeB64u,
    string $origin,
    string $rpId = 'localhost',
    int $signCount = 0,
    bool $uv = true,
    string $deviceName = 'Perangkat Tes'
): array {
    $clientDataJSON = json_encode([
        'type' => 'webauthn.create',
        'challenge' => $challengeB64u,
        'origin' => $origin,
        'crossOrigin' => false,
    ], JSON_UNESCAPED_SLASHES);

    $flags = 0x01 | ($uv ? 0x04 : 0x00) | 0x40; // UP + UV + AT
    $rpIdHash = hash('sha256', $rpId, true);
    $aaguid = str_repeat("\x00", 16);
    $credLen = pack('n', strlen($auth['credentialId']));

    $authData = $rpIdHash . chr($flags) . pack('N', $signCount) . $aaguid . $credLen . $auth['credentialId'] . $auth['coseKey'];

    // CBOR map(3): {"fmt": "none", "attStmt": {}, "authData": bstr}
    $attestationObject = chr((5 << 5) | 3)
        . cborText('fmt') . cborText('none')
        . cborText('attStmt') . chr(5 << 5)
        . cborText('authData') . cborBytes($authData);

    return [
        'nama_perangkat' => $deviceName,
        'clientDataJSON' => b64uEncode((string) $clientDataJSON),
        'attestationObject' => b64uEncode($attestationObject),
        'transports' => ['internal'],
    ];
}

/**
 * Bangun payload login WebAuthn nyata (signature ECDSA DER atas authData || sha256(clientDataJSON)).
 *
 * @param array{privateKey: OpenSSLAsymmetricKey, credentialId: string, coseKey: string} $auth
 * @return array<string, mixed>
 */
function buildAssertionPayload(
    array $auth,
    string $challengeB64u,
    string $origin,
    string $rpId = 'localhost',
    int $signCount = 1,
    bool $uv = true
): array {
    $clientDataJSON = json_encode([
        'type' => 'webauthn.get',
        'challenge' => $challengeB64u,
        'origin' => $origin,
        'crossOrigin' => false,
    ], JSON_UNESCAPED_SLASHES);

    $flags = 0x01 | ($uv ? 0x04 : 0x00); // UP + UV
    $authData = hash('sha256', $rpId, true) . chr($flags) . pack('N', $signCount);
    $signedData = $authData . hash('sha256', (string) $clientDataJSON, true);

    $signature = '';
    $ok = openssl_sign($signedData, $signature, $auth['privateKey'], OPENSSL_ALGO_SHA256);
    assertTrue($ok, 'Gagal menandatangani assertion WebAuthn');

    return [
        'id' => b64uEncode($auth['credentialId']),
        'clientDataJSON' => b64uEncode((string) $clientDataJSON),
        'authenticatorData' => b64uEncode($authData),
        'signature' => b64uEncode($signature),
    ];
}

test('Fase 6: Registrasi, daftar, hapus passkey, dan penolakan user tanpa PIN', function (): void {
    withTransaction(function (): void {
        $ketua = createUserFixture('ketua_desa');
        $k1 = createKelompokFixture('Kelompok Passkey');
        $peserta = createPesertaFixture($k1, $ketua['id']);
        $origin = (string) Config::get('auth.webauthn.origin', 'http://localhost');
        $rpId = (string) Config::get('auth.webauthn.rp_id', 'localhost');

        // 1. User tanpa PIN ditolak mendaftarkan passkey
        $userNoPin = createUserFixture('sekretaris_desa');
        User::setPinHash($userNoPin['id'], null);
        loginAsUser($userNoPin['id']);
        $optNoPin = postWithCsrf('/passkey/register/options', [], ['Accept' => 'application/json']);
        assertSame(422, $optNoPin->status());

        // 2. Pembina ditolak 403 pada POST /passkey/*
        $pembina = createUserFixture('pembina_desa');
        loginAsUser($pembina['id']);
        $pembinaOpt = postWithCsrf('/passkey/register/options', [], ['Accept' => 'application/json']);
        assertSame(403, $pembinaOpt->status());

        // 3. Ketua (sudah ber-PIN) dapat mendaftarkan passkey
        loginAsUser($ketua['id']);
        $auth1 = createVirtualAuthenticator();
        $optRes = postWithCsrf('/passkey/register/options', [], ['Accept' => 'application/json']);
        assertSame(200, $optRes->status());
        $optJson = json_decode($optRes->body(), true);
        $challenge1 = (string) ($optJson['options']['publicKey']['challenge'] ?? '');
        assertTrue($challenge1 !== '', 'Challenge registrasi harus tersedia');

        $svc = new PasskeyService();
        $principalKetua = \App\Services\Auth::principal();
        assertTrue($principalKetua !== null);
        $saved = $svc->selesaikanRegistrasi($principalKetua, buildRegisterPayload($auth1, $challenge1, $origin, $rpId, 0, true, 'Laptop Ketua'), new Request('POST', '/passkey/register/verify'));
        assertTrue((bool) ($saved['ok'] ?? false));

        // 4. Duplikat credential_id ditolak
        $optRes3 = postWithCsrf('/passkey/register/options', [], ['Accept' => 'application/json']);
        $challenge3 = (string) (json_decode($optRes3->body(), true)['options']['publicKey']['challenge'] ?? '');
        $dupCaught = false;
        try {
            $svc->selesaikanRegistrasi($principalKetua, buildRegisterPayload($auth1, $challenge3, $origin, $rpId, 0, true, 'Duplikat'), new Request('POST', '/passkey/register/verify'));
        } catch (ValidasiException) {
            $dupCaught = true;
        }
        assertTrue($dupCaught, 'Duplikat credential_id harus ditolak');

        // 5. Halaman /passkey menampilkan perangkat, dan audit log tidak memuat public_key/credential_id mentah
        $listPage = app()->handle(Request::create('GET', '/passkey'));
        assertSame(200, $listPage->status());
        assertContains('Laptop Ketua', $listPage->body());

        $auditRow = Database::pdo()->query("SELECT data_baru FROM audit_logs WHERE aksi = 'passkey.register' ORDER BY id DESC LIMIT 1")->fetch();
        assertTrue(is_array($auditRow));
        assertTrue(!str_contains((string) $auditRow['data_baru'], 'BEGIN PUBLIC KEY'), 'Audit log tidak boleh memuat public_key');

        // 6. Peserta juga dapat mendaftar & menghapus passkey miliknya
        loginAsPeserta($peserta['id']);
        $authP = createVirtualAuthenticator();
        $optP = $svc->mulaiRegistrasi(\App\Services\Auth::principal());
        $chP = challengeB64u($optP);
        $savedP = $svc->selesaikanRegistrasi(\App\Services\Auth::principal(), buildRegisterPayload($authP, $chP, $origin, $rpId, 0, true, 'HP Peserta'), new Request('POST', '/passkey/register/verify'));
        assertTrue((bool) ($savedP['ok'] ?? false));

        // Peserta dapat menghapus miliknya
        $delRes = postWithCsrf('/passkey/' . $savedP['id'] . '/hapus', [], ['Accept' => 'text/html']);
        assertSame(302, $delRes->status());
        assertSame([], Passkey::listForOwner('peserta', $peserta['id']));
    });
});

test('Fase 6: Login passkey user & peserta, validasi challenge/origin/rpId/UV/sign_count/aktif/throttle', function (): void {
    withTransaction(function (): void {
        $ketua = createUserFixture('ketua_desa');
        $k1 = createKelompokFixture('Kelompok Login PK');
        $peserta = createPesertaFixture($k1, $ketua['id']);
        $origin = (string) Config::get('auth.webauthn.origin', 'http://localhost');
        $rpId = (string) Config::get('auth.webauthn.rp_id', 'localhost');
        $svc = new PasskeyService();

        // Daftar passkey untuk ketua (sign_count awal = 5) dan peserta
        loginAsUser($ketua['id']);
        $authU = createVirtualAuthenticator();
        $chU = challengeB64u($svc->mulaiRegistrasi(\App\Services\Auth::principal()));
        $svc->selesaikanRegistrasi(\App\Services\Auth::principal(), buildRegisterPayload($authU, $chU, $origin, $rpId, 5, true, 'Device Ketua'), new Request('POST', '/passkey/register/verify'));

        loginAsPeserta($peserta['id']);
        $authP = createVirtualAuthenticator();
        $chP = challengeB64u($svc->mulaiRegistrasi(\App\Services\Auth::principal()));
        $svc->selesaikanRegistrasi(\App\Services\Auth::principal(), buildRegisterPayload($authP, $chP, $origin, $rpId, 1, true, 'Device Peserta'), new Request('POST', '/passkey/register/verify'));

        resetSession();

        // 1. Login user via passkey dengan sign_count naik (6 > 5)
        $loginOpt = $svc->mulaiLogin(new Request('POST', '/auth/passkey/options'));
        assertTrue((bool) $loginOpt['ok']);
        $chLogin = challengeB64u($loginOpt);
        $oldSid = Session::id();
        $resLogin = $svc->selesaikanLogin(buildAssertionPayload($authU, $chLogin, $origin, $rpId, 6, true), new Request('POST', '/auth/passkey/verify'));
        assertTrue((bool) ($resLogin['ok'] ?? false), 'Login passkey user harus berhasil');
        assertSame('/dashboard', $resLogin['redirect']);
        assertTrue(Session::id() !== $oldSid, 'Session ID harus diregenerasi saat login passkey');

        // 2. Challenge dipakai ulang harus ditolak
        resetSession();
        $reuse = $svc->selesaikanLogin(buildAssertionPayload($authU, $chLogin, $origin, $rpId, 7, true), new Request('POST', '/auth/passkey/verify'));
        assertTrue(!$reuse['ok'], 'Challenge yang sudah dipakai tidak boleh dipakai ulang');

        // 3. Challenge kedaluwarsa ditolak
        $optExp = $svc->mulaiLogin(new Request('POST', '/auth/passkey/options'));
        $chExp = challengeB64u($optExp);
        $cKey = (string) Config::get('auth.webauthn.challenge_key', '_webauthn_challenge');
        $stored = Session::get($cKey);
        $stored['expires_at'] = time() - 10;
        Session::put($cKey, $stored);
        $resExp = $svc->selesaikanLogin(buildAssertionPayload($authU, $chExp, $origin, $rpId, 7, true), new Request('POST', '/auth/passkey/verify'));
        assertSame('challenge_expired', $resExp['code']);

        // 4. Origin salah ditolak
        $chOrg = challengeB64u($svc->mulaiLogin(new Request('POST', '/auth/passkey/options')));
        $resOrg = $svc->selesaikanLogin(buildAssertionPayload($authU, $chOrg, 'https://evil.example.com', $rpId, 7, true), new Request('POST', '/auth/passkey/verify'));
        assertTrue(!$resOrg['ok'], 'Origin salah harus ditolak');

        // 5. RP ID salah ditolak
        $chRp = challengeB64u($svc->mulaiLogin(new Request('POST', '/auth/passkey/options')));
        $resRp = $svc->selesaikanLogin(buildAssertionPayload($authU, $chRp, $origin, 'evil.example.com', 7, true), new Request('POST', '/auth/passkey/verify'));
        assertTrue(!$resRp['ok'], 'RP ID salah harus ditolak');

        // 6. User verification (UV=0) ditolak
        $chUv = challengeB64u($svc->mulaiLogin(new Request('POST', '/auth/passkey/options')));
        $resUv = $svc->selesaikanLogin(buildAssertionPayload($authU, $chUv, $origin, $rpId, 7, false), new Request('POST', '/auth/passkey/verify'));
        assertTrue(!$resUv['ok'], 'Tanpa userVerification harus ditolak');

        // 7. sign_count mundur (stored=6, incoming=4) ditolak
        $chCnt = challengeB64u($svc->mulaiLogin(new Request('POST', '/auth/passkey/options')));
        $resCnt = $svc->selesaikanLogin(buildAssertionPayload($authU, $chCnt, $origin, $rpId, 4, true), new Request('POST', '/auth/passkey/verify'));
        assertTrue(!$resCnt['ok'], 'sign_count mundur harus ditolak');

        // 8. Akun nonaktif ditolak
        Database::pdo()->prepare('UPDATE peserta SET aktif = 0 WHERE id = ?')->execute([$peserta['id']]);
        $chInact = challengeB64u($svc->mulaiLogin(new Request('POST', '/auth/passkey/options')));
        $resInact = $svc->selesaikanLogin(buildAssertionPayload($authP, $chInact, $origin, $rpId, 2, true), new Request('POST', '/auth/passkey/verify'));
        assertTrue(!$resInact['ok'], 'Peserta nonaktif harus ditolak');

        // Aktifkan kembali & uji login peserta berhasil ke /beranda
        Database::pdo()->prepare('UPDATE peserta SET aktif = 1 WHERE id = ?')->execute([$peserta['id']]);
        $chPok = challengeB64u($svc->mulaiLogin(new Request('POST', '/auth/passkey/options')));
        $resPok = $svc->selesaikanLogin(buildAssertionPayload($authP, $chPok, $origin, $rpId, 2, true), new Request('POST', '/auth/passkey/verify'));
        assertTrue((bool) ($resPok['ok'] ?? false));
        assertSame('/beranda', $resPok['redirect']);

        // 9. Rate limit IP pada kegagalan passkey berulang
        resetSession();
        $ip = '198.51.100.77';
        $max = (int) Config::get('auth.ip_max_failures', 20);
        for ($i = 0; $i < $max; $i++) {
            LoginAttempt::record($ip, null, false);
        }
        $rateRes = $svc->mulaiLogin(Request::create('POST', '/auth/passkey/options', [], [], $ip));
        assertSame('rate_limited', $rateRes['code']);
    });
});

test('Fase 6: Reset PIN dan regenerasi QR mencabut semua passkey akun terkait', function (): void {
    withTransaction(function (): void {
        $ketua = createUserFixture('ketua_desa');
        $target = createUserFixture('sekretaris_desa');
        $k1 = createKelompokFixture('Kelompok Cabut PK');
        $peserta = createPesertaFixture($k1, $ketua['id']);
        $origin = (string) Config::get('auth.webauthn.origin', 'http://localhost');
        $rpId = (string) Config::get('auth.webauthn.rp_id', 'localhost');
        $svc = new PasskeyService();

        // Daftar passkey untuk target user dan peserta
        loginAsUser($target['id']);
        $authU = createVirtualAuthenticator();
        $chU = challengeB64u($svc->mulaiRegistrasi(\App\Services\Auth::principal()));
        $svc->selesaikanRegistrasi(\App\Services\Auth::principal(), buildRegisterPayload($authU, $chU, $origin, $rpId), new Request('POST', '/passkey/register/verify'));
        assertSame(1, count(Passkey::listForOwner('user', $target['id'])));

        loginAsPeserta($peserta['id']);
        $authP = createVirtualAuthenticator();
        $chP = challengeB64u($svc->mulaiRegistrasi(\App\Services\Auth::principal()));
        $svc->selesaikanRegistrasi(\App\Services\Auth::principal(), buildRegisterPayload($authP, $chP, $origin, $rpId), new Request('POST', '/passkey/register/verify'));
        assertSame(1, count(Passkey::listForOwner('peserta', $peserta['id'])));

        // Ketua reset PIN target -> passkey target tercabut
        loginAsUser($ketua['id']);
        $akunSvc = new AkunService();
        $akunSvc->resetPin($target['id'], \App\Services\Auth::principal(), new Request('POST', '/akun/' . $target['id'] . '/reset-pin'));
        assertSame([], Passkey::listForOwner('user', $target['id']), 'Passkey user harus dicabut setelah reset PIN');

        // Daftar ulang lalu regenerasi QR user -> passkey target tercabut lagi
        loginAsUser($target['id']);
        User::setPinHash($target['id'], password_hash('654321', PASSWORD_DEFAULT));
        $authU2 = createVirtualAuthenticator();
        $chU2 = challengeB64u($svc->mulaiRegistrasi(\App\Services\Auth::principal()));
        $svc->selesaikanRegistrasi(\App\Services\Auth::principal(), buildRegisterPayload($authU2, $chU2, $origin, $rpId), new Request('POST', '/passkey/register/verify'));
        assertSame(1, count(Passkey::listForOwner('user', $target['id'])));

        loginAsUser($ketua['id']);
        $akunSvc->regenerasiQr($target['id'], \App\Services\Auth::principal(), new Request('POST', '/akun/' . $target['id'] . '/qr'));
        assertSame([], Passkey::listForOwner('user', $target['id']), 'Passkey user harus dicabut setelah regenerasi QR');

        // Regenerasi QR peserta -> passkey peserta tercabut
        $pesertaSvc = new PesertaService();
        $pesertaSvc->regenerasiQr($peserta['id'], \App\Services\Auth::principal(), new Request('POST', '/peserta/' . $peserta['id'] . '/qr'));
        assertSame([], Passkey::listForOwner('peserta', $peserta['id']), 'Passkey peserta harus dicabut setelah regenerasi QR');
    });
});

test('Fase 6: Matriks hak akses lintas role untuk seluruh route di config/routes.php', function (): void {
    withTransaction(function (): void {
        $router = new Router();
        $loader = require dirname(__DIR__) . '/config/routes.php';
        $loader($router);

        $ref = new ReflectionProperty(Router::class, 'routes');
        $ref->setAccessible(true);
        /** @var array<int, array<string, mixed>> $routes */
        $routes = $ref->getValue($router);
        assertTrue(count($routes) > 50, 'Daftar route harus termuat penuh');

        $k1 = createKelompokFixture('Kelompok Matriks');
        $ketua = createUserFixture('ketua_desa');
        $peserta = createPesertaFixture($k1, $ketua['id']);

        $roleUsers = [
            'pembina_desa' => createUserFixture('pembina_desa')['id'],
            'pembina_kelompok' => createUserFixture('pembina_kelompok', $k1)['id'],
            'ketua_desa' => $ketua['id'],
            'sekretaris_desa' => createUserFixture('sekretaris_desa')['id'],
            'bendahara_desa' => createUserFixture('bendahara_desa')['id'],
            'divisi_administrasi' => createUserFixture('divisi_administrasi')['id'],
            'divisi_presensi' => createUserFixture('divisi_presensi')['id'],
            'ketua_kelompok' => createUserFixture('ketua_kelompok', $k1)['id'],
        ];

        $instantiatePath = static function (string $path): string {
            return preg_replace('/\{[a-zA-Z0-9_]+\}/', '999999', $path) ?? $path;
        };

        // 1. Tamu: semua route ber-middleware auth* harus redirect 302 ke /login
        resetSession();
        foreach ($routes as $route) {
            $mws = $route['middleware'] ?? [];
            $isAuthRoute = false;
            foreach ($mws as $mw) {
                if (str_starts_with((string) $mw, 'auth')) {
                    $isAuthRoute = true;
                    break;
                }
            }
            if (!$isAuthRoute) {
                continue;
            }
            $method = (string) $route['method'];
            $path = $instantiatePath((string) $route['path']);
            $res = $method === 'POST' ? postWithCsrf($path, [], ['Accept' => 'text/html']) : getPage($path);
            assertSame(302, $res->status(), "Tamu harus 302 pada {$method} {$path}");
            assertSame('/login', $res->headers()['Location'] ?? '');
        }

        // 2. Semua 9 role × semua route ber-middleware auth*
        $allRoles = array_merge(array_keys($roleUsers), ['peserta']);
        foreach ($allRoles as $role) {
            if ($role === 'peserta') {
                loginAsPeserta($peserta['id']);
            } else {
                loginAsUser($roleUsers[$role]);
            }

            foreach ($routes as $route) {
                $method = (string) $route['method'];
                $path = $instantiatePath((string) $route['path']);
                $mws = $route['middleware'] ?? [];
                $options = $route['options'] ?? [];

                $requiresUser = in_array('auth:user', $mws, true);
                $requiresPeserta = in_array('auth:peserta', $mws, true);
                $requiresAuth = $requiresUser || $requiresPeserta || in_array('auth', $mws, true);

                if (!$requiresAuth) {
                    continue;
                }

                $canResource = null;
                $canAbility = null;
                foreach ($mws as $mw) {
                    if (str_starts_with((string) $mw, 'can:')) {
                        [$canResource, $canAbility] = explode(',', substr((string) $mw, 4), 2);
                    }
                }

                $shouldDeny = false;
                if ($requiresUser && $role === 'peserta') {
                    $shouldDeny = true;
                }
                if ($requiresPeserta && $role !== 'peserta') {
                    $shouldDeny = true;
                }
                if ($canResource !== null && $canAbility !== null && !Access::can($role, $canResource, $canAbility)) {
                    $shouldDeny = true;
                }
                if ($method === 'POST' && Access::isPembinaRole($role) && empty($options['allow_pembina_write'])) {
                    $shouldDeny = true;
                }

                if ($shouldDeny) {
                    $res = $method === 'POST' ? postWithCsrf($path, [], ['Accept' => 'text/html']) : getPage($path);
                    assertSame(403, $res->status(), "Role {$role} wajib ditolak 403 pada {$method} {$path}");
                }
            }
        }
    });
});

test('Fase 6: Uji IDOR umum antar peserta dan antar kelompok', function (): void {
    withTransaction(function (): void {
        $ketua = createUserFixture('ketua_desa');
        $k1 = createKelompokFixture('Kelompok IDOR A');
        $k2 = createKelompokFixture('Kelompok IDOR B');
        $p1 = createPesertaFixture($k1, $ketua['id']);
        $p2 = createPesertaFixture($k2, $ketua['id']);
        $ketuaK2 = createUserFixture('ketua_kelompok', $k2);

        $origin = (string) Config::get('auth.webauthn.origin', 'http://localhost');
        $rpId = (string) Config::get('auth.webauthn.rp_id', 'localhost');
        $svc = new PasskeyService();

        // Peserta 1 mendaftarkan passkey
        loginAsPeserta($p1['id']);
        $auth1 = createVirtualAuthenticator();
        $ch1 = challengeB64u($svc->mulaiRegistrasi(\App\Services\Auth::principal()));
        $pk1 = $svc->selesaikanRegistrasi(\App\Services\Auth::principal(), buildRegisterPayload($auth1, $ch1, $origin, $rpId), new Request('POST', '/passkey/register/verify'));

        // Peserta 2 mencoba menghapus passkey Peserta 1 -> 403
        loginAsPeserta($p2['id']);
        $idorPk = postWithCsrf('/passkey/' . $pk1['id'] . '/hapus', [], ['Accept' => 'application/json']);
        assertSame(403, $idorPk->status());
        assertSame(1, count(Passkey::listForOwner('peserta', $p1['id'])));

        // Peserta 2 mencoba melihat foto Peserta 1 -> 403
        $idorFoto = app()->handle(Request::create('GET', '/peserta/' . $p1['id'] . '/foto'));
        assertSame(403, $idorFoto->status());

        // Peserta 2 mencoba melihat tabungan Peserta 1 -> 403
        $idorTab = app()->handle(Request::create('GET', '/tabungan/peserta/' . $p1['id']));
        assertSame(403, $idorTab->status());

        // Ketua Kelompok 2 mencoba melihat/mengubah Peserta Kelompok 1 -> 403
        loginAsUser($ketuaK2['id']);
        assertSame(403, app()->handle(Request::create('GET', '/peserta/' . $p1['id']))->status());
        assertSame(403, app()->handle(Request::create('GET', '/peserta/' . $p1['id'] . '/ubah'))->status());
        assertSame(403, postWithCsrf('/peserta/' . $p1['id'] . '/qr')->status());
    });
});

test('Fase 6: Header keamanan, CSP, PWA manifest/sw, dan cleanup login_attempts', function (): void {
    withTransaction(function (): void {
        $res = app()->handle(Request::create('GET', '/login'));
        assertSame(200, $res->status());
        $headers = $res->headers();
        assertSame('nosniff', $headers['X-Content-Type-Options'] ?? '');
        assertSame('DENY', $headers['X-Frame-Options'] ?? '');
        assertSame('strict-origin-when-cross-origin', $headers['Referrer-Policy'] ?? '');
        assertContains("frame-ancestors 'none'", $headers['Content-Security-Policy'] ?? '');
        assertContains('manifest.webmanifest', $res->body());

        // Cek file & endpoint PWA tersedia
        $manifestRes = app()->handle(Request::create('GET', '/manifest.webmanifest'));
        assertSame(200, $manifestRes->status());
        $manifestJson = json_decode($manifestRes->body(), true);
        assertTrue(is_array($manifestJson) && isset($manifestJson['icons']), 'Manifest PWA harus valid');
        assertTrue(is_file(dirname(__DIR__) . '/public/sw.js'));
        assertTrue(is_file(dirname(__DIR__) . '/public/assets/icons/icon-192.png'));
        assertTrue(is_file(dirname(__DIR__) . '/public/assets/icons/icon-512.png'));

        // Cek cleanup login_attempts
        $pdo = Database::pdo();
        $oldDate = date('Y-m-d H:i:s', time() - (45 * 86400));
        $newDate = date('Y-m-d H:i:s');
        $pdo->prepare('INSERT INTO login_attempts (ip, identifier, berhasil, created_at) VALUES (?, ?, ?, ?)')
            ->execute(['203.0.113.10', null, 0, $oldDate]);
        $pdo->prepare('INSERT INTO login_attempts (ip, identifier, berhasil, created_at) VALUES (?, ?, ?, ?)')
            ->execute(['203.0.113.11', null, 0, $newDate]);

        $deleted = LoginAttempt::cleanupOlderThan(30);
        assertTrue($deleted >= 1, 'Entri login_attempts > 30 hari harus terhapus');

        $stillExists = (int) $pdo->query("SELECT COUNT(*) FROM login_attempts WHERE ip = '203.0.113.11'")->fetchColumn();
        assertSame(1, $stillExists, 'Entri login_attempts terbaru harus tetap dipertahankan');
    });
});
