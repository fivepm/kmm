<?php

declare(strict_types=1);

ob_start();

$root = dirname(__DIR__);

$testEnv = [
    'APP_ENV' => 'development',
    'DB_HOST' => (string) (getenv('TEST_DB_HOST') ?: '127.0.0.1'),
    'DB_NAME' => (string) (getenv('TEST_DB_NAME') ?: 'kmm_test'),
    'DB_USER' => (string) (getenv('TEST_DB_USER') ?: 'root'),
    'DB_PASS' => getenv('TEST_DB_PASS') !== false ? (string) getenv('TEST_DB_PASS') : '',
    'WEBAUTHN_RP_ID' => 'localhost',
    'WEBAUTHN_RP_NAME' => 'KMM Test',
    'WEBAUTHN_ORIGIN' => 'http://localhost',
];

foreach ($testEnv as $key => $value) {
    putenv($key . '=' . $value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

require $root . '/vendor/autoload.php';

use App\Core\App;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;
use App\Models\Event;
use App\Models\EventFormField;
use App\Models\EventResponse;
use App\Models\EventSesi;
use App\Models\FotoRequest;
use App\Models\Izin;
use App\Models\KategoriUsia;
use App\Models\Kelompok;
use App\Models\LoginAttempt;
use App\Models\Peserta;
use App\Models\Presensi;
use App\Models\Setting;
use App\Models\User;
use App\Services\Access;
use App\Services\AccessDeniedException as AccessDenied;
use App\Services\AkunService;
use App\Services\AuditLog;
use App\Services\Auth;
use App\Services\EventBesarService;
use App\Services\EventRekapExportService;
use App\Services\EventResponseService;
use App\Services\EventRutinService;
use App\Services\FotoRequestService;
use App\Services\FotoService;
use App\Services\IzinService;
use App\Services\KategoriUsiaService;
use App\Services\KelompokService;
use App\Services\NomorWa;
use App\Services\PengaturanService;
use App\Services\PesertaService;
use App\Services\PresensiService;
use App\Services\PresensiTutupService;
use App\Services\Scope;
use App\Services\UploadGambar;
use App\Services\ValidasiException;

final class TestEchoController
{
    public function get(Request $request): Response
    {
        return Response::html('ok-get');
    }

    public function post(Request $request): Response
    {
        return Response::html('ok-post');
    }
}

/** @var array<int, array{name: string, fn: callable}> $tests */
$tests = [];
$fixtureCounter = 0;

function test(string $name, callable $fn): void
{
    global $tests;
    $tests[] = ['name' => $name, 'fn' => $fn];
}

function fail(string $message): never
{
    throw new RuntimeException($message);
}

function assertTrue(mixed $condition, string $message = ''): void
{
    if ($condition !== true) {
        fail($message !== '' ? $message : 'Diharapkan true, didapat: ' . var_export($condition, true));
    }
}

function assertFalse(mixed $condition, string $message = ''): void
{
    if ($condition !== false) {
        fail($message !== '' ? $message : 'Diharapkan false, didapat: ' . var_export($condition, true));
    }
}

function assertSame(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        $detail = 'Diharapkan ' . var_export($expected, true) . ', didapat ' . var_export($actual, true);
        fail($message !== '' ? $message . ' — ' . $detail : $detail);
    }
}

function assertNotSame(mixed $notExpected, mixed $actual, string $message = ''): void
{
    if ($notExpected === $actual) {
        fail($message !== '' ? $message : 'Nilai tidak boleh sama: ' . var_export($actual, true));
    }
}

function assertContains(string $needle, string $haystack, string $message = ''): void
{
    if (!str_contains($haystack, $needle)) {
        fail(($message !== '' ? $message . ' — ' : '') . 'Tidak mengandung: ' . $needle);
    }
}

function assertNotContains(string $needle, string $haystack, string $message = ''): void
{
    if (str_contains($haystack, $needle)) {
        fail(($message !== '' ? $message . ' — ' : '') . 'Tidak boleh mengandung: ' . $needle);
    }
}

function assertThrows(string $class, callable $fn, string $message = ''): void
{
    try {
        $fn();
    } catch (Throwable $exception) {
        if ($exception instanceof $class) {
            return;
        }
        fail(($message !== '' ? $message . ' — ' : '') . 'Exception salah: ' . $exception::class . ': ' . $exception->getMessage());
    }

    fail(($message !== '' ? $message . ' — ' : '') . 'Tidak melempar exception ' . $class);
}

function app(): App
{
    static $instance = null;

    if ($instance === null) {
        $instance = new App(dirname(__DIR__));
    }

    return $instance;
}

function pdo(): PDO
{
    return Database::pdo();
}

function resetSession(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        Session::start();
    }

    $_SESSION = [];
    unset($_COOKIE[\App\Services\PerangkatLoginService::cookieName()]);
    Auth::resetCache();
}

function loginAsUser(int $userId): void
{
    resetSession();
    Session::put((string) Config::get('auth.session_key', '_auth_principal'), [
        'type' => 'user',
        'id' => $userId,
    ]);
    Auth::resetCache();
}

function loginAsPeserta(int $pesertaId): void
{
    resetSession();
    Session::put((string) Config::get('auth.session_key', '_auth_principal'), [
        'type' => 'peserta',
        'id' => $pesertaId,
    ]);
    Auth::resetCache();
}

function withTransaction(callable $fn): mixed
{
    $pdo = pdo();
    $already = $pdo->inTransaction();

    if (!$already) {
        $pdo->beginTransaction();
    }

    try {
        return $fn($pdo);
    } finally {
        if (!$already && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}

function uniqueToken(string $prefix = 'tok'): string
{
    global $fixtureCounter;
    $fixtureCounter++;

    return $prefix . '-' . bin2hex(random_bytes(24)) . '-' . $fixtureCounter;
}

function seededDesaId(): int
{
    $id = pdo()->query('SELECT id FROM desa ORDER BY id ASC LIMIT 1')->fetchColumn();

    if ($id === false) {
        fail('Data desa belum ada. Jalankan migrasi dan KetuaSeeder terlebih dahulu.');
    }

    return (int) $id;
}

function seededKetuaId(): int
{
    $id = pdo()->query("SELECT id FROM users WHERE role = 'ketua_desa' ORDER BY id ASC LIMIT 1")->fetchColumn();

    if ($id === false) {
        fail('Akun ketua_desa belum ada. Jalankan KetuaSeeder terlebih dahulu.');
    }

    return (int) $id;
}

function createKelompokFixture(string $nama = 'Kelompok Uji'): int
{
    global $fixtureCounter;
    $fixtureCounter++;
    $now = date('Y-m-d H:i:s');
    $stmt = pdo()->prepare(
        'INSERT INTO kelompok (desa_id, nama, kode, aktif, created_at, updated_at) VALUES (?, ?, ?, 1, ?, ?)'
    );
    $stmt->execute([
        seededDesaId(),
        $nama,
        'UJI' . $fixtureCounter . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4)),
        $now,
        $now,
    ]);

    return (int) pdo()->lastInsertId();
}

/**
 * @return array{id: int, token: string, pin: string, role: string, kelompok_id: int|null}
 */
function createUserFixture(
    string $role,
    ?int $kelompokId = null,
    string $pin = '123456',
    int $aktif = 1
): array {
    global $fixtureCounter;
    $fixtureCounter++;
    $now = date('Y-m-d H:i:s');
    $token = uniqueToken('user');
    $hash = hash('sha256', $token);

    $stmt = pdo()->prepare(
        'INSERT INTO users
            (nama, role, desa_id, kelompok_id, pin_hash, qr_token_hash, qr_version, aktif,
             failed_pin_attempts, locked_until, last_login_at, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, 1, ?, 0, NULL, NULL, ?, ?)'
    );
    $stmt->execute([
        'Pengguna ' . $role . ' ' . $fixtureCounter,
        $role,
        seededDesaId(),
        $kelompokId,
        password_hash($pin, PASSWORD_DEFAULT),
        $hash,
        $aktif,
        $now,
        $now,
    ]);

    return [
        'id' => (int) pdo()->lastInsertId(),
        'token' => $token,
        'pin' => $pin,
        'role' => $role,
        'kelompok_id' => $kelompokId,
    ];
}

/**
 * @return array{id: int, token: string, kelompok_id: int}
 */
function createPesertaFixture(int $kelompokId, int $createdBy, ?string $rawToken = null, int $aktif = 1): array
{
    global $fixtureCounter;
    $fixtureCounter++;
    $token = $rawToken ?? uniqueToken('peserta');
    $now = date('Y-m-d H:i:s');

    $stmt = pdo()->prepare(
        'INSERT INTO peserta
            (kelompok_id, nama, tempat_lahir, tanggal_lahir, jenis_kelamin, domisili,
             no_wa, nama_ayah, no_wa_ayah, nama_ibu, no_wa_ibu, foto_path,
             qr_token_hash, qr_version, aktif, created_by, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, NULL, NULL, NULL, NULL, NULL, ?, ?, 1, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $kelompokId,
        'Peserta Uji ' . $fixtureCounter,
        'Bandung',
        '2010-01-01',
        'L',
        'Jl. Uji No. 1',
        'peserta/uji-' . $fixtureCounter . '.jpg',
        hash('sha256', $token),
        $aktif,
        $createdBy,
        $now,
        $now,
    ]);

    return [
        'id' => (int) pdo()->lastInsertId(),
        'token' => $token,
        'kelompok_id' => $kelompokId,
    ];
}

/** @param array<string, mixed> $data */
function postJson(string $path, array $data, string $ip, ?string $csrfToken): Response
{
    $headers = [
        'Content-Type' => 'application/json',
        'Accept' => 'application/json',
        'X-Requested-With' => 'XMLHttpRequest',
    ];

    if ($csrfToken !== null) {
        $headers['X-CSRF-Token'] = $csrfToken;
    }

    return app()->handle(Request::create('POST', $path, $data, $headers, $ip, 'TestAgent/1.0'));
}

/** @return array<string, mixed> */
function decodeJson(Response $response): array
{
    $decoded = json_decode($response->body(), true);

    if (!is_array($decoded)) {
        fail('Respons bukan JSON yang valid: ' . $response->body());
    }

    return $decoded;
}

function getHtml(string $path): Response
{
    return app()->handle(Request::create('GET', $path, [], ['Accept' => 'text/html'], '127.0.0.1', 'TestAgent/1.0'));
}

/** Membuat berkas JPEG sementara untuk pengujian unggah gambar. */
function buatGambarUji(int $lebar, int $tinggi): string
{
    $gambar = imagecreatetruecolor($lebar, $tinggi);
    $warna = imagecolorallocate($gambar, 120, 90, 200);
    imagefilledrectangle($gambar, 0, 0, $lebar, $tinggi, $warna);

    $path = (string) tempnam(sys_get_temp_dir(), 'kmm-uji-') . '.jpg';
    imagejpeg($gambar, $path, 90);
    imagedestroy($gambar);

    return $path;
}

/**
 * @return array{error: int, tmp_name: string, size: int, name: string, type: string}
 */
function fileUji(string $path): array
{
    return [
        'error' => UPLOAD_ERR_OK,
        'tmp_name' => $path,
        'size' => (int) filesize($path),
        'name' => basename($path),
        'type' => 'image/jpeg',
    ];
}

// ============================================================================
// Tes
// ============================================================================

test('Migrasi: 24 tabel dan 25 migrasi tercatat sesuai skema', function (): void {
    $expectedTables = [
        'audit_logs',
        'desa',
        'event_form_fields',
        'event_kelompok',
        'event_responses',
        'event_sesi',
        'events',
        'izin',
        'kas_transaksi',
        'kategori_usia',
        'kelompok',
        'login_attempts',
        'notulensi',
        'notulensi_hadir',
        'notulensi_lampiran',
        'passkeys',
        'perangkat_login',
        'peserta',
        'peserta_foto_request',
        'presensi',
        'settings',
        'shodaqoh_kas',
        'tabungan_pengajuan',
        'tabungan_transaksi',
        'users',
        'wa_outbox',
        'wa_template',
    ];

    $tables = pdo()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $tables = array_values(array_filter($tables, static fn (string $t): bool => $t !== 'phinxlog'));
    sort($tables);
    sort($expectedTables);

    assertSame($expectedTables, $tables, 'Daftar tabel tidak sesuai DATABASE.md');

    $migrationFiles = glob(dirname(__DIR__) . '/db/migrations/*.php') ?: [];
    $applied = (int) pdo()->query('SELECT COUNT(*) FROM phinxlog')->fetchColumn();
    assertSame(count($migrationFiles), $applied, 'Jumlah migrasi terpasang harus sama dengan file migrasi');
    assertSame(29, $applied);

    $kasCols = pdo()->query('SHOW COLUMNS FROM kas_transaksi')->fetchAll(PDO::FETCH_COLUMN);
    assertTrue(in_array('bentuk', $kasCols, true), 'kas_transaksi harus punya kolom bentuk');
    assertTrue(in_array('dihapus_at', $kasCols, true), 'kas_transaksi harus punya soft delete');

    $tabunganCols = pdo()->query('SHOW COLUMNS FROM tabungan_transaksi')->fetchAll(PDO::FETCH_COLUMN);
    assertTrue(in_array('dihapus_at', $tabunganCols, true), 'tabungan_transaksi harus punya soft delete');

    $auditCols = pdo()->query('SHOW COLUMNS FROM audit_logs')->fetchAll(PDO::FETCH_COLUMN);
    foreach (['actor_type', 'actor_id', 'modul', 'aksi', 'entitas', 'entitas_id', 'data_lama', 'data_baru'] as $col) {
        assertTrue(in_array($col, $auditCols, true), 'audit_logs kurang kolom ' . $col);
    }

    $settingKey = pdo()->query('SHOW KEYS FROM settings WHERE Key_name = \'PRIMARY\'')->fetch();
    assertSame('kunci', $settingKey['Column_name'] ?? null);

    $passkeyCredential = pdo()->query('SHOW COLUMNS FROM passkeys')->fetchAll(PDO::FETCH_COLUMN);
    assertTrue(in_array('credential_id', $passkeyCredential, true));
});

test('Seeder: ketua desa, desa, settings, dan audit awal tersedia serta idempoten', function (): void {
    assertSame(1, (int) pdo()->query('SELECT COUNT(*) FROM desa')->fetchColumn());
    $desaNama = (string) pdo()->query('SELECT nama FROM desa ORDER BY id LIMIT 1')->fetchColumn();
    assertTrue($desaNama !== '');

    $ketuaRows = pdo()->query("SELECT * FROM users WHERE role = 'ketua_desa'")->fetchAll();
    assertSame(1, count($ketuaRows), 'Harus ada tepat satu akun ketua_desa setelah seeder');
    $ketua = $ketuaRows[0];
    assertSame(1, (int) $ketua['aktif']);
    assertSame(null, $ketua['kelompok_id']);
    assertTrue(strlen((string) $ketua['pin_hash']) >= 50);
    assertTrue(str_starts_with((string) $ketua['pin_hash'], '$'), 'PIN harus disimpan sebagai hash');
    assertTrue(strlen((string) $ketua['qr_token_hash']) === 64);
    assertTrue(ctype_xdigit((string) $ketua['qr_token_hash']), 'qr_token_hash harus hex SHA-256');

    $settings = pdo()->query('SELECT kunci, nilai FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    assertSame($desaNama, $settings['nama_web'] ?? null);
    assertSame('15', $settings['presensi_buka_menit'] ?? null);
    assertSame('15', $settings['presensi_toleransi_menit'] ?? null);
    assertSame('0', $settings['wa_aktif'] ?? null);

    $seedAudit = pdo()->query("SELECT * FROM audit_logs WHERE modul = 'akun' AND aksi = 'create' AND keterangan = 'Seeder akun ketua KMM desa'")->fetchAll();
    assertSame(1, count($seedAudit), 'Seeder tidak boleh menulis audit ganda saat dijalankan ulang');
    $audit = $seedAudit[0];
    assertSame('sistem', $audit['actor_type']);
    assertNotContains('pin', strtolower((string) $audit['data_baru']));
    assertNotContains('token', strtolower((string) $audit['data_baru']));
});

test('Matriks hak akses: seluruh role dan resource terdefinisi dan aturan kunci benar', function (): void {
    $roles = Config::get('permissions.roles', []);
    $resources = Config::get('permissions.resources', []);
    $matrix = Config::get('permissions.matrix', []);

    foreach ($roles as $role) {
        assertTrue(isset($matrix[$role]), 'Role tidak ada di matriks: ' . $role);
        foreach ($resources as $resource) {
            assertTrue(array_key_exists($resource, $matrix[$role]), "Resource $resource tidak ada untuk role $role");
        }
    }

    assertTrue(Access::can('pembina_desa', 'kelompok', 'R'));
    assertFalse(Access::can('pembina_desa', 'kelompok', 'C'));
    assertFalse(Access::can('pembina_desa', 'kelompok', 'U'));
    assertFalse(Access::can('pembina_desa', 'kelompok', 'D'));

    assertFalse(Access::can('pembina_desa', 'pengaturan_situs', 'R'));
    assertFalse(Access::can('pembina_kelompok', 'pengaturan_situs', 'R'));
    assertFalse(Access::can('pembina_desa', 'akun', 'R'));
    assertFalse(Access::can('pembina_desa', 'kas_desa', 'R'));
    assertFalse(Access::can('pembina_desa', 'wa', 'R'));
    assertFalse(Access::can('pembina_desa', 'notulensi', 'R'));

    assertTrue(Access::can('ketua_desa', 'pengaturan_situs', 'C'));
    assertTrue(Access::can('ketua_desa', 'pengaturan_situs', 'R'));
    assertTrue(Access::can('ketua_desa', 'pengaturan_situs', 'U'));
    assertFalse(Access::can('ketua_desa', 'pengaturan_situs', 'D'));
    assertTrue(Access::can('ketua_desa', 'wa', 'D'));

    assertTrue(Access::can('ketua_kelompok', 'peserta', 'C'));
    assertTrue(Access::isOwnOnly('ketua_kelompok', 'peserta'));
    assertFalse(Access::isOwnOnly('ketua_desa', 'peserta'));

    assertTrue(Access::can('bendahara_desa', 'tabungan', 'C'));
    assertTrue(Access::can('bendahara_desa', 'kas_desa', 'D'));
    assertFalse(Access::can('bendahara_desa', 'peserta', 'R'));
    assertFalse(Access::can('bendahara_desa', 'kelompok', 'R'));

    assertTrue(Access::can('peserta', 'event_responses', 'U'));
    assertFalse(Access::can('peserta', 'event_responses', 'D'));
    assertTrue(Access::can('peserta', 'pengaturan_situs', 'R'));
    assertFalse(Access::can('peserta', 'kas_desa', 'R'));

    assertTrue(Access::isPembinaRole('pembina_desa'));
    assertTrue(Access::isPembinaRole('pembina_kelompok'));
    assertFalse(Access::isPembinaRole('ketua_desa'));
});

test('Scope: desa melihat semua kelompok, kelompok hanya miliknya, peserta hanya data sendiri', function (): void {
    withTransaction(function (): void {
        $ketuaId = seededKetuaId();
        $kelA = createKelompokFixture('Kelompok A');
        $kelB = createKelompokFixture('Kelompok B');
        $pesertaA = createPesertaFixture($kelA, $ketuaId);
        $pesertaB = createPesertaFixture($kelB, $ketuaId);

        $desaScope = Scope::for(['type' => 'user', 'role' => 'ketua_desa', 'id' => $ketuaId, 'kelompok_id' => null]);
        assertTrue($desaScope->isDesa());
        assertSame(null, $desaScope->kelompokIds());
        assertSame(null, $desaScope->kelompokId());
        assertTrue($desaScope->allowsKelompok($kelA));
        assertTrue($desaScope->allowsKelompok($kelB));
        assertSame(['1=1', []], $desaScope->constrain('p.kelompok_id'));
        $desaScope->assertKelompok($kelB);
        assertSame(null, $desaScope->ownPesertaId());

        $kelompokScope = Scope::for(['type' => 'user', 'role' => 'ketua_kelompok', 'id' => 999, 'kelompok_id' => $kelA]);
        assertFalse($kelompokScope->isDesa());
        assertTrue($kelompokScope->isKelompokScoped());
        assertSame([$kelA], $kelompokScope->kelompokIds());
        assertSame($kelA, $kelompokScope->kelompokId());
        assertTrue($kelompokScope->allowsKelompok($kelA));
        assertFalse($kelompokScope->allowsKelompok($kelB));
        assertSame(['p.kelompok_id IN (?)', [$kelA]], $kelompokScope->constrain('p.kelompok_id'));
        assertThrows(AccessDenied::class, static fn () => $kelompokScope->assertKelompok($kelB));
        $kelompokScope->assertKelompok($kelA);

        $pesertaScope = Scope::for(['type' => 'peserta', 'role' => 'peserta', 'id' => $pesertaA['id'], 'kelompok_id' => $kelA]);
        assertSame([], $pesertaScope->kelompokIds());
        assertFalse($pesertaScope->isDesa());
        assertFalse($pesertaScope->isKelompokScoped());
        assertSame(['1=0', []], $pesertaScope->constrain('kelompok_id'));
        assertFalse($pesertaScope->allowsKelompok($kelA));
        assertSame($pesertaA['id'], $pesertaScope->ownPesertaId());
        assertSame(null, $desaScope->ownPesertaId());

        [$rowsA] = Scope::queryKelompok('peserta', 'kelompok_id', $kelompokScope, ['aktif = ?'], [1]);
        $idsA = array_map(static fn (array $r): int => (int) $r['id'], $rowsA);
        assertSame([$pesertaA['id']], $idsA, 'Ketua kelompok tidak boleh melihat peserta kelompok lain');

        [$rowsDesa] = Scope::queryKelompok('peserta', 'kelompok_id', $desaScope, ['aktif = ?'], [1]);
        $idsDesa = array_map(static fn (array $r): int => (int) $r['id'], $rowsDesa);
        assertTrue(in_array($pesertaA['id'], $idsDesa, true));
        assertTrue(in_array($pesertaB['id'], $idsDesa, true));

        [$rowsPeserta] = Scope::queryKelompok('peserta', 'kelompok_id', $pesertaScope);
        assertSame([], $rowsPeserta, 'Peserta tidak boleh memakai query daftar ber-cakupan kelompok');
    });
});

test('Middleware role: setiap role hanya bisa mengakses endpoint yang diizinkan', function (): void {
    withTransaction(function (): void {
        $ketuaDesaId = seededKetuaId();
        $kelA = createKelompokFixture('Kelompok A');
        $kelB = createKelompokFixture('Kelompok B');

        $resourcesRoutes = [
            '/kelompok',
            '/peserta',
            '/kategori-usia',
            '/akun',
            '/foto',
            '/event/rutin',
            '/event/besar',
            '/presensi',
            '/izin',
            '/notulensi',
            '/kas',
            '/tabungan',
            '/shodaqoh',
            '/pengaturan/situs',
            '/pengaturan/qris',
            '/wa/template',
            '/wa/riwayat',
            '/wa/pengaturan',
            '/log',
            '/profil',
            '/passkey',
        ];

        $users = [];
        $allRoles = [
            'pembina_desa',
            'pembina_kelompok',
            'ketua_desa',
            'sekretaris_desa',
            'bendahara_desa',
            'divisi_administrasi',
            'divisi_presensi',
            'ketua_kelompok',
        ];

        foreach ($allRoles as $role) {
            $kelompokId = in_array($role, ['pembina_kelompok', 'ketua_kelompok'], true) ? $kelA : null;
            $fixture = createUserFixture($role, $kelompokId);
            $users[$role] = $fixture['id'];
        }

        $peserta = createPesertaFixture($kelA, $ketuaDesaId);

        $allowedNonPeserta = [
            'pembina_desa' => [
                '/dashboard', '/kelompok', '/peserta', '/kategori-usia', '/foto', '/event/rutin', '/event/besar',
                '/presensi', '/izin', '/profil', '/passkey',
            ],
            'pembina_kelompok' => [
                '/dashboard', '/kelompok', '/peserta', '/kategori-usia', '/foto', '/event/rutin', '/event/besar',
                '/presensi', '/izin', '/profil', '/passkey',
            ],
            'ketua_desa' => array_merge(['/dashboard'], $resourcesRoutes),
            'sekretaris_desa' => [
                '/dashboard', '/event/rutin', '/event/besar', '/presensi', '/izin', '/notulensi', '/profil', '/passkey',
            ],
            'bendahara_desa' => [
                '/dashboard', '/event/rutin', '/event/besar', '/kas', '/tabungan', '/shodaqoh', '/profil', '/passkey',
            ],
            'divisi_administrasi' => [
                '/dashboard', '/kelompok', '/peserta', '/kategori-usia', '/foto', '/event/rutin', '/event/besar',
                '/presensi', '/izin', '/profil', '/passkey',
            ],
            'divisi_presensi' => [
                '/dashboard', '/event/rutin', '/event/besar', '/presensi', '/izin', '/profil', '/passkey',
            ],
            'ketua_kelompok' => [
                '/dashboard', '/kelompok', '/peserta', '/kategori-usia', '/foto', '/event/rutin', '/event/besar',
                '/presensi', '/izin', '/profil', '/passkey',
            ],
        ];

        $allNonPesertaRoutes = array_merge(['/dashboard', '/beranda', '/event'], $resourcesRoutes);

        foreach ($allowedNonPeserta as $role => $allowed) {
            loginAsUser($users[$role]);

            foreach ($allNonPesertaRoutes as $path) {
                $expected = in_array($path, $allowed, true) ? 200 : 403;
                $response = getHtml($path);
                assertSame(
                    $expected,
                    $response->status(),
                    "Role $role mengakses $path"
                );

                if ($expected === 200) {
                    $headers = $response->headers();
                    assertContains('text/html', $headers['Content-Type'] ?? '', "Content-Type $role $path");
                    assertTrue(trim($response->body()) !== '', "Body kosong $role $path");
                }
            }

            // /beranda hanya untuk peserta.
            assertSame(403, getHtml('/beranda')->status(), "Role $role tidak boleh membuka /beranda");
            // /event adalah halaman peserta.
            assertSame(403, getHtml('/event')->status(), "Role $role tidak boleh membuka /event");
        }

        // Peserta
        loginAsPeserta($peserta['id']);
        $allowedPeserta = [
            '/beranda', '/event', '/izin', '/tabungan', '/foto',
            '/pengaturan/situs', '/pengaturan/qris', '/profil', '/passkey',
        ];
        $allPesertaRoutes = array_unique(array_merge(
            ['/beranda', '/event', '/dashboard', '/izin', '/tabungan', '/shodaqoh'],
            $resourcesRoutes
        ));

        foreach ($allPesertaRoutes as $path) {
            $expected = in_array($path, $allowedPeserta, true) ? 200 : 403;
            $response = getHtml($path);
            assertSame($expected, $response->status(), "Peserta mengakses $path");
        }

        // Ketua kelompok hanya bisa membuka data kelompok sendiri (scope ditegakkan di service/query).
        loginAsUser($users['ketua_kelompok']);
        $scope = Scope::for(Auth::principal());
        assertTrue($scope->allowsKelompok($kelA));
        assertFalse($scope->allowsKelompok($kelB));
        assertThrows(AccessDenied::class, static fn () => $scope->assertKelompok($kelB));
    });
});

test('Halaman login, tamu, redirect, dan 404 berfungsi', function (): void {
    resetSession();

    $login = getHtml('/login');
    assertSame(200, $login->status());
    assertContains('Masuk', $login->body());
    assertContains('name="csrf-token"', $login->body());
    assertContains('/assets/css/app.css', $login->body());
    assertContains('/assets/vendor/sweetalert2/sweetalert2.min.js', $login->body());
    assertContains('/assets/vendor/html5-qrcode/html5-qrcode.min.js', $login->body());
    assertNotContains('cdnjs', $login->body());
    assertNotContains('unpkg', $login->body());

    $dashboardGuest = getHtml('/dashboard');
    assertSame(302, $dashboardGuest->status());
    assertSame('/login', $dashboardGuest->headers()['Location'] ?? null);

    $berandaGuest = getHtml('/beranda');
    assertSame(302, $berandaGuest->status());
    assertSame('/login', $berandaGuest->headers()['Location'] ?? null);

    $rootGuest = getHtml('/');
    assertSame(302, $rootGuest->status());
    assertSame('/login', $rootGuest->headers()['Location'] ?? null);

    $notFoundHtml = getHtml('/tidak-ada-halaman-ini');
    assertSame(404, $notFoundHtml->status());
    assertContains('Halaman Tidak Ditemukan', $notFoundHtml->body());

    $notFoundJson = app()->handle(Request::create('GET', '/tidak-ada-halaman-ini', [], ['Accept' => 'application/json']));
    assertSame(404, $notFoundJson->status());
    $json = decodeJson($notFoundJson);
    assertSame('error', $json['status'] ?? null);
    assertSame('not_found', $json['code'] ?? null);

    withTransaction(function (): void {
        $kel = createKelompokFixture();
        $user = createUserFixture('ketua_kelompok', $kel);
        $peserta = createPesertaFixture($kel, seededKetuaId());

        loginAsUser($user['id']);
        $res = getHtml('/login');
        assertSame(302, $res->status());
        assertSame('/dashboard', $res->headers()['Location'] ?? null);

        loginAsPeserta($peserta['id']);
        $res = getHtml('/login');
        assertSame(302, $res->status());
        assertSame('/beranda', $res->headers()['Location'] ?? null);
    });
});

test('Login peserta: QR langsung masuk, sesi & CSRF diperbarui, audit dan hash tersimpan', function (): void {
    withTransaction(function (): void {
        resetSession();
        $kel = createKelompokFixture();
        $rawToken = uniqueToken('peserta-login');
        $peserta = createPesertaFixture($kel, seededKetuaId(), $rawToken);

        $csrf = Csrf::token();
        $sessionBefore = session_id();

        $res = postJson('/auth/qr', ['token' => $rawToken], '10.20.0.1', $csrf);
        assertSame(200, $res->status());
        $data = decodeJson($res);
        assertSame('success', $data['status'] ?? null);
        assertSame('qr_valid', $data['code'] ?? null);
        assertSame('beranda', $data['next'] ?? null);
        assertSame('/beranda', $data['redirect'] ?? null);

        assertTrue(Auth::isPeserta());
        assertSame($peserta['id'], Auth::principal()['id'] ?? null);
        assertNotSame($sessionBefore, session_id(), 'Session ID harus diregenerasi setelah login');
        assertNotSame($csrf, Csrf::token(), 'Token CSRF harus diregenerasi setelah login');

        $storedHash = (string) pdo()->query('SELECT qr_token_hash FROM peserta WHERE id = ' . $peserta['id'])->fetchColumn();
        assertSame(hash('sha256', $rawToken), $storedHash);
        assertNotSame($rawToken, $storedHash);

        $attempts = pdo()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND berhasil = 1');
        $attempts->execute(['10.20.0.1']);
        assertSame(1, (int) $attempts->fetchColumn());

        $rawIdentifier = pdo()->prepare('SELECT COUNT(*) FROM login_attempts WHERE identifier = ?');
        $rawIdentifier->execute([$rawToken]);
        assertSame(0, (int) $rawIdentifier->fetchColumn(), 'Token QR mentah tidak boleh masuk login_attempts');

        $audit = pdo()->prepare("SELECT * FROM audit_logs WHERE modul = 'auth' AND aksi = 'login' AND actor_type = 'peserta' AND actor_id = ? ORDER BY id DESC LIMIT 1");
        $audit->execute([$peserta['id']]);
        $row = $audit->fetch();
        assertTrue(is_array($row), 'Login peserta harus tercatat di audit_logs');
        assertSame('peserta', $row['entitas'] ?? null);

        $leak = pdo()->prepare('SELECT COUNT(*) FROM audit_logs WHERE data_lama LIKE ? OR data_baru LIKE ? OR keterangan LIKE ?');
        $leak->execute(['%' . $rawToken . '%', '%' . $rawToken . '%', '%' . $rawToken . '%']);
        assertSame(0, (int) $leak->fetchColumn(), 'Token QR mentah tidak boleh masuk audit_logs');
    });
});

test('Login non-peserta: QR lalu PIN, PIN salah dihitung, PIN benar mereset dan mencatat audit', function (): void {
    withTransaction(function (): void {
        resetSession();
        $kel = createKelompokFixture();
        $user = createUserFixture('ketua_kelompok', $kel, '135790');

        $csrf = Csrf::token();
        $sessionBefore = session_id();

        $qr = postJson('/auth/qr', ['token' => $user['token']], '10.20.0.2', $csrf);
        assertSame(200, $qr->status());
        $qrData = decodeJson($qr);
        assertSame('success', $qrData['status'] ?? null);
        assertSame('pin', $qrData['next'] ?? null);
        assertFalse(Auth::check(), 'Belum boleh login sebelum PIN benar');

        $pending = Session::get('_auth_pending');
        assertTrue(is_array($pending));
        assertSame($user['id'], $pending['user_id'] ?? null);

        $wrong = postJson('/auth/pin', ['pin' => '000000'], '10.20.0.2', $csrf);
        assertSame(422, $wrong->status());
        $wrongData = decodeJson($wrong);
        assertSame('error', $wrongData['status'] ?? null);
        assertSame('pin_salah', $wrongData['code'] ?? null);
        assertSame(4, $wrongData['attempts_left'] ?? null);
        assertFalse(Auth::check());

        $state = pdo()->query('SELECT failed_pin_attempts, locked_until, last_login_at FROM users WHERE id = ' . $user['id'])->fetch();
        assertSame(1, (int) $state['failed_pin_attempts']);
        assertSame(null, $state['locked_until']);
        assertSame(null, $state['last_login_at']);

        $right = postJson('/auth/pin', ['pin' => '135790'], '10.20.0.2', $csrf);
        assertSame(200, $right->status());
        $rightData = decodeJson($right);
        assertSame('success', $rightData['status'] ?? null);
        assertSame('login', $rightData['code'] ?? null);
        assertSame('/dashboard', $rightData['redirect'] ?? null);

        assertTrue(Auth::isUser());
        assertSame('ketua_kelompok', Auth::role());
        assertSame($user['id'], Auth::principal()['id'] ?? null);
        assertNotSame($sessionBefore, session_id(), 'Session ID harus diregenerasi setelah login PIN');
        assertNotSame($csrf, Csrf::token(), 'CSRF token harus diregenerasi setelah login PIN');

        $state = pdo()->query('SELECT failed_pin_attempts, locked_until, last_login_at FROM users WHERE id = ' . $user['id'])->fetch();
        assertSame(0, (int) $state['failed_pin_attempts']);
        assertSame(null, $state['locked_until']);
        assertTrue($state['last_login_at'] !== null);
        assertSame(null, Session::get('_auth_pending'));

        $attempts = pdo()->prepare('SELECT berhasil, COUNT(*) AS jumlah FROM login_attempts WHERE ip = ? GROUP BY berhasil ORDER BY berhasil');
        $attempts->execute(['10.20.0.2']);
        $counts = [];
        foreach ($attempts->fetchAll() as $row) {
            $counts[(int) $row['berhasil']] = (int) $row['jumlah'];
        }
        assertSame(1, $counts[0] ?? 0, '1 percobaan PIN salah harus tercatat');
        assertSame(1, $counts[1] ?? 0, '1 login berhasil harus tercatat');

        $audit = pdo()->prepare("SELECT * FROM audit_logs WHERE modul = 'auth' AND aksi = 'login' AND actor_type = 'user' AND actor_id = ? ORDER BY id DESC LIMIT 1");
        $audit->execute([$user['id']]);
        $row = $audit->fetch();
        assertTrue(is_array($row), 'Login non-peserta harus tercatat di audit_logs');
        assertSame('users', $row['entitas'] ?? null);
        assertNotContains('135790', (string) ($row['data_lama'] ?? '') . (string) ($row['data_baru'] ?? ''));

        $userQrHash = (string) pdo()->query('SELECT qr_token_hash FROM users WHERE id = ' . $user['id'])->fetchColumn();
        assertSame(hash('sha256', $user['token']), $userQrHash);
    });
});

test('PIN: format 6 digit divalidasi dan sesi pending yang kedaluwarsa ditolak', function (): void {
    withTransaction(function (): void {
        resetSession();
        $kel = createKelompokFixture();
        $user = createUserFixture('ketua_desa', null, '654321');

        $csrf = Csrf::token();

        $noPending = postJson('/auth/pin', ['pin' => '654321'], '10.20.0.3', $csrf);
        assertSame(422, $noPending->status());
        assertSame('pending_expired', decodeJson($noPending)['code'] ?? null);

        $qr = postJson('/auth/qr', ['token' => $user['token']], '10.20.0.3', $csrf);
        assertSame(200, $qr->status());

        $badFormat = postJson('/auth/pin', ['pin' => '12345'], '10.20.0.3', $csrf);
        assertSame(422, $badFormat->status());
        assertSame('pin_format', decodeJson($badFormat)['code'] ?? null);
        assertSame(0, (int) pdo()->query('SELECT failed_pin_attempts FROM users WHERE id = ' . $user['id'])->fetchColumn());

        $nonDigit = postJson('/auth/pin', ['pin' => 'abcdef'], '10.20.0.3', $csrf);
        assertSame(422, $nonDigit->status());
        assertSame('pin_format', decodeJson($nonDigit)['code'] ?? null);

        $pending = Session::get('_auth_pending');
        $pending['expires_at'] = time() - 1;
        Session::put('_auth_pending', $pending);

        $expired = postJson('/auth/pin', ['pin' => '654321'], '10.20.0.3', $csrf);
        assertSame(422, $expired->status());
        assertSame('pending_expired', decodeJson($expired)['code'] ?? null);
        assertFalse(Auth::check());
    });
});

test('PIN salah 5 kali: akun terkunci 15 menit, tetap ditolak saat terkunci, pulih setelah kedaluwarsa', function (): void {
    withTransaction(function (): void {
        resetSession();
        $kel = createKelompokFixture();
        $user = createUserFixture('divisi_administrasi', null, '112233');
        $ip = '10.20.0.4';
        $csrf = Csrf::token();

        assertSame(200, postJson('/auth/qr', ['token' => $user['token']], $ip, $csrf)->status());

        for ($i = 1; $i <= 4; $i++) {
            $res = postJson('/auth/pin', ['pin' => '000000'], $ip, $csrf);
            assertSame(422, $res->status(), 'Percobaan salah ke-' . $i);
            $data = decodeJson($res);
            assertSame('pin_salah', $data['code'] ?? null);
            assertSame(5 - $i, $data['attempts_left'] ?? null);
        }

        $fifth = postJson('/auth/pin', ['pin' => '000000'], $ip, $csrf);
        assertSame(423, $fifth->status());
        $fifthData = decodeJson($fifth);
        assertSame('akun_terkunci', $fifthData['code'] ?? null);
        assertTrue(($fifthData['reset_pin'] ?? false) === true, 'Respons kunci harus menyediakan tombol reset PIN');
        assertTrue(!empty($fifthData['locked_until']));
        assertFalse(Auth::check());

        $state = pdo()->query('SELECT failed_pin_attempts, locked_until FROM users WHERE id = ' . $user['id'])->fetch();
        assertSame(5, (int) $state['failed_pin_attempts']);
        assertTrue($state['locked_until'] !== null);
        $lockedTs = strtotime((string) $state['locked_until']);
        assertTrue($lockedTs !== false && $lockedTs > time() + 5 * 60, 'Kunci harus sekitar 15 menit ke depan');

        $correctWhileLocked = postJson('/auth/pin', ['pin' => '112233'], $ip, $csrf);
        assertSame(423, $correctWhileLocked->status());
        assertSame('akun_terkunci', decodeJson($correctWhileLocked)['code'] ?? null);
        assertFalse(Auth::check());

        $past = date('Y-m-d H:i:s', time() - 60);
        $update = pdo()->prepare('UPDATE users SET locked_until = ? WHERE id = ?');
        $update->execute([$past, $user['id']]);

        $afterExpiry = postJson('/auth/pin', ['pin' => '112233'], $ip, $csrf);
        assertSame(200, $afterExpiry->status());
        assertSame('success', decodeJson($afterExpiry)['status'] ?? null);
        assertTrue(Auth::isUser());

        $state = pdo()->query('SELECT failed_pin_attempts, locked_until FROM users WHERE id = ' . $user['id'])->fetch();
        assertSame(0, (int) $state['failed_pin_attempts']);
        assertSame(null, $state['locked_until']);
    });
});

test('Batas percobaan per IP: 20 kegagalan dalam 15 menit mengembalikan rate_limited', function (): void {
    withTransaction(function (): void {
        resetSession();
        $user = createUserFixture('ketua_desa', null, '778899');
        $ip = '10.20.0.99';
        $csrf = Csrf::token();

        for ($i = 0; $i < 20; $i++) {
            LoginAttempt::record($ip, null, false);
        }

        $blocked = postJson('/auth/qr', ['token' => $user['token']], $ip, $csrf);
        assertSame(429, $blocked->status());
        assertSame('rate_limited', decodeJson($blocked)['code'] ?? null);
        assertFalse(Auth::check());

        $otherIp = postJson('/auth/qr', ['token' => $user['token']], '10.20.1.1', $csrf);
        assertSame(200, $otherIp->status());
        assertSame('pin', decodeJson($otherIp)['next'] ?? null);
    });
});

test('QR tidak dikenal, akun nonaktif, dan cakupan tidak sah memakai pesan generik', function (): void {
    withTransaction(function (): void {
        resetSession();
        $kel = createKelompokFixture();
        $ketuaId = seededKetuaId();
        $inactivePeserta = createPesertaFixture($kel, $ketuaId, uniqueToken('inactive-peserta'), 0);
        $inactiveUser = createUserFixture('ketua_desa', null, '111111', 0);

        $invalidScopeToken = uniqueToken('invalid-scope');
        $now = date('Y-m-d H:i:s');
        $stmt = pdo()->prepare(
            'INSERT INTO users
                (nama, role, desa_id, kelompok_id, pin_hash, qr_token_hash, qr_version, aktif,
                 failed_pin_attempts, locked_until, last_login_at, created_at, updated_at)
             VALUES (?, ?, ?, NULL, ?, ?, 1, 1, 0, NULL, NULL, ?, ?)'
        );
        $stmt->execute([
            'Ketua Tanpa Kelompok',
            'ketua_kelompok',
            seededDesaId(),
            password_hash('111111', PASSWORD_DEFAULT),
            hash('sha256', $invalidScopeToken),
            $now,
            $now,
        ]);

        $csrf = Csrf::token();
        $expectedMessage = 'QR tidak dikenali atau akun tidak aktif.';

        foreach ([
            ['10.20.0.5', uniqueToken('unknown')],
            ['10.20.0.6', $inactivePeserta['token']],
            ['10.20.0.7', $inactiveUser['token']],
            ['10.20.0.8', $invalidScopeToken],
        ] as [$ip, $token]) {
            $res = postJson('/auth/qr', ['token' => $token], $ip, $csrf);
            assertSame(422, $res->status());
            $data = decodeJson($res);
            assertSame('qr_invalid', $data['code'] ?? null);
            assertSame($expectedMessage, $data['message'] ?? null);
            assertNotContains($token, $res->body());
            assertFalse(Auth::check());
        }

        $failures = (int) pdo()->query("SELECT COUNT(*) FROM login_attempts WHERE berhasil = 0 AND ip IN ('10.20.0.5','10.20.0.6','10.20.0.7','10.20.0.8')")->fetchColumn();
        assertSame(4, $failures);
    });
});

test('CSRF: semua POST wajib token yang valid', function (): void {
    withTransaction(function (): void {
        resetSession();
        $kel = createKelompokFixture();
        $peserta = createPesertaFixture($kel, seededKetuaId());

        $noToken = postJson('/auth/qr', ['token' => $peserta['token']], '10.30.0.1', null);
        assertSame(403, $noToken->status());
        assertSame('csrf_invalid', decodeJson($noToken)['code'] ?? null);
        assertFalse(Auth::check());

        $wrongToken = postJson('/auth/qr', ['token' => $peserta['token']], '10.30.0.1', 'token-salah');
        assertSame(403, $wrongToken->status());
        assertSame('csrf_invalid', decodeJson($wrongToken)['code'] ?? null);
        assertFalse(Auth::check());

        $htmlPost = app()->handle(Request::create(
            'POST',
            '/auth/qr',
            ['token' => $peserta['token']],
            ['Content-Type' => 'application/x-www-form-urlencoded', 'Accept' => 'text/html'],
            '10.30.0.1'
        ));
        assertSame(403, $htmlPost->status());
        assertContains('Sesi keamanan tidak valid', $htmlPost->body());

        $attempts = (int) pdo()->query("SELECT COUNT(*) FROM login_attempts WHERE ip = '10.30.0.1'")->fetchColumn();
        assertSame(0, $attempts, 'Request yang gagal CSRF tidak boleh diproses controller');

        $csrf = Csrf::token();
        $ok = postJson('/auth/qr', ['token' => $peserta['token']], '10.30.0.1', $csrf);
        assertSame(200, $ok->status());
        assertTrue(Auth::isPeserta());
    });
});

test('Logout: pembina tetap bisa keluar, sesi dibersihkan, logout tercatat di audit', function (): void {
    withTransaction(function (): void {
        $pembina = createUserFixture('pembina_desa', null, '222222');
        loginAsUser($pembina['id']);
        $csrf = Csrf::token();
        $sessionBefore = session_id();

        $res = app()->handle(Request::create(
            'POST',
            '/auth/logout',
            ['_token' => $csrf],
            ['Accept' => 'text/html'],
            '10.30.0.2',
            'TestAgent/1.0'
        ));

        assertSame(302, $res->status(), 'Pembina harus tetap bisa logout');
        assertSame('/login', $res->headers()['Location'] ?? null);
        assertFalse(Auth::check());
        assertSame(null, Auth::principal());
        assertNotSame($sessionBefore, session_id(), 'Session ID harus berganti setelah logout');

        $audit = pdo()->prepare("SELECT * FROM audit_logs WHERE modul = 'auth' AND aksi = 'logout' AND actor_type = 'user' AND actor_id = ? ORDER BY id DESC LIMIT 1");
        $audit->execute([$pembina['id']]);
        $row = $audit->fetch();
        assertTrue(is_array($row), 'Logout harus tercatat di audit_logs');
        assertSame('users', $row['entitas'] ?? null);
        assertSame('10.30.0.2', $row['ip'] ?? null);
    });
});

test('Pembina read-only: POST ditolak 403 oleh middleware, GET tetap boleh', function (): void {
    withTransaction(function (): void {
        $kel = createKelompokFixture();
        $pembina = createUserFixture('pembina_kelompok', $kel, '333333');
        $ketua = createUserFixture('ketua_desa', null, '444444');

        $router = new Router();
        $router->get('/uji', [TestEchoController::class, 'get'], ['auth']);
        $router->post('/uji', [TestEchoController::class, 'post'], ['auth']);

        loginAsUser($pembina['id']);
        $csrf = Csrf::token();

        $getRes = $router->dispatch(Request::create('GET', '/uji', [], ['Accept' => 'text/html']));
        assertSame(200, $getRes->status());
        assertSame('ok-get', $getRes->body());

        $postRes = $router->dispatch(Request::create(
            'POST',
            '/uji',
            ['x' => '1'],
            ['Accept' => 'application/json', 'X-CSRF-Token' => $csrf],
            '10.40.0.1'
        ));
        assertSame(403, $postRes->status());
        assertSame('forbidden', decodeJson($postRes)['code'] ?? null);
        assertNotContains('ok-post', $postRes->body());

        // Role non-pembina tetap boleh POST.
        loginAsUser($ketua['id']);
        $csrfKetua = Csrf::token();
        $okPost = $router->dispatch(Request::create(
            'POST',
            '/uji',
            ['x' => '1'],
            ['Accept' => 'application/json', 'X-CSRF-Token' => $csrfKetua],
            '10.40.0.2'
        ));
        assertSame(200, $okPost->status());
        assertSame('ok-post', $okPost->body());
    });
});

test('Sesi: perubahan status aktif dan cakupan pengguna memutus akses', function (): void {
    withTransaction(function (): void {
        $kel = createKelompokFixture();
        $user = createUserFixture('ketua_kelompok', $kel);
        $peserta = createPesertaFixture($kel, seededKetuaId());
        $sesiKey = (string) Config::get('auth.session_key', '_auth_principal');

        loginAsUser($user['id']);
        assertTrue(Auth::isUser());
        pdo()->exec('UPDATE users SET aktif = 0 WHERE id = ' . $user['id']);
        Auth::resetCache();
        assertSame(null, Auth::principal());
        assertSame(null, Session::get($sesiKey), 'Sesi untuk akun nonaktif harus dihapus');

        $invalidScope = createUserFixture('ketua_kelompok', $kel);
        pdo()->exec('UPDATE users SET kelompok_id = NULL WHERE id = ' . $invalidScope['id']);
        loginAsUser($invalidScope['id']);
        assertSame(null, Auth::principal(), 'Ketua kelompok tanpa kelompok_id harus ditolak');

        loginAsPeserta($peserta['id']);
        assertTrue(Auth::isPeserta());
        pdo()->exec('UPDATE peserta SET aktif = 0 WHERE id = ' . $peserta['id']);
        Auth::resetCache();
        assertSame(null, Auth::principal());
        assertSame(null, Session::get($sesiKey));
    });
});

test('AuditLog::catat: data sensitif diredaksi dan rollback transaksi membatalkan log', function (): void {
    withTransaction(function (): void {
        $marker = 'uji-redaksi-' . uniqueToken();
        AuditLog::catat(
            'sistem',
            null,
            'uji',
            'redaksi',
            'uji',
            1,
            ['pin' => '999999', 'nested' => ['qr_token' => 'raw-token-abc', 'nama' => 'Aman']],
            ['password' => 'rahasia', 'pin_hash' => 'hash', 'field' => 'nilai-baik'],
            $marker,
            '10.50.0.1',
            'TestAgent'
        );

        $stmt = pdo()->prepare('SELECT * FROM audit_logs WHERE keterangan = ?');
        $stmt->execute([$marker]);
        $row = $stmt->fetch();
        assertTrue(is_array($row));
        $combined = (string) $row['data_lama'] . (string) $row['data_baru'];
        assertNotContains('999999', $combined);
        assertNotContains('raw-token-abc', $combined);
        assertNotContains('rahasia', $combined);
        assertNotContains('"pin_hash": "hash"', $combined);
        assertNotContains('"pin_hash":"hash"', $combined);
        assertContains('[redacted]', $combined);
        assertContains('Aman', (string) $row['data_lama']);
        assertContains('nilai-baik', (string) $row['data_baru']);
    });

    $marker = 'uji-rollback-' . uniqueToken();
    pdo()->beginTransaction();

    try {
        AuditLog::catat('sistem', null, 'uji', 'rollback', 'uji', 2, null, ['x' => 1], $marker, null, null);
        throw new RuntimeException('gagal simulasi');
    } catch (RuntimeException) {
        if (pdo()->inTransaction()) {
            pdo()->rollBack();
        }
    }

    $stmt = pdo()->prepare('SELECT COUNT(*) FROM audit_logs WHERE keterangan = ?');
    $stmt->execute([$marker]);
    assertSame(0, (int) $stmt->fetchColumn(), 'Audit dalam transaksi yang di-rollback tidak boleh tersimpan');
});

test('Output HTML di-escape dan seluruh aset lokal tersedia', function (): void {
    withTransaction(function (): void {
        $payload = '<script>alert("xss")</script>';
        $stmt = pdo()->prepare('UPDATE settings SET nilai = ? WHERE kunci = ?');
        $stmt->execute([$payload, 'nama_web']);

        loginAsUser(seededKetuaId());
        $res = getHtml('/dashboard');
        assertSame(200, $res->status());
        assertNotContains($payload, $res->body(), 'Nama web berbahaya tidak boleh tampil mentah');
        assertContains('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', $res->body());
    });

    $root = dirname(__DIR__);
    $assets = [
        'public/assets/css/app.css',
        'public/assets/js/app.js',
        'public/assets/js/login.js',
        'public/assets/vendor/sweetalert2/sweetalert2.min.js',
        'public/assets/vendor/sweetalert2/sweetalert2.min.css',
        'public/assets/vendor/html5-qrcode/html5-qrcode.min.js',
        'public/assets/vendor/cropperjs/cropper.min.js',
        'public/assets/vendor/cropperjs/cropper.min.css',
        'public/assets/js/crop.js',
        'public/assets/fonts/lexend-latin-400-normal.woff2',
        'public/assets/fonts/lexend-latin-600-normal.woff2',
        'public/assets/fonts/source-sans-3-latin-400-normal.woff2',
        'public/assets/fonts/source-sans-3-latin-600-normal.woff2',
    ];

    foreach ($assets as $asset) {
        $file = $root . '/' . $asset;
        assertTrue(is_file($file), 'Aset lokal tidak ditemukan: ' . $asset);
        assertTrue(filesize($file) > 0, 'Aset lokal kosong: ' . $asset);
    }

    $css = (string) file_get_contents($root . '/public/assets/css/app.css');
    assertContains('--color-primary', $css);
    assertContains('.btn-primary', $css);

    $views = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/app/Views'));
    foreach ($views as $file) {
        if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
            $contents = (string) file_get_contents($file->getPathname());
            assertNotContains('cdnjs', $contents, 'View tidak boleh bergantung CDN: ' . $file->getFilename());
            assertNotContains('unpkg', $contents, 'View tidak boleh bergantung CDN: ' . $file->getFilename());
        }
    }
});

test('Akun baru: QR mengarah ke pembuatan PIN, PIN sendiri tersimpan sebagai hash, audit tanpa PIN', function (): void {
    withTransaction(function (): void {
        resetSession();
        $kel = createKelompokFixture();
        $user = createUserFixture('ketua_kelompok', $kel);
        pdo()->exec('UPDATE users SET pin_hash = NULL WHERE id = ' . $user['id']);

        $csrf = Csrf::token();
        $qr = postJson('/auth/qr', ['token' => $user['token']], '10.60.0.1', $csrf);
        assertSame(200, $qr->status());
        $qrData = decodeJson($qr);
        assertSame('success', $qrData['status'] ?? null);
        assertSame('buat_pin', $qrData['next'] ?? null);
        assertFalse(Auth::check());

        $beda = postJson('/auth/pin-baru', ['pin' => '246810', 'pin_konfirmasi' => '111111'], '10.60.0.1', $csrf);
        assertSame(422, $beda->status());
        assertSame('pin_konfirmasi', decodeJson($beda)['code'] ?? null);

        $ok = postJson('/auth/pin-baru', ['pin' => '246810', 'pin_konfirmasi' => '246810'], '10.60.0.1', $csrf);
        assertSame(200, $ok->status());
        $okData = decodeJson($ok);
        assertSame('success', $okData['status'] ?? null);
        assertSame('/dashboard', $okData['redirect'] ?? null);
        assertTrue(Auth::isUser());
        assertSame($user['id'], Auth::principal()['id'] ?? null);

        $hash = (string) pdo()->query('SELECT pin_hash FROM users WHERE id = ' . $user['id'])->fetchColumn();
        assertNotSame('246810', $hash);
        assertTrue(password_verify('246810', $hash), 'PIN harus tersimpan sebagai hash');

        $audit = pdo()->prepare("SELECT * FROM audit_logs WHERE modul = 'akun' AND aksi = 'pin.buat' AND actor_id = ? ORDER BY id DESC LIMIT 1");
        $audit->execute([$user['id']]);
        $row = $audit->fetch();
        assertTrue(is_array($row), 'Pembuatan PIN harus tercatat di audit_logs');
        $gabungan = (string) ($row['data_lama'] ?? '') . (string) ($row['data_baru'] ?? '');
        assertNotContains('246810', $gabungan, 'PIN mentah tidak boleh masuk audit_logs');

        // Login berikutnya memakai PIN yang sudah dibuat.
        resetSession();
        $csrf2 = Csrf::token();
        $qr2 = postJson('/auth/qr', ['token' => $user['token']], '10.60.0.2', $csrf2);
        assertSame('pin', decodeJson($qr2)['next'] ?? null);
        $login = postJson('/auth/pin', ['pin' => '246810'], '10.60.0.2', $csrf2);
        assertSame(200, $login->status());
        assertTrue(Auth::isUser());
    });
});

test('Data peserta: ketua kelompok hanya melihat kelompoknya dan tidak bisa mengubah peserta kelompok lain', function (): void {
    withTransaction(function (): void {
        $ketuaDesaId = seededKetuaId();
        $kelA = createKelompokFixture('Kelompok Cakupan A');
        $kelB = createKelompokFixture('Kelompok Cakupan B');
        $pesertaA = createPesertaFixture($kelA, $ketuaDesaId);
        $pesertaB = createPesertaFixture($kelB, $ketuaDesaId);
        $ketuaA = createUserFixture('ketua_kelompok', $kelA);

        loginAsUser($ketuaA['id']);
        $principal = Auth::principal();
        assertTrue(is_array($principal));

        $scope = Scope::for($principal);
        $hasil = Peserta::daftar(['status' => 'semua'], $scope->kelompokIds(), 1, 50);
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $hasil['rows']);
        assertTrue(in_array($pesertaA['id'], $ids, true));
        assertFalse(in_array($pesertaB['id'], $ids, true), 'Peserta kelompok lain tidak boleh tampil');

        assertThrows(
            AccessDenied::class,
            static fn () => (new \App\Services\PesertaService())->aturAktif(
                $pesertaB['id'],
                false,
                $principal,
                Request::create('POST', '/peserta/' . $pesertaB['id'] . '/aktif', [], [], '10.61.0.1')
            )
        );

        // Ketua desa tetap bisa melihat semua kelompok.
        loginAsUser($ketuaDesaId);
        $hasilDesa = Peserta::daftar(['status' => 'semua'], Scope::for(Auth::principal())->kelompokIds(), 1, 50);
        $idsDesa = array_map(static fn (array $row): int => (int) $row['id'], $hasilDesa['rows']);
        assertTrue(in_array($pesertaA['id'], $idsDesa, true));
        assertTrue(in_array($pesertaB['id'], $idsDesa, true));
    });
});

test('Foto peserta: rasio 3:4 dan ukuran sumber divalidasi, hasil disimpan 600x800', function (): void {
    $sumber = buatGambarUji(300, 400);
    $kotak = buatGambarUji(400, 400);
    $kecil = buatGambarUji(200, 266);
    $tersimpan = null;

    try {
        $path = FotoService::simpan(fileUji($sumber), 'uji-foto');
        $tersimpan = $path;
        $absolut = UploadGambar::dasar() . '/' . $path;
        assertTrue(is_file($absolut), 'File hasil harus tersimpan di storage/uploads');

        $info = getimagesize($absolut);
        assertTrue(is_array($info));
        assertSame(600, (int) $info[0]);
        assertSame(800, (int) $info[1]);
        assertSame('image/jpeg', (string) ($info['mime'] ?? ''));

        assertThrows(ValidasiException::class, static fn () => FotoService::simpan(fileUji($kotak), 'uji-foto'));
        assertThrows(ValidasiException::class, static fn () => FotoService::simpan(fileUji($kecil), 'uji-foto'));

        $luar = UploadGambar::pathAman('../../.env');
        assertSame(null, $luar, 'Path traversal harus ditolak');
    } finally {
        if (is_string($tersimpan)) {
            UploadGambar::hapus($tersimpan);
        }
        @unlink($sumber);
        @unlink($kotak);
        @unlink($kecil);
    }
});

test('Permohonan foto: satu aktif per peserta, hanya ketua desa/divisi administrasi yang memproses', function (): void {
    $sumber = buatGambarUji(300, 400);
    $sumber2 = buatGambarUji(300, 400);
    $baru = null;

    try {
        withTransaction(function () use ($sumber, $sumber2, &$baru): void {
            $kel = createKelompokFixture();
            $peserta = createPesertaFixture($kel, seededKetuaId());
            $ketuaDesa = createUserFixture('ketua_desa');
            $ketuaKelompok = createUserFixture('ketua_kelompok', $kel);

            loginAsPeserta($peserta['id']);
            $principalPeserta = Auth::principal();
            $pendingPath = FotoService::simpan(fileUji($sumber), 'peserta_pending');
            $requestId = FotoRequest::buat($peserta['id'], $pendingPath);

            assertThrows(
                ValidasiException::class,
                static fn () => (new FotoRequestService())->ajukan(
                    fileUji($sumber2),
                    $principalPeserta,
                    Request::create('POST', '/foto', [], [], '10.62.0.1')
                ),
                'Satu peserta hanya boleh punya satu permohonan aktif'
            );

            loginAsUser($ketuaKelompok['id']);
            assertThrows(
                AccessDenied::class,
                static fn () => (new FotoRequestService())->setujui(
                    $requestId,
                    Auth::principal(),
                    Request::create('POST', '/foto/' . $requestId . '/setujui', [], [], '10.62.0.2')
                ),
                'Ketua kelompok tidak boleh menyetujui permohonan foto'
            );

            loginAsUser($ketuaDesa['id']);
            (new FotoRequestService())->setujui(
                $requestId,
                Auth::principal(),
                Request::create('POST', '/foto/' . $requestId . '/setujui', [], [], '10.62.0.3')
            );

            $row = Peserta::findById($peserta['id']);
            assertTrue(is_array($row));
            $baru = (string) $row['foto_path'];
            assertTrue(str_starts_with($baru, 'peserta/'), 'Foto baru harus dipindah ke folder peserta');
            assertTrue(is_file(UploadGambar::dasar() . '/' . $baru));

            $status = pdo()->query('SELECT status FROM peserta_foto_request WHERE id = ' . $requestId)->fetchColumn();
            assertSame('disetujui', $status);

            $audit = pdo()->prepare("SELECT COUNT(*) FROM audit_logs WHERE modul = 'foto_peserta' AND aksi = 'foto.setujui' AND entitas_id = ?");
            $audit->execute([$requestId]);
            assertSame(1, (int) $audit->fetchColumn(), 'Persetujuan foto harus tercatat di audit_logs');
        });
    } finally {
        if (is_string($baru)) {
            UploadGambar::hapus($baru);
        }
        @unlink($sumber);
        @unlink($sumber2);
    }
});

test('Data master: akun baru langsung aktif dan foto peserta yang diubah tersimpan di foto_path', function (): void {
    $sumber = buatGambarUji(300, 400);
    $fotoLama = null;
    $fotoBaru = null;

    try {
        withTransaction(function () use ($sumber, &$fotoLama, &$fotoBaru): void {
            $ketuaDesaId = seededKetuaId();
            loginAsUser($ketuaDesaId);
            $principal = Auth::principal();
            assertTrue(is_array($principal));
            $request = Request::create('POST', '/akun', [], [], '10.70.0.1');

            $akunBaru = (new AkunService())->buat(
                ['nama' => 'Bendahara Baru Uji', 'role' => 'bendahara_desa'],
                $principal,
                $request
            );
            $akun = User::findById($akunBaru['id']);
            assertTrue(is_array($akun));
            assertSame(1, (int) $akun['aktif'], 'Akun baru harus langsung aktif');
            assertSame(null, $akun['pin_hash'], 'Akun baru belum punya PIN');
            assertSame(hash('sha256', $akunBaru['token']), (string) $akun['qr_token_hash']);

            $kel = createKelompokFixture('Kelompok Foto Uji');
            $peserta = createPesertaFixture($kel, $ketuaDesaId);

            $fotoLama = FotoService::simpan(fileUji($sumber), 'peserta');
            pdo()->prepare('UPDATE peserta SET foto_path = ? WHERE id = ?')->execute([$fotoLama, $peserta['id']]);
            assertTrue(is_file(UploadGambar::dasar() . '/' . $fotoLama));

            (new PesertaService())->ubah(
                $peserta['id'],
                [
                    'kelompok_id' => $kel,
                    'nama' => 'Peserta Foto Baru',
                    'tempat_lahir' => 'Bandung',
                    'tanggal_lahir' => '2010-01-01',
                    'jenis_kelamin' => 'L',
                    'domisili' => 'Jl. Uji No. 2',
                    'no_wa' => '081234567890',
                ],
                fileUji($sumber),
                $principal,
                Request::create('POST', '/peserta/' . $peserta['id'], [], [], '10.70.0.2')
            );

            $row = Peserta::findById($peserta['id']);
            assertTrue(is_array($row));
            $fotoBaru = (string) $row['foto_path'];
            assertNotSame($fotoLama, $fotoBaru, 'foto_path harus berubah ke berkas baru');
            assertTrue(is_file(UploadGambar::dasar() . '/' . $fotoBaru));
            assertFalse(is_file(UploadGambar::dasar() . '/' . $fotoLama), 'Foto lama harus dihapus');
            assertSame('6281234567890', (string) $row['no_wa'], 'Nomor WA harus dinormalisasi');

            $audit = pdo()->prepare("SELECT COUNT(*) FROM audit_logs WHERE modul = 'peserta' AND aksi = 'update' AND entitas_id = ?");
            $audit->execute([$peserta['id']]);
            assertSame(1, (int) $audit->fetchColumn(), 'Ubah peserta harus tercatat di audit_logs');
        });
    } finally {
        if (is_string($fotoLama)) {
            UploadGambar::hapus($fotoLama);
        }
        if (is_string($fotoBaru)) {
            UploadGambar::hapus($fotoBaru);
        }
        @unlink($sumber);
    }
});

test('Cakupan kelompok: ketua kelompok hanya melihat kelompoknya di daftar kelompok', function (): void {
    withTransaction(function (): void {
        $kelA = createKelompokFixture('Kelompok Cakupan Daftar A');
        $kelB = createKelompokFixture('Kelompok Cakupan Daftar B');
        $ketuaA = createUserFixture('ketua_kelompok', $kelA);

        loginAsUser($ketuaA['id']);
        $scope = Scope::for(Auth::principal());
        $rows = Kelompok::semua($scope->kelompokIds());
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);

        assertTrue(in_array($kelA, $ids, true));
        assertFalse(in_array($kelB, $ids, true), 'Kelompok lain tidak boleh tampil');
    });
});

test('Halaman data master tampil 200 saat berisi data', function (): void {
    withTransaction(function (): void {
        $ketuaId = seededKetuaId();
        $kel = createKelompokFixture('Kelompok Render Uji');
        $peserta = createPesertaFixture($kel, $ketuaId);
        $pesertaLain = createPesertaFixture($kel, $ketuaId);
        $akun = createUserFixture('ketua_kelompok', $kel);
        KategoriUsia::buat([
            'nama' => 'Kategori Render ' . random_int(1000, 9999),
            'usia_min' => 5,
            'usia_max' => 9,
            'urutan' => 1,
            'aktif' => 1,
        ]);

        $halaman = [
            '/kelompok',
            '/kelompok/tambah',
            '/kelompok/' . $kel . '/ubah',
            '/kategori-usia',
            '/kategori-usia/tambah',
            '/peserta',
            '/peserta/tambah',
            '/peserta/' . $peserta['id'],
            '/peserta/' . $peserta['id'] . '/ubah',
            '/peserta/' . $peserta['id'] . '/qr',
            '/akun',
            '/akun/tambah',
            '/akun/' . $akun['id'] . '/ubah',
            '/pengaturan/situs',
            '/pengaturan/qris',
            '/profil',
        ];

        loginAsUser($ketuaId);

        foreach ($halaman as $path) {
            $response = getHtml($path);
            assertSame(200, $response->status(), 'Halaman ' . $path . ' harus tampil');
            assertNotContains('Fatal error', $response->body(), 'Halaman ' . $path . ' tidak boleh fatal');
        }
    });
});

test('Hak akses Fase 2: role tanpa izin ditolak 403 pada endpoint data master dan pengaturan', function (): void {
    withTransaction(function (): void {
        $kel = createKelompokFixture('Kelompok Hak Akses F2');
        $ketuaId = seededKetuaId();
        $peserta = createPesertaFixture($kel, $ketuaId);
        $pesertaLain = createPesertaFixture($kel, $ketuaId);

        $pembinaDesa = createUserFixture('pembina_desa');
        $sekretaris = createUserFixture('sekretaris_desa');
        $bendahara = createUserFixture('bendahara_desa');
        $divAdmin = createUserFixture('divisi_administrasi');
        $divPresensi = createUserFixture('divisi_presensi');
        $ketuaKel = createUserFixture('ketua_kelompok', $kel);

        $postDenied = static function (string $path) : void {
            $req = Request::create('POST', $path, ['_csrf' => Csrf::token()], [], '10.80.0.1');
            $res = app()->handle($req);
            assertSame(403, $res->status(), 'POST ' . $path . ' harus ditolak 403');
        };

        $getDenied = static function (string $path) : void {
            $res = getHtml($path);
            assertSame(403, $res->status(), 'GET ' . $path . ' harus ditolak 403');
        };

        loginAsUser($pembinaDesa['id']);
        foreach (['/kelompok', '/kategori-usia', '/peserta', '/akun', '/pengaturan/situs/nama'] as $path) {
            $postDenied($path);
        }
        $getDenied('/akun');
        $getDenied('/pengaturan/situs');

        foreach ([$sekretaris['id'], $bendahara['id'], $divPresensi['id']] as $uid) {
            loginAsUser($uid);
            foreach (['/kelompok', '/kategori-usia', '/peserta', '/akun', '/pengaturan/situs'] as $path) {
                $getDenied($path);
            }
            $postDenied('/peserta');
            $postDenied('/akun');
        }

        loginAsUser($divAdmin['id']);
        $getDenied('/kelompok/tambah');
        $postDenied('/kelompok');
        $getDenied('/kategori-usia/tambah');
        $postDenied('/kategori-usia');
        $getDenied('/akun');
        $getDenied('/pengaturan/situs');

        loginAsUser($ketuaKel['id']);
        $getDenied('/kelompok/tambah');
        $postDenied('/kelompok');
        $getDenied('/kategori-usia/tambah');
        $postDenied('/kategori-usia');
        $getDenied('/akun');
        $getDenied('/pengaturan/situs');
        $postDenied('/foto/1/setujui');

        loginAsPeserta($peserta['id']);
        $getDenied('/kelompok');
        $getDenied('/peserta');
        $getDenied('/kategori-usia');
        $getDenied('/akun');
        $postDenied('/pengaturan/situs/nama');
        $postDenied('/foto/1/setujui');
        $getDenied('/peserta/' . $pesertaLain['id'] . '/foto');
    });
});

test('AkunService: validasi cakupan role, proteksi ketua desa terakhir, reset PIN, regenerasi QR', function (): void {
    withTransaction(function (): void {
        $kel = createKelompokFixture('Kelompok Akun Service');
        $ketuaId = seededKetuaId();
        loginAsUser($ketuaId);
        $principal = Auth::principal();
        assertTrue(is_array($principal));
        $service = new AkunService();
        $req = Request::create('POST', '/akun', [], [], '10.81.0.1');

        assertThrows(ValidasiException::class, fn () => $service->buat([
            'nama' => 'Ketua Kelompok Tanpa Kelompok',
            'role' => 'ketua_kelompok',
        ], $principal, $req), 'Role kelompok wajib memiliki kelompok_id');

        $bendahara = $service->buat([
            'nama' => 'Bendahara Dengan Kelompok',
            'role' => 'bendahara_desa',
            'kelompok_id' => $kel,
        ], $principal, $req);
        $bendaharaRow = User::findById($bendahara['id']);
        assertSame(null, $bendaharaRow['kelompok_id'], 'Role desa wajib memiliki kelompok_id NULL');

        assertThrows(ValidasiException::class, fn () => $service->ubah($ketuaId, [
            'nama' => 'Ketua',
            'role' => 'sekretaris_desa',
            'aktif' => 1,
        ], $principal, $req), 'Tidak boleh mengubah peran akun sendiri');

        assertThrows(ValidasiException::class, fn () => $service->aturAktif($ketuaId, false, $principal, $req), 'Tidak boleh menonaktifkan akun sendiri');

        // Buat ketua desa kedua lalu pastikan proteksi ketua aktif terakhir bekerja
        $ketua2 = $service->buat(['nama' => 'Ketua Dua', 'role' => 'ketua_desa'], $principal, $req);
        $service->aturAktif($ketua2['id'], false, $principal, $req);

        // Sekarang hanya $ketuaId yang aktif; login sebagai ketua2 lalu nonaktifkan ketuaId,
        // kemudian pastikan ketua2 (ketua aktif terakhir) tidak bisa menonaktifkan dirinya.
        $service->aturAktif($ketua2['id'], true, $principal, $req);
        loginAsUser($ketua2['id']);
        $principal2 = Auth::principal();
        assertTrue(is_array($principal2));
        $service->aturAktif($ketuaId, false, $principal2, $req);
        assertThrows(ValidasiException::class, fn () => $service->ubah($ketua2['id'], [
            'nama' => 'Ketua Dua',
            'role' => 'ketua_desa',
            'aktif' => 0,
        ], $principal2, $req), 'Harus ada minimal satu Ketua KMM Desa yang aktif');
        $service->aturAktif($ketuaId, true, $principal2, $req);

        loginAsUser($ketuaId);
        $akun = $service->buat([
            'nama' => 'Ketua Kel Uji',
            'role' => 'ketua_kelompok',
            'kelompok_id' => $kel,
        ], $principal, $req);
        User::setPinHash($akun['id'], password_hash('123456', PASSWORD_DEFAULT));

        $service->resetPin($akun['id'], $principal, $req);
        $row = User::findById($akun['id']);
        assertSame(null, $row['pin_hash'], 'Reset PIN harus mengosongkan pin_hash');

        $qrBaru = $service->regenerasiQr($akun['id'], $principal, $req);
        assertNotSame($akun['token'], $qrBaru['token']);
        $rowSetelah = User::findById($akun['id']);
        assertSame(2, (int) $rowSetelah['qr_version']);
        assertSame(hash('sha256', $qrBaru['token']), (string) $rowSetelah['qr_token_hash']);

        $auditStmt = pdo()->prepare("SELECT data_lama, data_baru FROM audit_logs WHERE modul = 'akun' AND entitas_id = ?");
        $auditStmt->execute([$akun['id']]);
        foreach ($auditStmt->fetchAll() as $logRow) {
            $gabung = (string) $logRow['data_lama'] . (string) $logRow['data_baru'];
            assertNotContains($akun['token'], $gabung);
            assertNotContains($qrBaru['token'], $gabung);
            assertNotContains('pin_hash', $gabung);
            assertNotContains('qr_token_hash', $gabung);
        }
    });
});

test('Autentikasi: pembuatan PIN hanya bisa dilakukan sekali untuk akun tanpa PIN', function (): void {
    withTransaction(function (): void {
        $ketuaId = seededKetuaId();
        loginAsUser($ketuaId);
        $principal = Auth::principal();
        assertTrue(is_array($principal));

        $akun = (new AkunService())->buat(
            ['nama' => 'Sekretaris Sekali PIN', 'role' => 'sekretaris_desa'],
            $principal,
            Request::create('POST', '/akun', [], [], '10.82.0.1')
        );
        resetSession();

        $resQr = postJson('/auth/qr', ['token' => $akun['token']], '10.82.0.2', Csrf::token());
        $jsonQr = decodeJson($resQr);
        assertSame('buat_pin', $jsonQr['next']);

        $resBuat = postJson('/auth/pin-baru', [
            'pin' => '246810',
            'pin_konfirmasi' => '246810',
        ], '10.82.0.2', Csrf::token());
        assertSame(200, $resBuat->status());

        // Login ulang setelah PIN dibuat: harus diminta PIN, bukan buat_pin, dan pin-baru ditolak
        resetSession();
        $resQr2 = postJson('/auth/qr', ['token' => $akun['token']], '10.82.0.2', Csrf::token());
        $jsonQr2 = decodeJson($resQr2);
        assertSame('pin', $jsonQr2['next']);

        $resBuatUlang = postJson('/auth/pin-baru', [
            'pin' => '111111',
            'pin_konfirmasi' => '111111',
        ], '10.82.0.2', Csrf::token());
        assertSame(422, $resBuatUlang->status());
        $jsonUlang = decodeJson($resBuatUlang);
        assertSame('pin_sudah_ada', $jsonUlang['code']);
    });
});

test('KategoriUsiaService: validasi tumpang tindih, batas usia, dan deteksi celah', function (): void {
    withTransaction(function (): void {
        loginAsUser(seededKetuaId());
        $principal = Auth::principal();
        assertTrue(is_array($principal));
        $service = new KategoriUsiaService();
        $req = Request::create('POST', '/kategori-usia', [], [], '10.83.0.1');

        assertThrows(ValidasiException::class, fn () => $service->buat([
            'nama' => 'Terbalik',
            'usia_min' => 15,
            'usia_max' => 10,
        ], $principal, $req));

        $idA = $service->buat([
            'nama' => 'Pra-Remaja Uji ' . random_int(100, 999),
            'usia_min' => 10,
            'usia_max' => 14,
            'urutan' => 1,
        ], $principal, $req);

        assertThrows(ValidasiException::class, fn () => $service->buat([
            'nama' => 'Tumpang Tindih ' . random_int(100, 999),
            'usia_min' => 14,
            'usia_max' => 18,
            'urutan' => 2,
        ], $principal, $req), 'Rentang tumpang tindih harus ditolak');

        $celah = $service->celah();
        assertTrue(count($celah) >= 2, 'Celah 0-9 dan 15-150 harus terdeteksi');
        assertSame(0, $celah[0]['dari']);
        assertSame(9, $celah[0]['sampai']);

        $service->aturAktif($idA, false, $principal, $req);
        $idB = $service->buat([
            'nama' => 'Remaja Uji ' . random_int(100, 999),
            'usia_min' => 12,
            'usia_max' => 17,
            'urutan' => 2,
        ], $principal, $req);
        assertTrue($idB > 0);

        assertThrows(ValidasiException::class, fn () => $service->aturAktif($idA, true, $principal, $req), 'Mengaktifkan kategori yang tumpang tindih harus ditolak');
    });
});

test('KelompokService: kode unik dan larangan nonaktifkan kelompok berpeserta aktif', function (): void {
    withTransaction(function (): void {
        $ketuaId = seededKetuaId();
        loginAsUser($ketuaId);
        $principal = Auth::principal();
        assertTrue(is_array($principal));
        $service = new KelompokService();
        $req = Request::create('POST', '/kelompok', [], [], '10.84.0.1');

        $kode = 'KU' . random_int(100, 999);
        $kelId = $service->buat(['nama' => 'Kelompok Service Uji', 'kode' => $kode], $principal, $req);

        assertThrows(ValidasiException::class, fn () => $service->buat([
            'nama' => 'Kelompok Duplikat',
            'kode' => strtolower($kode),
        ], $principal, $req), 'Kode kelompok unik (case-insensitive)');

        $peserta = createPesertaFixture($kelId, $ketuaId);
        assertThrows(ValidasiException::class, fn () => $service->aturAktif($kelId, false, $principal, $req), 'Tidak boleh menonaktifkan kelompok yang masih memiliki peserta aktif');

        (new PesertaService())->aturAktif($peserta['id'], false, $principal, $req);
        $service->aturAktif($kelId, false, $principal, $req);
        $row = Kelompok::findById($kelId);
        assertSame(0, (int) $row['aktif']);
    });
});

test('Peserta: normalisasi WA, filter kategori usia, regenerasi QR massal, dan audit log parsial', function (): void {
    withTransaction(function (): void {
        $ketuaId = seededKetuaId();
        loginAsUser($ketuaId);
        $principal = Auth::principal();
        assertTrue(is_array($principal));

        assertSame('6281234567890', NomorWa::normalisasi('0812-3456-7890'));
        assertSame('6281234567890', NomorWa::normalisasi('+62 812 3456 7890'));
        assertSame('6281234567890', NomorWa::normalisasi('62081234567890'));
        assertSame(null, NomorWa::normalisasi('   '));
        assertThrows(ValidasiException::class, fn () => NomorWa::normalisasi('12345'));

        $kel = createKelompokFixture('Kelompok Filter Usia');
        $tgl15 = (new DateTimeImmutable('today'))->modify('-15 years')->format('Y-m-d');
        $tgl25 = (new DateTimeImmutable('today'))->modify('-25 years')->format('Y-m-d');

        $p15 = createPesertaFixture($kel, $ketuaId);
        $p25 = createPesertaFixture($kel, $ketuaId);
        pdo()->prepare('UPDATE peserta SET tanggal_lahir = ? WHERE id = ?')->execute([$tgl15, $p15['id']]);
        pdo()->prepare('UPDATE peserta SET tanggal_lahir = ? WHERE id = ?')->execute([$tgl25, $p25['id']]);

        $katId = (new KategoriUsiaService())->buat([
            'nama' => 'Uji 12-18 ' . random_int(100, 999),
            'usia_min' => 12,
            'usia_max' => 18,
            'urutan' => 1,
        ], $principal, Request::create('POST', '/kategori-usia', [], [], '10.85.0.1'));

        $hasilKat = Peserta::daftar(['kelompok' => $kel, 'kategori' => (string) $katId], null, 1, 20);
        $idsKat = array_map(static fn (array $r): int => (int) $r['id'], $hasilKat['rows']);
        assertTrue(in_array($p15['id'], $idsKat, true));
        assertFalse(in_array($p25['id'], $idsKat, true));

        $hasilBelum = Peserta::daftar(['kelompok' => $kel, 'kategori' => 'belum'], null, 1, 20);
        $idsBelum = array_map(static fn (array $r): int => (int) $r['id'], $hasilBelum['rows']);
        assertTrue(in_array($p25['id'], $idsBelum, true));
        assertFalse(in_array($p15['id'], $idsBelum, true));

        $pesertaService = new PesertaService();
        $pesertaService->ubah($p15['id'], [
            'kelompok_id' => $kel,
            'nama' => 'Nama Baru Saja',
            'tempat_lahir' => 'Bandung',
            'tanggal_lahir' => $tgl15,
            'jenis_kelamin' => 'L',
            'domisili' => 'Jl. Uji No. 1',
        ], null, $principal, Request::create('POST', '/peserta/' . $p15['id'], [], [], '10.85.0.2'));

        $logStmt = pdo()->prepare("SELECT data_lama, data_baru FROM audit_logs WHERE modul = 'peserta' AND aksi = 'update' AND entitas_id = ? ORDER BY id DESC LIMIT 1");
        $logStmt->execute([$p15['id']]);
        $logRow = $logStmt->fetch();
        $baruArr = json_decode((string) $logRow['data_baru'], true);
        assertSame(['nama' => 'Nama Baru Saja'], $baruArr, 'Audit log ubah peserta hanya boleh menyimpan kolom yang berubah');

        $ketuaKel = createUserFixture('ketua_kelompok', $kel);
        loginAsUser($ketuaKel['id']);
        $massal = $pesertaService->regenerasiMassal(Auth::principal(), Request::create('POST', '/peserta/qr-massal', [], [], '10.85.0.3'));
        assertSame(2, count($massal));
    });
});

test('PengaturanService: simpan nama web, logo, QRIS, dan hak akses baca peserta', function (): void {
    $sumberLogo = buatGambarUji(128, 128);
    $sumberQris = buatGambarUji(240, 240);
    $sumberKecil = buatGambarUji(100, 100);
    $logoLama = Setting::get('logo_path');
    $qrisLama = Setting::get('qris_path');
    $logoBaru = null;
    $qrisBaru = null;

    try {
        withTransaction(function () use ($sumberLogo, $sumberQris, $sumberKecil, &$logoBaru, &$qrisBaru): void {
            $ketuaId = seededKetuaId();
            loginAsUser($ketuaId);
            $principal = Auth::principal();
            assertTrue(is_array($principal));
            $service = new PengaturanService();
            $req = Request::create('POST', '/pengaturan/situs', [], [], '10.86.0.1');

            $service->simpanNama('KMM Desa Pengujian', $principal, $req);
            assertSame('KMM Desa Pengujian', Setting::get('nama_web'));

            $service->simpanLogo(fileUji($sumberLogo, 'logo.png', 'image/png'), $principal, $req);
            $logoBaru = Setting::get('logo_path');
            assertTrue(is_string($logoBaru) && str_starts_with($logoBaru, 'logo/'));
            assertTrue(is_file(UploadGambar::dasar() . '/' . $logoBaru));

            assertThrows(ValidasiException::class, fn () => $service->simpanQris(fileUji($sumberKecil, 'kecil.png', 'image/png'), $principal, $req), 'QRIS < 200x200 harus ditolak');

            $service->simpanQris(fileUji($sumberQris, 'qris.png', 'image/png'), $principal, $req);
            $qrisBaru = Setting::get('qris_path');
            assertTrue(is_string($qrisBaru) && str_starts_with($qrisBaru, 'qris/'));
            assertTrue(is_file(UploadGambar::dasar() . '/' . $qrisBaru));

            $kel = createKelompokFixture('Kelompok Pengaturan Uji');
            $peserta = createPesertaFixture($kel, $ketuaId);
        $pesertaLain = createPesertaFixture($kel, $ketuaId);
            loginAsPeserta($peserta['id']);
            assertSame(200, getHtml('/qris/gambar')->status(), 'Peserta harus boleh melihat gambar QRIS');
            assertSame(200, getHtml('/logo')->status(), 'Logo harus bisa diakses');
        });
    } finally {
        if (is_string($logoBaru) && $logoBaru !== $logoLama) {
            UploadGambar::hapus($logoBaru);
        }
        if (is_string($qrisBaru) && $qrisBaru !== $qrisLama) {
            UploadGambar::hapus($qrisBaru);
        }
        @unlink($sumberLogo);
        @unlink($sumberQris);
        @unlink($sumberKecil);
    }
});

test('Fase 3: Jadwal pengajian rutin, draft/terbuka/ditutup, cakupan role, dan hak akses 403', function (): void {
    withTransaction(function (): void {
        $kelA = createKelompokFixture('Kelompok Rutin A');
        $kelB = createKelompokFixture('Kelompok Rutin B');
        $ketua = createUserFixture('ketua_desa', null);
        $sekretaris = createUserFixture('sekretaris_desa', null);
        $pembinaB = createUserFixture('pembina_kelompok', $kelB);
        $ketuaB = createUserFixture('ketua_kelompok', $kelB);
        $divPresensi = createUserFixture('divisi_presensi', null);

        loginAsUser($sekretaris['id']);
        $principalSek = Auth::principal();
        assertTrue(is_array($principalSek));

        $service = new EventRutinService();
        $req = Request::create('POST', '/event/rutin', [], [], '10.90.0.1');

        $eventAId = $service->buat([
            'judul' => 'Pengajian Khusus A',
            'mulai_at' => '2026-12-20 19:30',
            'selesai_at' => '2026-12-20 21:00',
            'lokasi' => 'Masjid A',
            'target' => 'kelompok_tertentu',
            'kelompok_ids' => [$kelA],
        ], $principalSek, $req);

        $evA = Event::findRutinById($eventAId);
        assertTrue(is_array($evA));
        assertSame('draft', $evA['status'] ?? null);
        assertTrue(((int) ($evA['sesi_id'] ?? 0)) > 0, 'Event rutin wajib otomatis membuat 1 sesi');

        // Ubah sebelum ada presensi/izin harus diizinkan.
        $service->ubah($eventAId, [
            'judul' => 'Pengajian Khusus A Revisi',
            'mulai_at' => '2026-12-20 19:30',
            'selesai_at' => '2026-12-20 21:15',
            'lokasi' => 'Masjid A',
            'target' => 'kelompok_tertentu',
            'kelompok_ids' => [$kelA],
        ], $principalSek, $req);
        assertSame('Pengajian Khusus A Revisi', Event::findRutinById($eventAId)['judul'] ?? null);

        // Buka jadwal.
        $service->ubahStatus($eventAId, 'terbuka', $principalSek, $req);
        assertSame('terbuka', Event::findRutinById($eventAId)['status'] ?? null);

        // Cakupan kelompok: pembina B & ketua B tidak boleh melihat event khusus kelompok A.
        loginAsUser($pembinaB['id']);
        assertSame(403, getHtml('/event/rutin/' . $eventAId)->status());
        $listB = Event::semuaRutin(Scope::for(Auth::principal()));
        $idsB = array_map(static fn (array $r): int => (int) $r['id'], $listB);
        assertFalse(in_array($eventAId, $idsB, true));

        // Pembina read-only dan role non-penulis ditolak 403 saat membuat/mengubah jadwal.
        assertSame(403, postJson('/event/rutin', ['judul' => 'Ilegal'], '10.90.0.2', Csrf::token())->status());

        loginAsUser($ketuaB['id']);
        assertSame(403, postJson('/event/rutin', ['judul' => 'Ilegal'], '10.90.0.3', Csrf::token())->status());

        loginAsUser($divPresensi['id']);
        assertSame(403, postJson('/event/rutin/' . $eventAId . '/status', ['status' => 'ditutup'], '10.90.0.4', Csrf::token())->status());

        // Ketua desa bisa melihat dan menutup.
        loginAsUser($ketua['id']);
        assertSame(200, getHtml('/event/rutin')->status());
        assertSame(200, getHtml('/event/rutin/' . $eventAId)->status());
        assertSame(200, getHtml('/izin')->status());
    });
});

test('Fase 3: Presensi QR jendela waktu, status hadir/terlambat, ganda, bukan target, dan input manual', function (): void {
    withTransaction(function (): void {
        $kelA = createKelompokFixture('Kelompok Presensi A');
        $kelB = createKelompokFixture('Kelompok Presensi B');
        $ketua = createUserFixture('ketua_desa', null);
        $divPresensi = createUserFixture('divisi_presensi', null);
        $pesertaA = createPesertaFixture($kelA, $ketua['id']);
        $pesertaB = createPesertaFixture($kelB, $ketua['id']);
        $pesertaNonaktif = createPesertaFixture($kelA, $ketua['id']);
        pdo()->exec('UPDATE peserta SET aktif = 0 WHERE id = ' . $pesertaNonaktif['id']);

        loginAsUser($ketua['id']);
        $eventService = new EventRutinService();
        $reqEvent = Request::create('POST', '/event/rutin', [], [], '10.91.0.1');
        $eventId = $eventService->buat([
            'judul' => 'Pengajian Jendela Waktu',
            'mulai_at' => '2026-12-20 19:00',
            'selesai_at' => '2026-12-20 20:30',
            'lokasi' => 'Aula',
            'target' => 'kelompok_tertentu',
            'kelompok_ids' => [$kelA],
        ], Auth::principal(), $reqEvent);
        $eventService->ubahStatus($eventId, 'terbuka', Auth::principal(), $reqEvent);
        $sesiId = (int) (Event::findRutinById($eventId)['sesi_id'] ?? 0);
        assertTrue($sesiId > 0);

        // Divisi presensi tidak punya akses daftar peserta/kelompok.
        loginAsUser($divPresensi['id']);
        assertSame(403, getHtml('/peserta')->status());
        assertSame(403, getHtml('/kelompok')->status());
        assertSame(200, getHtml('/presensi')->status());

        $presensiSvc = new PresensiService();
        $principalPres = Auth::principal();
        $reqScan = Request::create('POST', '/presensi/scan/' . $sesiId, [], [], '10.91.0.2');
        $tz = new DateTimeZone('Asia/Jakarta');

        // 1. Sebelum jendela dibuka (18:44 < 18:45)
        $rBelum = $presensiSvc->scanQr($sesiId, $pesertaA['token'], $principalPres, $reqScan, new DateTimeImmutable('2026-12-20 18:44:59', $tz));
        assertSame('error', $rBelum['status']);
        assertSame('sesi_belum_dibuka', $rBelum['code']);

        // 2. Sesudah selesai (20:30:01 > 20:30:00)
        $rLewat = $presensiSvc->scanQr($sesiId, $pesertaA['token'], $principalPres, $reqScan, new DateTimeImmutable('2026-12-20 20:30:01', $tz));
        assertSame('error', $rLewat['status']);
        assertSame('sesi_sudah_berakhir', $rLewat['code']);

        // 3. QR tidak dikenal & nonaktif & bukan target
        assertSame('qr_tidak_dikenal', $presensiSvc->scanQr($sesiId, 'token-ngawur-123', $principalPres, $reqScan, new DateTimeImmutable('2026-12-20 19:00:00', $tz))['code']);
        assertSame('peserta_nonaktif', $presensiSvc->scanQr($sesiId, $pesertaNonaktif['token'], $principalPres, $reqScan, new DateTimeImmutable('2026-12-20 19:00:00', $tz))['code']);
        assertSame('bukan_target_event', $presensiSvc->scanQr($sesiId, $pesertaB['token'], $principalPres, $reqScan, new DateTimeImmutable('2026-12-20 19:00:00', $tz))['code']);

        // 4. Hadir tepat di batas toleransi (19:15:00 <= 19:00 + 15m)
        $rHadir = $presensiSvc->scanQr($sesiId, $pesertaA['token'], $principalPres, $reqScan, new DateTimeImmutable('2026-12-20 19:15:00', $tz));
        assertSame('success', $rHadir['status']);
        assertContains('hadir', $rHadir['message']);
        assertSame(Peserta::findById($pesertaA['id'])['nama'] ?? null, $rHadir['peserta']['nama'] ?? null);

        // 5. Presensi ganda pada sesi yang sama ditolak
        $rGanda = $presensiSvc->scanQr($sesiId, $pesertaA['token'], $principalPres, $reqScan, new DateTimeImmutable('2026-12-20 19:16:00', $tz));
        assertSame('error', $rGanda['status']);
        assertSame('sudah_presensi', $rGanda['code']);

        // 6. Terlambat (> 19:15:00 dan <= 20:30:00) lewat input manual
        $pesertaA2 = createPesertaFixture($kelA, $ketua['id']);
        $rManual = $presensiSvc->catatManual($sesiId, $pesertaA2['id'], 'HP tertinggal', $principalPres, $reqScan, new DateTimeImmutable('2026-12-20 19:15:01', $tz));
        assertSame('success', $rManual['status']);
        assertContains('terlambat', $rManual['message']);

        $rowManual = Presensi::findBySesiPeserta($sesiId, $pesertaA2['id']);
        assertTrue(is_array($rowManual));
        assertSame('terlambat', $rowManual['status']);
        assertSame('manual', $rowManual['metode']);
        assertSame($divPresensi['id'], (int) $rowManual['dicatat_oleh']);

        // 7. Edit jadwal harus ditolak karena sudah ada presensi, hanya tutup yang boleh.
        loginAsUser($ketua['id']);
        assertThrows(
            ValidasiException::class,
            fn () => $eventService->ubah($eventId, [
                'judul' => 'Coba Ubah',
                'mulai_at' => '2026-12-20 19:00',
                'selesai_at' => '2026-12-20 20:30',
                'target' => 'semua',
            ], Auth::principal(), $reqEvent)
        );
        $eventService->ubahStatus($eventId, 'ditutup', Auth::principal(), $reqEvent);
        assertSame('ditutup', Event::findRutinById($eventId)['status'] ?? null);
    });
});

test('Fase 3: Alur izin peserta hingga menjadi presensi dan penegakan 403 persetujuan', function (): void {
    withTransaction(function (): void {
        $kel = createKelompokFixture('Kelompok Izin');
        $ketua = createUserFixture('ketua_desa', null);
        $admin = createUserFixture('divisi_administrasi', null);
        $sekretaris = createUserFixture('sekretaris_desa', null);
        $ketuaKel = createUserFixture('ketua_kelompok', $kel);
        $peserta1 = createPesertaFixture($kel, $ketua['id']);
        $peserta2 = createPesertaFixture($kel, $ketua['id']);

        loginAsUser($ketua['id']);
        $eventSvc = new EventRutinService();
        $req = Request::create('POST', '/event/rutin', [], [], '10.92.0.1');
        $eventId = $eventSvc->buat([
            'judul' => 'Pengajian Uji Izin',
            'mulai_at' => '2026-12-25 19:30',
            'selesai_at' => '2026-12-25 21:00',
            'target' => 'kelompok_tertentu',
            'kelompok_ids' => [$kel],
        ], Auth::principal(), $req);
        $eventSvc->ubahStatus($eventId, 'terbuka', Auth::principal(), $req);
        $sesiId = (int) (Event::findRutinById($eventId)['sesi_id'] ?? 0);

        $izinSvc = new IzinService();
        $tz = new DateTimeZone('Asia/Jakarta');

        // Peserta 1 & 2 mengajukan izin sebelum sesi selesai.
        loginAsPeserta($peserta1['id']);
        $izin1Id = $izinSvc->ajukan($eventId, 'Sakit demam', Auth::principal(), $req, new DateTimeImmutable('2026-12-25 10:00:00', $tz));

        // Pengajuan izin setelah sesi selesai ditolak.
        loginAsPeserta($peserta2['id']);
        assertThrows(
            ValidasiException::class,
            fn () => $izinSvc->ajukan($eventId, 'Telat', Auth::principal(), $req, new DateTimeImmutable('2026-12-25 21:01:00', $tz))
        );
        $izin2Id = $izinSvc->ajukan($eventId, 'Acara keluarga', Auth::principal(), $req, new DateTimeImmutable('2026-12-25 12:00:00', $tz));

        // Sekretaris dan ketua kelompok ditolak 403 saat menyetujui/menolak izin.
        loginAsUser($sekretaris['id']);
        assertSame(403, postJson('/izin/' . $izin1Id . '/setujui', [], '10.92.0.2', Csrf::token())->status());

        loginAsUser($ketuaKel['id']);
        assertSame(403, postJson('/izin/' . $izin1Id . '/tolak', ['alasan_penolakan' => 'tes'], '10.92.0.3', Csrf::token())->status());

        // Divisi administrasi menolak izin 2 (wajib alasan).
        loginAsUser($admin['id']);
        assertThrows(
            ValidasiException::class,
            fn () => $izinSvc->tolak($izin2Id, '   ', Auth::principal(), $req)
        );
        $izinSvc->tolak($izin2Id, 'Tidak ada keterangan jelas', Auth::principal(), $req);
        $row2 = Izin::findById($izin2Id);
        assertSame('ditolak', $row2['status'] ?? null);
        assertSame('Tidak ada keterangan jelas', $row2['alasan_penolakan'] ?? null);
        assertSame($admin['id'], (int) ($row2['diproses_oleh'] ?? 0));

        // Ketua desa menyetujui izin 1 -> otomatis tercatat di presensi berstatus izin.
        loginAsUser($ketua['id']);
        $izinSvc->setujui($izin1Id, Auth::principal(), $req);
        $row1 = Izin::findById($izin1Id);
        assertSame('disetujui', $row1['status'] ?? null);

        $presensi1 = Presensi::findBySesiPeserta($sesiId, $peserta1['id']);
        assertTrue(is_array($presensi1), 'Izin disetujui harus membuat baris presensi');
        assertSame('izin', $presensi1['status']);
        assertSame('izin', $presensi1['metode']);
    });
});

test('Fase 3: Alpa otomatis (PresensiTutupService) memproses peserta tanpa presensi/izin hanya sekali', function (): void {
    withTransaction(function (): void {
        $kel = createKelompokFixture('Kelompok Alpa');
        $ketua = createUserFixture('ketua_desa', null);
        $divPresensi = createUserFixture('divisi_presensi', null);

        $pHadir = createPesertaFixture($kel, $ketua['id']);
        $pIzin = createPesertaFixture($kel, $ketua['id']);
        $pAlpa = createPesertaFixture($kel, $ketua['id']);

        loginAsUser($ketua['id']);
        $eventSvc = new EventRutinService();
        $req = Request::create('POST', '/event/rutin', [], [], '10.93.0.1');
        $eventId = $eventSvc->buat([
            'judul' => 'Pengajian Uji Alpa',
            'mulai_at' => '2026-12-10 19:00',
            'selesai_at' => '2026-12-10 20:00',
            'target' => 'kelompok_tertentu',
            'kelompok_ids' => [$kel],
        ], Auth::principal(), $req);
        $eventSvc->ubahStatus($eventId, 'terbuka', Auth::principal(), $req);
        $sesiId = (int) (Event::findRutinById($eventId)['sesi_id'] ?? 0);

        $tz = new DateTimeZone('Asia/Jakarta');

        // pHadir scan saat acara berlangsung.
        loginAsUser($divPresensi['id']);
        (new PresensiService())->scanQr(
            $sesiId,
            $pHadir['token'],
            Auth::principal(),
            $req,
            new DateTimeImmutable('2026-12-10 19:05:00', $tz)
        );

        // pIzin mengajukan dan disetujui.
        loginAsPeserta($pIzin['id']);
        $izinId = (new IzinService())->ajukan($eventId, 'Kerja lembur', Auth::principal(), $req, new DateTimeImmutable('2026-12-10 15:00:00', $tz));
        loginAsUser($ketua['id']);
        (new IzinService())->setujui($izinId, Auth::principal(), $req);

        // Jalankan penutupan alpa setelah sesi selesai.
        $tutupSvc = new PresensiTutupService();
        $hasil1 = $tutupSvc->prosesSesi($sesiId, new DateTimeImmutable('2026-12-10 20:05:00', $tz));
        assertSame(1, $hasil1, 'Hanya pAlpa yang seharusnya dibuatkan baris alpa');

        $prAlpa = Presensi::findBySesiPeserta($sesiId, $pAlpa['id']);
        assertTrue(is_array($prAlpa));
        assertSame('alpa', $prAlpa['status']);
        assertSame('otomatis', $prAlpa['metode']);
        assertSame(null, $prAlpa['dicatat_oleh']);

        assertSame('hadir', Presensi::findBySesiPeserta($sesiId, $pHadir['id'])['status'] ?? null);
        assertSame('izin', Presensi::findBySesiPeserta($sesiId, $pIzin['id'])['status'] ?? null);

        $sesiRow = EventSesi::findById($sesiId);
        assertTrue(!empty($sesiRow['alpa_diproses_at']));

        // Pemanggilan ulang tidak boleh memproses ulang sesi yang sudah ditandai.
        $hasil2 = $tutupSvc->prosesSesi($sesiId, new DateTimeImmutable('2026-12-10 20:10:00', $tz));
        assertSame(-1, $hasil2);
    });
});

test('Fase 3: Tampilan navbar bawah peserta menampilkan event terbuka dan menyembunyikan draft', function (): void {
    withTransaction(function (): void {
        $kel = createKelompokFixture('Kelompok Peserta Nav');
        $ketua = createUserFixture('ketua_desa', null);
        $peserta = createPesertaFixture($kel, $ketua['id']);

        loginAsUser($ketua['id']);
        $eventSvc = new EventRutinService();
        $req = Request::create('POST', '/event/rutin', [], [], '10.94.0.1');
        $draftId = $eventSvc->buat([
            'judul' => 'Pengajian Masih Draft Unik',
            'mulai_at' => '2026-12-28 19:30',
            'selesai_at' => '2026-12-28 21:00',
            'target' => 'semua',
        ], Auth::principal(), $req);
        $openId = $eventSvc->buat([
            'judul' => 'Pengajian Sudah Terbuka Unik',
            'mulai_at' => '2026-12-29 19:30',
            'selesai_at' => '2026-12-29 21:00',
            'target' => 'semua',
        ], Auth::principal(), $req);
        $eventSvc->ubahStatus($openId, 'terbuka', Auth::principal(), $req);

        loginAsPeserta($peserta['id']);
        $beranda = getHtml('/beranda');
        assertSame(200, $beranda->status());
        assertContains('Pengajian Sudah Terbuka Unik', $beranda->body());
        assertNotContains('Pengajian Masih Draft Unik', $beranda->body());

        $eventPage = getHtml('/event');
        assertSame(200, $eventPage->status());
        assertContains('Pengajian Sudah Terbuka Unik', $eventPage->body());
        assertNotContains('Pengajian Masih Draft Unik', $eventPage->body());

        assertSame(200, getHtml('/izin')->status());
        assertSame(200, getHtml('/tabungan')->status());
        assertSame(200, getHtml('/profil')->status());
    });
});

// ============================================================================
// Fase 4: Event Besar, Multi-Sesi, Form Builder, Respons, Shodaqoh & Ekspor
// ============================================================================

test('Fase 4: CRUD event besar, multi-sesi, sesi berpresensi tidak bisa dihapus, dan penguncian setelah respons', function (): void {
    withTransaction(function (): void {
        $kel = createKelompokFixture('Kelompok EB 1');
        $ketua = createUserFixture('ketua_desa', null);
        $sekretaris = createUserFixture('sekretaris_desa', null);
        $peserta = createPesertaFixture($kel, $ketua['id']);

        loginAsUser($ketua['id']);
        $svc = new EventBesarService();
        $req = Request::create('POST', '/event/besar', [], [], '10.100.0.1');

        $eventId = $svc->buat([
            'judul' => 'Munas KMM Desa',
            'lokasi' => 'Masjid Agung',
            'deadline_form' => '2026-12-25 23:59',
            'nominal_shodaqoh_min' => '25000',
            'target' => 'semua',
            'sesi' => [
                ['nama' => 'Sesi Pagi', 'mulai_at' => '2026-12-26 08:00', 'selesai_at' => '2026-12-26 11:00'],
                ['nama' => 'Sesi Siang', 'mulai_at' => '2026-12-26 13:00', 'selesai_at' => '2026-12-26 16:00'],
            ],
        ], Auth::principal(), $req);

        $ev = Event::findBesarById($eventId);
        assertSame('2026-12-26 08:00:00', $ev['mulai_at']);
        assertSame('2026-12-26 16:00:00', $ev['selesai_at']);
        assertSame(2, count($ev['sesi_list']));

        // Tambah sesi baru -> rentang waktu event ikut diperbarui
        $sesi3Id = $svc->tambahSesi($eventId, [
            'nama' => 'Sesi Malam',
            'mulai_at' => '2026-12-26 19:00',
            'selesai_at' => '2026-12-26 21:00',
        ], Auth::principal(), $req);
        $ev2 = Event::findBesarById($eventId);
        assertSame('2026-12-26 21:00:00', $ev2['selesai_at']);

        // Catat presensi di sesi 3 -> sesi 3 tidak boleh dihapus
        Presensi::catat([
            'event_id' => $eventId,
            'sesi_id' => $sesi3Id,
            'peserta_id' => $peserta['id'],
            'status' => 'hadir',
            'metode' => 'manual',
            'dicatat_oleh' => $ketua['id'],
            'waktu' => '2026-12-26 19:05:00',
            'catatan' => 'Tes kunci sesi',
        ]);

        $gagalHapusSesi = false;
        try {
            $svc->hapusSesi($eventId, $sesi3Id, Auth::principal(), $req);
        } catch (ValidasiException) {
            $gagalHapusSesi = true;
        }
        assertTrue($gagalHapusSesi, 'Sesi yang sudah memiliki presensi harus ditolak saat dihapus');

        // Hanya pembuat event yang boleh mengatur elemen form
        loginAsUser($sekretaris['id']);
        $gagalBukanPembuat = false;
        try {
            $svc->simpanFormFields($eventId, [
                ['tipe' => 'teks', 'label' => 'Ukuran Kaos', 'nilai' => '', 'wajib' => 1],
            ], Auth::principal(), $req);
        } catch (ValidasiException) {
            $gagalBukanPembuat = true;
        }
        assertTrue($gagalBukanPembuat, 'Bukan pembuat event tidak boleh mengatur form fields');

        loginAsUser($ketua['id']);
        $svc->simpanFormFields($eventId, [
            ['tipe' => 'link', 'label' => 'Google Form', 'nilai' => 'https://example.com/form', 'wajib' => 0],
            ['tipe' => 'pilihan', 'label' => 'Konsumsi', 'nilai' => "Nasi Kotak\nSnack", 'wajib' => 1],
        ], Auth::principal(), $req);
        $svc->ubahStatus($eventId, 'terbuka', Auth::principal(), $req);

        // Peserta mengisi respons
        $fields = EventFormField::findByEventId($eventId);
        $pilihanId = (string) $fields[1]['id'];
        loginAsPeserta($peserta['id']);
        (new EventResponseService())->simpanRespons($eventId, [
            'kehadiran' => 'hadir',
            'nominal_shodaqoh' => '25000',
            'metode_shodaqoh' => 'tunai',
                'nama_penerima' => 'Bendahara Panitia',
            'jawaban' => [$pilihanId => 'Nasi Kotak'],
        ], Auth::principal(), $req, new DateTimeImmutable('2026-12-20 10:00:00', new DateTimeZone('Asia/Jakarta')));

        // Setelah ada respons: nominal_min, target, dan form_fields terkunci
        loginAsUser($ketua['id']);
        $gagalUbahMin = false;
        try {
            $svc->simpanFormBuilder($eventId, [
                'deadline_form' => '2026-12-25 23:59',
                'nominal_shodaqoh_min' => '50000',
                'fields' => [],
            ], Auth::principal(), $req);
        } catch (ValidasiException) {
            $gagalUbahMin = true;
        }
        assertTrue($gagalUbahMin, 'Form & nominal min harus terkunci setelah ada respons');

        $gagalUbahFields = false;
        try {
            $svc->simpanFormFields($eventId, [], Auth::principal(), $req);
        } catch (ValidasiException) {
            $gagalUbahFields = true;
        }
        assertTrue($gagalUbahFields, 'Form fields harus terkunci setelah ada respons');
    });
});

test('Fase 4: Validasi nominal minimum, deadline, status event, dan QRIS belum diunggah', function (): void {
    withTransaction(function (): void {
        $kel = createKelompokFixture('Kelompok EB Val');
        $ketua = createUserFixture('ketua_desa', null);
        $peserta = createPesertaFixture($kel, $ketua['id']);

        loginAsUser($ketua['id']);
        $svc = new EventBesarService();
        $req = Request::create('POST', '/event/besar', [], [], '10.101.0.1');
        $eventId = $svc->buat([
            'judul' => 'Event Validasi',
            'deadline_form' => '2026-12-20 12:00',
            'nominal_shodaqoh_min' => '50000',
            'target' => 'semua',
            'sesi' => [
                ['nama' => 'Sesi 1', 'mulai_at' => '2026-12-21 08:00', 'selesai_at' => '2026-12-21 10:00'],
            ],
        ], Auth::principal(), $req);

        $respSvc = new EventResponseService();
        $tz = new DateTimeZone('Asia/Jakarta');

        // Status masih draft -> ditolak
        loginAsPeserta($peserta['id']);
        $tolakDraft = false;
        try {
            $respSvc->simpanRespons($eventId, [
                'kehadiran' => 'hadir',
                'nominal_shodaqoh' => '50000',
                'metode_shodaqoh' => 'tunai',
                'nama_penerima' => 'Bendahara Panitia',
            ], Auth::principal(), $req, new DateTimeImmutable('2026-12-19 10:00:00', $tz));
        } catch (ValidasiException) {
            $tolakDraft = true;
        }
        assertTrue($tolakDraft, 'Event draft tidak boleh diisi');

        loginAsUser($ketua['id']);
        $svc->ubahStatus($eventId, 'terbuka', Auth::principal(), $req);

        // Nominal di bawah minimum -> ditolak
        loginAsPeserta($peserta['id']);
        $tolakNominal = false;
        try {
            $respSvc->simpanRespons($eventId, [
                'kehadiran' => 'hadir',
                'nominal_shodaqoh' => '40000',
                'metode_shodaqoh' => 'tunai',
                'nama_penerima' => 'Bendahara Panitia',
            ], Auth::principal(), $req, new DateTimeImmutable('2026-12-19 10:00:00', $tz));
        } catch (ValidasiException) {
            $tolakNominal = true;
        }
        assertTrue($tolakNominal, 'Nominal di bawah minimum harus ditolak');

        // QRIS belum diunggah -> ditolak
        Setting::simpan('qris_path', null, $ketua['id']);
        $tolakQris = false;
        try {
            $respSvc->simpanRespons($eventId, [
                'kehadiran' => 'hadir',
                'nominal_shodaqoh' => '50000',
                'metode_shodaqoh' => 'qris',
            ], Auth::principal(), $req, new DateTimeImmutable('2026-12-19 10:00:00', $tz));
        } catch (ValidasiException) {
            $tolakQris = true;
        }
        assertTrue($tolakQris, 'QRIS harus ditolak jika gambar QRIS belum diunggah');

        // Lewat deadline -> ditolak
        $tolakDeadline = false;
        try {
            $respSvc->simpanRespons($eventId, [
                'kehadiran' => 'hadir',
                'nominal_shodaqoh' => '50000',
                'metode_shodaqoh' => 'tunai',
                'nama_penerima' => 'Bendahara Panitia',
            ], Auth::principal(), $req, new DateTimeImmutable('2026-12-20 12:01:00', $tz));
        } catch (ValidasiException) {
            $tolakDeadline = true;
        }
        assertTrue($tolakDeadline, 'Respons setelah deadline harus ditolak');
    });
});

test('Fase 4: Satu respons per peserta, pencegahan duplikat DB, dan penolakan peserta di luar target', function (): void {
    withTransaction(function (): void {
        $kelA = createKelompokFixture('Kelompok Target A');
        $kelB = createKelompokFixture('Kelompok Luar B');
        $ketua = createUserFixture('ketua_desa', null);
        $pesertaA = createPesertaFixture($kelA, $ketua['id']);
        $pesertaB = createPesertaFixture($kelB, $ketua['id']);

        loginAsUser($ketua['id']);
        $svc = new EventBesarService();
        $req = Request::create('POST', '/event/besar', [], [], '10.102.0.1');
        $eventId = $svc->buat([
            'judul' => 'Event Khusus A',
            'deadline_form' => '2026-12-25 23:59',
            'nominal_shodaqoh_min' => '10000',
            'target' => 'kelompok_tertentu',
            'kelompok_ids' => [$kelA],
            'sesi' => [
                ['nama' => 'Sesi 1', 'mulai_at' => '2026-12-26 08:00', 'selesai_at' => '2026-12-26 10:00'],
            ],
        ], Auth::principal(), $req);
        $svc->ubahStatus($eventId, 'terbuka', Auth::principal(), $req);

        $respSvc = new EventResponseService();
        $tz = new DateTimeZone('Asia/Jakarta');

        // Peserta luar target tidak bisa mengisi (service + HTTP 403)
        loginAsPeserta($pesertaB['id']);
        $tolakTarget = false;
        try {
            $respSvc->simpanRespons($eventId, [
                'kehadiran' => 'hadir',
                'nominal_shodaqoh' => '10000',
                'metode_shodaqoh' => 'tunai',
                'nama_penerima' => 'Bendahara Panitia',
            ], Auth::principal(), $req, new DateTimeImmutable('2026-12-20 10:00:00', $tz));
        } catch (ValidasiException) {
            $tolakTarget = true;
        }
        assertTrue($tolakTarget, 'Peserta di luar target tidak boleh mengisi');
        assertSame(403, getHtml('/event/besar/' . $eventId . '/form')->status());

        // Peserta target mengisi lalu memperbarui -> tetap 1 baris
        loginAsPeserta($pesertaA['id']);
        $respSvc->simpanRespons($eventId, [
            'kehadiran' => 'hadir',
            'nominal_shodaqoh' => '15000',
            'metode_shodaqoh' => 'tunai',
                'nama_penerima' => 'Bendahara Panitia',
        ], Auth::principal(), $req, new DateTimeImmutable('2026-12-20 10:00:00', $tz));
        $respSvc->simpanRespons($eventId, [
            'kehadiran' => 'hadir',
            'nominal_shodaqoh' => '20000',
            'metode_shodaqoh' => 'tunai',
                'nama_penerima' => 'Bendahara Panitia',
        ], Auth::principal(), $req, new DateTimeImmutable('2026-12-20 10:05:00', $tz));

        $cntStmt = pdo()->prepare('SELECT COUNT(*) FROM event_responses WHERE event_id = ? AND peserta_id = ?');
        $cntStmt->execute([$eventId, $pesertaA['id']]);
        assertSame(1, (int) $cntStmt->fetchColumn());

        // Simulasi balapan insert langsung -> UNIQUE event_id + peserta_id menolak
        $duplikatDb = false;
        try {
            EventResponse::insertBaru($eventId, $pesertaA['id'], [
                'kehadiran' => 'hadir',
                'alasan_izin' => null,
                'nominal_shodaqoh' => 10000,
                'metode_shodaqoh' => 'tunai',
                'nama_penerima' => 'Bendahara Panitia',
                'jawaban_tambahan' => '{}',
            ]);
        } catch (PDOException) {
            $duplikatDb = true;
        }
        assertTrue($duplikatDb, 'UNIQUE (event_id, peserta_id) harus mencegah baris ganda');
    });
});

test('Fase 4: Izin berlaku untuk semua sesi, bebas alpa, dan batal saat diubah menjadi hadir', function (): void {
    withTransaction(function (): void {
        $kel = createKelompokFixture('Kelompok EB Izin');
        $ketua = createUserFixture('ketua_desa', null);
        $peserta1 = createPesertaFixture($kel, $ketua['id']);
        $peserta2 = createPesertaFixture($kel, $ketua['id']);

        loginAsUser($ketua['id']);
        $svc = new EventBesarService();
        $req = Request::create('POST', '/event/besar', [], [], '10.103.0.1');
        $eventId = $svc->buat([
            'judul' => 'Event Izin Multi Sesi',
            'deadline_form' => '2026-12-15 23:59',
            'nominal_shodaqoh_min' => '20000',
            'target' => 'semua',
            'sesi' => [
                ['nama' => 'Sesi 1', 'mulai_at' => '2026-12-10 08:00', 'selesai_at' => '2026-12-10 10:00'],
                ['nama' => 'Sesi 2', 'mulai_at' => '2026-12-10 13:00', 'selesai_at' => '2026-12-10 15:00'],
            ],
        ], Auth::principal(), $req);
        $svc->ubahStatus($eventId, 'terbuka', Auth::principal(), $req);
        $sesiList = EventSesi::findByEventId($eventId);
        $sesi1Id = (int) $sesiList[0]['id'];
        $sesi2Id = (int) $sesiList[1]['id'];

        $respSvc = new EventResponseService();
        $tz = new DateTimeZone('Asia/Jakarta');

        // Peserta 1 memilih izin -> tidak perlu shodaqoh (0, null) dan otomatis izin di semua sesi
        loginAsPeserta($peserta1['id']);
        $respSvc->simpanRespons($eventId, [
            'kehadiran' => 'izin',
            'alasan_izin' => 'Sakit demam',
        ], Auth::principal(), $req, new DateTimeImmutable('2026-12-09 10:00:00', $tz));

        $resp1 = EventResponse::findByEventPeserta($eventId, $peserta1['id']);
        assertSame(0, (int) $resp1['nominal_shodaqoh']);
        assertSame(null, $resp1['metode_shodaqoh']);
        assertSame('izin', Presensi::findBySesiPeserta($sesi1Id, $peserta1['id'])['status'] ?? null);
        assertSame('izin', Presensi::findBySesiPeserta($sesi2Id, $peserta1['id'])['status'] ?? null);

        // Jalankan alpa otomatis -> peserta 1 TIDAK jadi alpa, peserta 2 jadi alpa
        $tutupSvc = new PresensiTutupService();
        $tutupSvc->prosesSesi($sesi1Id, new DateTimeImmutable('2026-12-10 10:05:00', $tz));
        assertSame('izin', Presensi::findBySesiPeserta($sesi1Id, $peserta1['id'])['status'] ?? null);
        assertSame('alpa', Presensi::findBySesiPeserta($sesi1Id, $peserta2['id'])['status'] ?? null);

        // Peserta 2 juga izin dulu lalu punya presensi nyata di sesi 2, lalu ubah ke hadir -> presensi nyata tetap, izin batal
        loginAsPeserta($peserta2['id']);
        $respSvc->simpanRespons($eventId, [
            'kehadiran' => 'izin',
            'alasan_izin' => 'Urusan keluarga',
        ], Auth::principal(), $req, new DateTimeImmutable('2026-12-09 11:00:00', $tz));

        // Misal di sesi 2 ternyata sempat discan hadir (presensi nyata)
        pdo()->prepare("DELETE FROM presensi WHERE sesi_id = ? AND peserta_id = ?")->execute([$sesi2Id, $peserta2['id']]);
        Presensi::catat([
            'event_id' => $eventId,
            'sesi_id' => $sesi2Id,
            'peserta_id' => $peserta2['id'],
            'status' => 'hadir',
            'metode' => 'qr',
            'dicatat_oleh' => $ketua['id'],
            'waktu' => '2026-12-10 13:05:00',
            'catatan' => null,
        ]);

        // Peserta 1 ubah dari izin ke hadir -> izin di sesi 1 & 2 dihapus
        loginAsPeserta($peserta1['id']);
        $respSvc->simpanRespons($eventId, [
            'kehadiran' => 'hadir',
            'nominal_shodaqoh' => '25000',
            'metode_shodaqoh' => 'tunai',
                'nama_penerima' => 'Bendahara Panitia',
        ], Auth::principal(), $req, new DateTimeImmutable('2026-12-09 12:00:00', $tz));
        assertSame(null, Presensi::findBySesiPeserta($sesi1Id, $peserta1['id']));
        assertSame(null, Presensi::findBySesiPeserta($sesi2Id, $peserta1['id']));

        // Peserta 2 ubah ke hadir -> presensi nyata QR di sesi 2 tetap bertahan
        loginAsPeserta($peserta2['id']);
        $respSvc->simpanRespons($eventId, [
            'kehadiran' => 'hadir',
            'nominal_shodaqoh' => '20000',
            'metode_shodaqoh' => 'tunai',
                'nama_penerima' => 'Bendahara Panitia',
        ], Auth::principal(), $req, new DateTimeImmutable('2026-12-09 12:05:00', $tz));
        assertSame('hadir', Presensi::findBySesiPeserta($sesi2Id, $peserta2['id'])['status'] ?? null);
        assertSame('qr', Presensi::findBySesiPeserta($sesi2Id, $peserta2['id'])['metode'] ?? null);
    });
});

test('Fase 4: Scan presensi QR multi-sesi event besar memakai mekanisme Fase 3', function (): void {
    withTransaction(function (): void {
        $kel = createKelompokFixture('Kelompok EB Scan');
        $ketua = createUserFixture('ketua_desa', null);
        $divPres = createUserFixture('divisi_presensi', null);
        $peserta = createPesertaFixture($kel, $ketua['id']);

        loginAsUser($ketua['id']);
        $svc = new EventBesarService();
        $req = Request::create('POST', '/event/besar', [], [], '10.104.0.1');
        $eventId = $svc->buat([
            'judul' => 'Event Scan Multi Sesi',
            'deadline_form' => '2026-12-25 23:59',
            'nominal_shodaqoh_min' => '0',
            'target' => 'semua',
            'sesi' => [
                ['nama' => 'Sesi Pagi', 'mulai_at' => '2026-12-20 08:00', 'selesai_at' => '2026-12-20 10:00'],
                ['nama' => 'Sesi Sore', 'mulai_at' => '2026-12-20 15:00', 'selesai_at' => '2026-12-20 17:00'],
            ],
        ], Auth::principal(), $req);
        $svc->ubahStatus($eventId, 'terbuka', Auth::principal(), $req);
        $sesiList = EventSesi::findByEventId($eventId);

        $tz = new DateTimeZone('Asia/Jakarta');
        $aktif = EventSesi::sesiDalamJendelaPresensi(new DateTimeImmutable('2026-12-20 07:50:00', $tz));
        $aktifIds = array_map(static fn (array $r): int => (int) $r['id'], $aktif);
        assertTrue(in_array((int) $sesiList[0]['id'], $aktifIds, true), 'Sesi pagi event besar harus muncul di daftar scan');

        loginAsUser($divPres['id']);
        $presSvc = new PresensiService();
        $res = $presSvc->scanQr(
            (int) $sesiList[0]['id'],
            $peserta['token'],
            Auth::principal(),
            $req,
            new DateTimeImmutable('2026-12-20 08:05:00', $tz)
        );
        assertSame('success', $res['status']);
        assertSame('hadir', Presensi::findBySesiPeserta((int) $sesiList[0]['id'], $peserta['id'])['status'] ?? null);
    });
});

test('Fase 4: Konfirmasi shodaqoh hanya oleh bendahara dan hak akses 403 per role + cakupan', function (): void {
    withTransaction(function (): void {
        $kelA = createKelompokFixture('Kelompok Scope A');
        $kelB = createKelompokFixture('Kelompok Scope B');
        $ketua = createUserFixture('ketua_desa', null);
        $bendahara = createUserFixture('bendahara_desa', null);
        $pembina = createUserFixture('pembina_desa', null);
        $ketuaKelA = createUserFixture('ketua_kelompok', $kelA);
        $divPres = createUserFixture('divisi_presensi', null);

        $pesertaA = createPesertaFixture($kelA, $ketua['id']);
        $pesertaB = createPesertaFixture($kelB, $ketua['id']);
        pdo()->prepare('UPDATE peserta SET nama = ? WHERE id = ?')->execute(['Peserta Scope A', $pesertaA['id']]);
        pdo()->prepare('UPDATE peserta SET nama = ? WHERE id = ?')->execute(['Peserta Scope B', $pesertaB['id']]);

        loginAsUser($ketua['id']);
        $svc = new EventBesarService();
        $req = Request::create('POST', '/event/besar', [], [], '10.105.0.1');
        $eventId = $svc->buat([
            'judul' => 'Event Hak Akses',
            'deadline_form' => '2026-12-25 23:59',
            'nominal_shodaqoh_min' => '10000',
            'target' => 'semua',
            'sesi' => [
                ['nama' => 'Sesi 1', 'mulai_at' => '2026-12-26 08:00', 'selesai_at' => '2026-12-26 10:00'],
            ],
        ], Auth::principal(), $req);
        $svc->ubahStatus($eventId, 'terbuka', Auth::principal(), $req);

        $tz = new DateTimeZone('Asia/Jakarta');
        $respSvc = new EventResponseService();
        loginAsPeserta($pesertaA['id']);
        $respAId = $respSvc->simpanRespons($eventId, [
            'kehadiran' => 'hadir',
            'nominal_shodaqoh' => '30000',
            'metode_shodaqoh' => 'tunai',
                'nama_penerima' => 'Bendahara Panitia',
        ], Auth::principal(), $req, new DateTimeImmutable('2026-12-20 10:00:00', $tz));

        loginAsPeserta($pesertaB['id']);
        $respSvc->simpanRespons($eventId, [
            'kehadiran' => 'hadir',
            'nominal_shodaqoh' => '40000',
            'metode_shodaqoh' => 'tunai',
                'nama_penerima' => 'Bendahara Panitia',
        ], Auth::principal(), $req, new DateTimeImmutable('2026-12-20 10:00:00', $tz));

        // Ketua desa, pembina, ketua kelompok -> 403 konfirmasi shodaqoh
        foreach ([$ketua['id'], $pembina['id'], $ketuaKelA['id']] as $uid) {
            loginAsUser($uid);
            $res = app()->handle(Request::create(
                'POST',
                '/event/besar/' . $eventId . '/shodaqoh/' . $respAId . '/konfirmasi',
                ['_token' => Csrf::token()],
                [],
                '127.0.0.1',
                'TestAgent/1.0'
            ));
            assertSame(403, $res->status());
        }

        // Pembina -> 403 semua endpoint tulis event besar
        loginAsUser($pembina['id']);
        $pembinaPost = app()->handle(Request::create(
            'POST',
            '/event/besar',
            ['_token' => Csrf::token(), 'judul' => 'X'],
            [],
            '127.0.0.1',
            'TestAgent/1.0'
        ));
        assertSame(403, $pembinaPost->status());

        // Divisi presensi -> 403 ekspor respons
        loginAsUser($divPres['id']);
        assertSame(403, getHtml('/event/besar/' . $eventId . '/ekspor')->status());

        // Bendahara konfirmasi shodaqoh -> sukses & tidak masuk kas_transaksi
        loginAsUser($bendahara['id']);
        $konfRes = app()->handle(Request::create(
            'POST',
            '/event/besar/' . $eventId . '/shodaqoh/' . $respAId . '/konfirmasi',
            ['_token' => Csrf::token()],
            [],
            '127.0.0.1',
            'TestAgent/1.0'
        ));
        assertSame(302, $konfRes->status());
        $updated = EventResponse::findById($respAId);
        assertSame('dikonfirmasi', $updated['status_konfirmasi']);
        assertSame($bendahara['id'], (int) $updated['dikonfirmasi_oleh']);
        $kasCount = (int) pdo()->query('SELECT COUNT(*) FROM kas_transaksi')->fetchColumn();
        assertSame(0, $kasCount);

        // Ketua kelompok A hanya melihat peserta kelompok A di rekap & ekspor
        loginAsUser($ketuaKelA['id']);
        $detail = getHtml('/event/besar/' . $eventId);
        assertSame(200, $detail->status());
        assertContains('Peserta Scope A', $detail->body());
        assertNotContains('Peserta Scope B', $detail->body());
    });
});

test('Fase 4: Ekspor CSV UTF-8 BOM, anti CSV injection, tanpa kontak orang tua, dan audit log', function (): void {
    withTransaction(function (): void {
        $kel = createKelompokFixture('Kelompok CSV');
        $ketua = createUserFixture('ketua_desa', null);
        $peserta = createPesertaFixture($kel, $ketua['id']);
        pdo()->prepare(
            'UPDATE peserta SET nama = ?, no_wa = ?, nama_ayah = ?, no_wa_ayah = ? WHERE id = ?'
        )->execute(['=CMD("calc")', '6281234567899', 'Bapak Rahasia', '6289999999999', $peserta['id']]);

        loginAsUser($ketua['id']);
        $svc = new EventBesarService();
        $req = Request::create('POST', '/event/besar', [], [], '10.106.0.1');
        $eventId = $svc->buat([
            'judul' => 'Event Ekspor CSV',
            'deadline_form' => '2026-12-25 23:59',
            'nominal_shodaqoh_min' => '10000',
            'target' => 'semua',
            'sesi' => [
                ['nama' => 'Sesi 1', 'mulai_at' => '2026-12-26 08:00', 'selesai_at' => '2026-12-26 10:00'],
            ],
        ], Auth::principal(), $req);
        $svc->ubahStatus($eventId, 'terbuka', Auth::principal(), $req);

        loginAsPeserta($peserta['id']);
        (new EventResponseService())->simpanRespons($eventId, [
            'kehadiran' => 'izin',
            'alasan_izin' => '+SUM(1,2)',
        ], Auth::principal(), $req, new DateTimeImmutable('2026-12-20 10:00:00', new DateTimeZone('Asia/Jakarta')));

        loginAsUser($ketua['id']);
        $resp = getHtml('/event/besar/' . $eventId . '/ekspor');
        assertSame(200, $resp->status());
        $csv = $resp->body();

        assertTrue(str_starts_with($csv, "\xEF\xBB\xBF"), 'CSV harus diawali UTF-8 BOM');
        assertContains("'=CMD(\"\"calc\"\")", $csv);
        assertContains("'+SUM(1,2)", $csv);
        assertNotContains('6281234567899', $csv);
        assertNotContains('Bapak Rahasia', $csv);
        assertNotContains('6289999999999', $csv);

        $auditStmt = pdo()->prepare("SELECT COUNT(*) FROM audit_logs WHERE aksi = 'export_csv' AND entitas_id = ?");
        $auditStmt->execute([$eventId]);
        assertSame(1, (int) $auditStmt->fetchColumn());
    });
});

test('Fase 4: Tampilan peserta menu Event menampilkan event besar dan form respons', function (): void {
    withTransaction(function (): void {
        $kel = createKelompokFixture('Kelompok UI Peserta');
        $ketua = createUserFixture('ketua_desa', null);
        $peserta = createPesertaFixture($kel, $ketua['id']);

        loginAsUser($ketua['id']);
        $svc = new EventBesarService();
        $req = Request::create('POST', '/event/besar', [], [], '10.107.0.1');
        $eventId = $svc->buat([
            'judul' => 'Kemah Pemuda KMM Unik',
            'deadline_form' => '2026-12-25 23:59',
            'nominal_shodaqoh_min' => '15000',
            'target' => 'semua',
            'sesi' => [
                ['nama' => 'Sesi Pembukaan', 'mulai_at' => '2026-12-26 08:00', 'selesai_at' => '2026-12-26 10:00'],
            ],
        ], Auth::principal(), $req);
        $svc->ubahStatus($eventId, 'terbuka', Auth::principal(), $req);

        loginAsPeserta($peserta['id']);
        $listPage = getHtml('/event');
        assertSame(200, $listPage->status());
        assertContains('Kemah Pemuda KMM Unik', $listPage->body());

        $formPage = getHtml('/event/besar/' . $eventId . '/form');
        assertSame(200, $formPage->status());
        assertContains('Kemah Pemuda KMM Unik', $formPage->body());
        assertContains('Sesi Pembukaan', $formPage->body());
    });
});

test('Fase 4: Form Google Form kondisional (hadir, qris, izin), radio, dan upload berkas privat', function (): void {
    withTransaction(function (): void {
        $kelA = createKelompokFixture('Kelompok GF A');
        $kelB = createKelompokFixture('Kelompok GF B');
        $ketua = createUserFixture('ketua_desa', null);
        $ketuaKelB = createUserFixture('ketua_kelompok', $kelB);
        $pesertaA = createPesertaFixture($kelA, $ketua['id']);
        $pesertaA2 = createPesertaFixture($kelA, $ketua['id']);

        loginAsUser($ketua['id']);
        $svc = new EventBesarService();
        $req = Request::create('POST', '/event/besar', [], [], '10.108.0.1');

        // Buat event hanya dengan tanggal & jam (tanpa nominal shodaqoh di awal)
        $eventId = $svc->buat([
            'judul' => 'Kemah Akbar Google Form',
            'mulai_at' => '2026-12-27 08:00',
            'selesai_at' => '2026-12-28 15:00',
            'lokasi' => 'Bumi Perkemahan',
            'target' => 'semua',
        ], Auth::principal(), $req);

        $ev = Event::findBesarById($eventId);
        assertSame('2026-12-27 08:00:00', $ev['mulai_at']);
        assertSame('2026-12-28 15:00:00', $ev['selesai_at']);
        assertSame(1, count($ev['sesi_list']));

        // Konfigurasi Form Builder (bagian Hadir & Izin; bagian 'qris' sudah dihapus dan ditolak)
        $tolakBagianQris = false;
        try {
            $svc->simpanFormBuilder($eventId, [
                'deadline_form' => '2026-12-26 23:59',
                'nominal_shodaqoh_min' => '20000',
                'fields' => [
                    ['bagian' => 'qris', 'tipe' => 'file', 'label' => 'Bukti', 'nilai' => '', 'wajib' => 1],
                ],
            ], Auth::principal(), $req);
        } catch (ValidasiException) {
            $tolakBagianQris = true;
        }
        assertTrue($tolakBagianQris, 'Bagian qris di form builder harus ditolak karena sudah dihapus');

        $svc->simpanFormBuilder($eventId, [
            'deadline_form' => '2026-12-26 23:59',
            'nominal_shodaqoh_min' => '20000',
            'fields' => [
                ['bagian' => 'hadir', 'tipe' => 'radio', 'label' => 'Ukuran Jersey', 'nilai' => "M\nL\nXL", 'wajib' => 1],
                ['bagian' => 'izin', 'tipe' => 'file', 'label' => 'Surat Izin', 'nilai' => '', 'wajib' => 1],
                ['bagian' => 'izin', 'tipe' => 'link', 'label' => 'Unduh Format Surat', 'nilai' => 'https://example.com/surat.pdf', 'wajib' => 0],
            ],
        ], Auth::principal(), $req);
        $svc->ubahStatus($eventId, 'terbuka', Auth::principal(), $req);

        // Siapkan QRIS dummy
        $qrisImg = buatGambarUji(300, 300);
        $qrisRel = 'qris/uji-gf-' . bin2hex(random_bytes(4)) . '.jpg';
        $qrisAbs = dirname(__DIR__) . '/storage/uploads/' . $qrisRel;
        if (!is_dir(dirname($qrisAbs))) {
            mkdir(dirname($qrisAbs), 0755, true);
        }
        copy($qrisImg, $qrisAbs);
        Setting::simpan('qris_path', $qrisRel, $ketua['id']);

        $fields = EventFormField::findByEventId($eventId);
        $jerseyId = (string) $fields[0]['id'];
        $suratId = (string) $fields[1]['id'];

        $respSvc = new EventResponseService();
        $tz = new DateTimeZone('Asia/Jakarta');
        $now = new DateTimeImmutable('2026-12-20 10:00:00', $tz);

        // 1. Hadir + Tunai -> wajib nama_penerima dan bagian 'hadir', bagian 'izin' tidak memblokir
        loginAsPeserta($pesertaA['id']);
        $tolakPenerimaKosong = false;
        try {
            $respSvc->simpanRespons($eventId, [
                'kehadiran' => 'hadir',
                'nominal_shodaqoh' => '20000',
                'metode_shodaqoh' => 'tunai',
                'jawaban' => [$jerseyId => 'L'],
            ], Auth::principal(), $req, $now);
        } catch (ValidasiException) {
            $tolakPenerimaKosong = true;
        }
        assertTrue($tolakPenerimaKosong, 'Nama penerima wajib diisi untuk metode tunai');

        $tolakJerseyKosong = false;
        try {
            $respSvc->simpanRespons($eventId, [
                'kehadiran' => 'hadir',
                'nominal_shodaqoh' => '20000',
                'metode_shodaqoh' => 'tunai',
                'nama_penerima' => 'Bendahara Panitia',
                'jawaban' => [],
            ], Auth::principal(), $req, $now);
        } catch (ValidasiException) {
            $tolakJerseyKosong = true;
        }
        assertTrue($tolakJerseyKosong, 'Field wajib bagian hadir harus divalidasi saat hadir');

        $respSvc->simpanRespons($eventId, [
            'kehadiran' => 'hadir',
            'nominal_shodaqoh' => '20000',
            'metode_shodaqoh' => 'tunai',
            'nama_penerima' => 'Bendahara Panitia',
            'jawaban' => [$jerseyId => 'L'],
        ], Auth::principal(), $req, $now);

        // 2. Hadir + QRIS -> bukti_transfer bawaan wajib diunggah & tersimpan privat di _bukti_transfer
        $tolakBuktiKosong = false;
        try {
            $respSvc->simpanRespons($eventId, [
                'kehadiran' => 'hadir',
                'nominal_shodaqoh' => '25000',
                'metode_shodaqoh' => 'qris',
                'jawaban' => [$jerseyId => 'XL'],
            ], Auth::principal(), $req, $now);
        } catch (ValidasiException) {
            $tolakBuktiKosong = true;
        }
        assertTrue($tolakBuktiKosong, 'Upload bukti transfer wajib untuk metode QRIS');

        $buktiImg = buatGambarUji(400, 400);
        $reqQris = Request::create('POST', '/event/besar/' . $eventId . '/form', [], [], '10.108.0.2', 'TestAgent/1.0', [
            'bukti_transfer' => [
                'name' => 'bukti.jpg',
                'type' => 'image/jpeg',
                'tmp_name' => $buktiImg,
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($buktiImg),
            ],
        ]);
        $respQrisId = $respSvc->simpanRespons($eventId, [
            'kehadiran' => 'hadir',
            'nominal_shodaqoh' => '25000',
            'metode_shodaqoh' => 'qris',
            'jawaban' => [$jerseyId => 'XL'],
        ], Auth::principal(), $reqQris, $now);

        // Peserta pemilik bisa melihat berkas _bukti_transfer, peserta lain & ketua kelompok lain ditolak 403
        assertSame(200, getHtml('/event/besar/' . $eventId . '/berkas/' . $respQrisId . '/_bukti_transfer')->status());

        loginAsPeserta($pesertaA2['id']);
        assertSame(403, getHtml('/event/besar/' . $eventId . '/berkas/' . $respQrisId . '/_bukti_transfer')->status());

        loginAsUser($ketuaKelB['id']);
        assertSame(403, getHtml('/event/besar/' . $eventId . '/berkas/' . $respQrisId . '/_bukti_transfer')->status());

        // 3. Izin -> bagian 'hadir' & 'qris' tidak memblokir; bagian 'izin' file upload wajib
        loginAsPeserta($pesertaA2['id']);
        $tolakSuratKosong = false;
        try {
            $respSvc->simpanRespons($eventId, [
                'kehadiran' => 'izin',
                'alasan_izin' => 'Acara keluarga',
            ], Auth::principal(), $req, $now);
        } catch (ValidasiException) {
            $tolakSuratKosong = true;
        }
        assertTrue($tolakSuratKosong, 'Field wajib bagian izin harus divalidasi saat izin');

        $suratImg = buatGambarUji(400, 400);
        $reqIzin = Request::create('POST', '/event/besar/' . $eventId . '/form', [], [], '10.108.0.3', 'TestAgent/1.0', [
            'jawaban_file' => [
                $suratId => [
                    'name' => 'surat.jpg',
                    'type' => 'image/jpeg',
                    'tmp_name' => $suratImg,
                    'error' => UPLOAD_ERR_OK,
                    'size' => filesize($suratImg),
                ],
            ],
        ]);
        $respSvc->simpanRespons($eventId, [
            'kehadiran' => 'izin',
            'alasan_izin' => 'Acara keluarga',
        ], Auth::principal(), $reqIzin, $now);

        @unlink($qrisImg);
        @unlink($qrisAbs);
        @unlink($buktiImg);
        @unlink($suratImg);
    });
});

// ============================================================================
// Fase 5: Sekretariat (Notulensi & PDF) & Keuangan (Kas, Tabungan, Shodaqoh, Log)
// ============================================================================

test('Fase 5: Kas desa menghitung saldo per bentuk, mengabaikan soft delete, ekspor CSV aman, dan mencatat audit', function (): void {
    withTransaction(function (): void {
        $bendahara = createUserFixture('bendahara_desa');
        loginAsUser($bendahara['id']);

        $kasSvc = new \App\Services\KasService();
        $req = new Request('POST', '/kas/tambah');

        $id1 = $kasSvc->simpan([
            'tanggal' => '2026-12-10',
            'jenis' => 'masuk',
            'bentuk' => 'cash',
            'kategori' => 'Infaq',
            'nominal' => '150000',
            'keterangan' => '=SUM(A1:A2)',
        ], null, Auth::principal(), $req);

        $id2 = $kasSvc->simpan([
            'tanggal' => '2026-12-11',
            'jenis' => 'masuk',
            'bentuk' => 'saldo',
            'kategori' => 'Transfer',
            'nominal' => '200000',
            'keterangan' => '+cmd',
        ], null, Auth::principal(), $req);

        $id3 = $kasSvc->simpan([
            'tanggal' => '2026-12-12',
            'jenis' => 'keluar',
            'bentuk' => 'cash',
            'kategori' => 'Konsumsi',
            'nominal' => '50000',
            'keterangan' => 'Snack',
        ], null, Auth::principal(), $req);

        $desaId = seededDesaId();
        $saldo = \App\Models\KasTransaksi::saldoRingkas($desaId);
        assertSame(100000, $saldo['cash'], 'Saldo cash harus 150000 - 50000');
        assertSame(200000, $saldo['saldo'], 'Saldo non-tunai harus 200000');
        assertSame(300000, $saldo['total'], 'Total saldo harus 300000');

        // Edit id1
        $kasSvc->perbarui($id1, [
            'tanggal' => '2026-12-10',
            'jenis' => 'masuk',
            'bentuk' => 'cash',
            'kategori' => 'Infaq',
            'nominal' => '180000',
            'keterangan' => '=SUM(A1:A2)',
        ], null, Auth::principal(), new Request('POST', '/kas/' . $id1 . '/edit'));

        $saldo2 = \App\Models\KasTransaksi::saldoRingkas($desaId);
        assertSame(130000, $saldo2['cash'], 'Saldo cash setelah edit harus 130000');

        // Soft delete id3 -> pengeluaran 50000 diabaikan
        $kasSvc->hapus($id3, Auth::principal(), new Request('POST', '/kas/' . $id3 . '/hapus'));
        $saldo3 = \App\Models\KasTransaksi::saldoRingkas($desaId);
        assertSame(180000, $saldo3['cash'], 'Baris terhapus tidak boleh dihitung ke saldo');

        // Ekspor CSV aman dari CSV injection
        $csv = $kasSvc->eksporCsv($desaId, ['periode' => 'semua'], Auth::principal(), new Request('GET', '/kas/ekspor'));
        assertTrue(str_starts_with($csv, "\xEF\xBB\xBF"), 'CSV kas harus diawali UTF-8 BOM');
        assertContains("'=SUM(A1:A2)", $csv, 'Sel berawalan = harus disanitasi');
        assertContains("'+cmd", $csv, 'Sel berawalan + harus disanitasi');

        $auditStmt = pdo()->prepare("SELECT COUNT(*) FROM audit_logs WHERE modul = 'kas' AND entitas_id IN (?, ?, ?)");
        $auditStmt->execute([$id1, $id2, $id3]);
        assertTrue((int) $auditStmt->fetchColumn() >= 5, 'Create, update, dan delete kas harus tercatat di audit_logs');
    });
});

test('Fase 5: Shodaqoh kas pemetaan tunai/qris, konfirmasi atomik & idempoten, dan input langsung bendahara', function (): void {
    withTransaction(function (): void {
        $ketua = createUserFixture('ketua_desa');
        $bendahara = createUserFixture('bendahara_desa');
        $k1 = createKelompokFixture('Kelompok S1');
        $p1 = createPesertaFixture($k1, $ketua['id']);
        $desaId = seededDesaId();

        $svc = new \App\Services\ShodaqohKasService();

        // Peserta mengajukan 2 shodaqoh (tunai & qris) + 1 yang akan ditolak
        loginAsPeserta($p1['id']);
        $sTunai = $svc->ajukanPeserta(['nominal' => '50000', 'metode' => 'tunai'], Auth::principal(), new Request('POST', '/shodaqoh'));
        $sQris = $svc->ajukanPeserta(['nominal' => '75000', 'metode' => 'qris'], Auth::principal(), new Request('POST', '/shodaqoh'));
        $sTolak = $svc->ajukanPeserta(['nominal' => '10000', 'metode' => 'tunai'], Auth::principal(), new Request('POST', '/shodaqoh'));

        // Bendahara mengonfirmasi tunai -> jadi cash; dan klik ganda (idempoten)
        loginAsUser($bendahara['id']);
        $res1 = $svc->prosesKonfirmasi($sTunai, 'dikonfirmasi', Auth::principal(), new Request('POST', '/shodaqoh/' . $sTunai . '/konfirmasi'));
        $res2 = $svc->prosesKonfirmasi($sTunai, 'dikonfirmasi', Auth::principal(), new Request('POST', '/shodaqoh/' . $sTunai . '/konfirmasi'));
        assertSame('dikonfirmasi', $res1);
        assertSame('sudah_dikonfirmasi', $res2, 'Konfirmasi ganda harus idempoten');

        $cntStmt = pdo()->prepare('SELECT COUNT(*) FROM kas_transaksi WHERE shodaqoh_kas_id = ?');
        $cntStmt->execute([$sTunai]);
        assertSame(1, (int) $cntStmt->fetchColumn(), 'Konfirmasi ganda hanya boleh membuat 1 baris kas_transaksi');

        // Konfirmasi QRIS -> jadi saldo
        $svc->prosesKonfirmasi($sQris, 'dikonfirmasi', Auth::principal(), new Request('POST', '/shodaqoh/' . $sQris . '/konfirmasi'));

        // Tolak -> tidak membuat kas_transaksi
        $svc->prosesKonfirmasi($sTolak, 'ditolak', Auth::principal(), new Request('POST', '/shodaqoh/' . $sTolak . '/tolak'));
        $cntStmt->execute([$sTolak]);
        assertSame(0, (int) $cntStmt->fetchColumn(), 'Penolakan tidak boleh membuat kas_transaksi');

        // Input langsung bendahara -> otomatis dikonfirmasi + dibuat_oleh terisi + kas_transaksi
        $sLangsung = $svc->inputLangsungBendahara([
            'peserta_id' => $p1['id'],
            'nominal' => '100000',
            'metode' => 'qris',
        ], Auth::principal(), new Request('POST', '/shodaqoh'));

        $rowLangsung = \App\Models\ShodaqohKas::findById($sLangsung);
        assertSame('dikonfirmasi', $rowLangsung['status_konfirmasi'] ?? null);
        assertSame($bendahara['id'], (int) ($rowLangsung['dibuat_oleh'] ?? 0));

        $saldoKas = \App\Models\KasTransaksi::saldoRingkas($desaId);
        assertSame(50000, $saldoKas['cash'], 'Shodaqoh tunai harus masuk ke cash');
        assertSame(175000, $saldoKas['saldo'], 'Shodaqoh QRIS (75000 + 100000) harus masuk ke saldo');
    });
});

test('Fase 5: Tabungan peserta saldo tidak pernah negatif (tarik, edit, hapus setoran) & pencarian minimal', function (): void {
    withTransaction(function (): void {
        $ketua = createUserFixture('ketua_desa');
        $bendahara = createUserFixture('bendahara_desa');
        $k1 = createKelompokFixture('Kelompok T1');
        $p1 = createPesertaFixture($k1, $ketua['id']);

        loginAsUser($bendahara['id']);
        $svc = new \App\Services\TabunganService();

        $setor1 = $svc->catat([
            'peserta_id' => $p1['id'],
            'tanggal' => '2026-12-10',
            'jenis' => 'setor',
            'nominal' => '100000',
            'keterangan' => 'Setoran awal',
        ], Auth::principal(), new Request('POST', '/tabungan'));

        $tarik1 = $svc->catat([
            'peserta_id' => $p1['id'],
            'tanggal' => '2026-12-11',
            'jenis' => 'tarik',
            'nominal' => '60000',
            'keterangan' => 'Tarik sebagian',
        ], Auth::principal(), new Request('POST', '/tabungan'));

        assertSame(40000, \App\Models\TabunganTransaksi::saldoPeserta($p1['id']));

        // Tarik melebihi saldo (50000 > 40000) harus ditolak
        assertThrows(ValidasiException::class, function () use ($svc, $p1): void {
            $svc->catat([
                'peserta_id' => $p1['id'],
                'tanggal' => '2026-12-12',
                'jenis' => 'tarik',
                'nominal' => '50000',
            ], Auth::principal(), new Request('POST', '/tabungan'));
        }, 'Penarikan melebihi saldo harus ditolak');

        // Edit setoran awal dari 100000 menjadi 50000 (saldo jadi -10000) harus ditolak
        assertThrows(ValidasiException::class, function () use ($svc, $setor1): void {
            $svc->perbarui($setor1, [
                'tanggal' => '2026-12-10',
                'jenis' => 'setor',
                'nominal' => '50000',
            ], Auth::principal(), new Request('POST', '/tabungan/' . $setor1 . '/edit'));
        }, 'Edit setoran yang menyebabkan saldo negatif harus ditolak');

        // Soft delete setoran awal (saldo jadi -60000) harus ditolak
        assertThrows(ValidasiException::class, function () use ($svc, $setor1): void {
            $svc->hapus($setor1, Auth::principal(), new Request('POST', '/tabungan/' . $setor1 . '/hapus'));
        }, 'Hapus setoran yang menyebabkan saldo negatif harus ditolak');

        // Soft delete penarikan -> saldo kembali 100000, lalu hapus setoran -> saldo 0
        $svc->hapus($tarik1, Auth::principal(), new Request('POST', '/tabungan/' . $tarik1 . '/hapus'));
        assertSame(100000, \App\Models\TabunganTransaksi::saldoPeserta($p1['id']));
        $svc->hapus($setor1, Auth::principal(), new Request('POST', '/tabungan/' . $setor1 . '/hapus'));
        assertSame(0, \App\Models\TabunganTransaksi::saldoPeserta($p1['id']));

        // Pencarian peserta minimal hanya mengembalikan id, nama, kelompok_nama, saldo
        $hasilCari = \App\Models\TabunganTransaksi::cariPesertaMinimal(seededDesaId(), '', 10);
        assertTrue(count($hasilCari) >= 1);
        $sample = $hasilCari[0];
        assertFalse(array_key_exists('nomor_wa', $sample), 'Pencarian tabungan tidak boleh memuat nomor_wa');
        assertFalse(array_key_exists('foto_path', $sample), 'Pencarian tabungan tidak boleh memuat foto_path');
    });
});

test('Fase 5: Notulensi CRUD, daftar hadir, upload lampiran valid/invalid, dan ekspor PDF Dompdf', function (): void {
    withTransaction(function (): void {
        $sekretaris = createUserFixture('sekretaris_desa');
        loginAsUser($sekretaris['id']);

        $svc = new \App\Services\NotulensiService();
        $pdfSvc = new \App\Services\NotulensiPdfService();

        $tmpTxt = sys_get_temp_dir() . '/notulensi_test_' . bin2hex(random_bytes(4)) . '.txt';
        file_put_contents($tmpTxt, "Lampiran teks notulensi\n");

        $nid = $svc->simpan([
            'judul' => 'Musyawarah Bulanan Desember',
            'tanggal' => '2026-12-15',
            'tempat' => 'Masjid Agung',
            'peserta_rapat' => 'Pengurus KMM Desa',
            'agenda' => 'Evaluasi kegiatan',
            'hasil' => 'Disepakati jadwal baru',
            'hadir_nama' => ['Ahmad', 'Budi'],
            'hadir_jabatan' => ['Ketua Desa', 'Sekretaris'],
            'hadir_status' => ['hadir', 'hadir'],
            'hadir_keterangan' => ['', ''],
        ], [[
            'name' => 'catatan.txt',
            'type' => 'text/plain',
            'tmp_name' => $tmpTxt,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($tmpTxt),
        ]], Auth::principal(), new Request('POST', '/notulensi/tambah'));

        $hadir = \App\Models\Notulensi::daftarHadir($nid);
        assertSame(2, count($hadir), 'Daftar hadir musyawarah harus tersimpan');
        $lampiran = \App\Models\NotulensiLampiran::findByNotulensiId($nid);
        assertSame(1, count($lampiran), 'Lampiran notulensi harus tersimpan');

        // Ekspor PDF menghasilkan header %PDF-
        $pdf = $pdfSvc->buatPdf($nid, Auth::principal(), new Request('GET', '/notulensi/' . $nid . '/pdf'));
        assertTrue(str_starts_with($pdf, '%PDF-'), 'Ekspor PDF harus menghasilkan berkas PDF valid');

        // Upload file tidak valid (.php / application/x-php atau HTML) harus ditolak
        $tmpPhp = sys_get_temp_dir() . '/bad_' . bin2hex(random_bytes(4)) . '.php';
        file_put_contents($tmpPhp, "<?php echo 1;\n");
        assertThrows(ValidasiException::class, function () use ($svc, $nid, $tmpPhp): void {
            $svc->perbarui($nid, [
                'judul' => 'Musyawarah Bulanan Desember',
                'tanggal' => '2026-12-15',
            ], [[
                'name' => 'shell.php',
                'type' => 'application/x-php',
                'tmp_name' => $tmpPhp,
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($tmpPhp),
            ]], Auth::principal(), new Request('POST', '/notulensi/' . $nid . '/edit'));
        }, 'Upload berkas PHP harus ditolak');

        foreach ($lampiran as $lamp) {
            \App\Services\UploadBerkas::hapus((string) $lamp['path']);
        }
        @unlink($tmpTxt);
        @unlink($tmpPhp);
    });
});

test('Fase 5: Hak akses 403 per role, read-only ketua desa/pembina, dan penegakan endpoint log', function (): void {
    withTransaction(function (): void {
        $ketua = createUserFixture('ketua_desa');
        $pembina = createUserFixture('pembina_desa');
        $sekretaris = createUserFixture('sekretaris_desa');
        $bendahara = createUserFixture('bendahara_desa');
        $handle = static fn (string $m, string $p, array $body = [], array $query = []): Response =>
            app()->handle(Request::create($m, $p, $m === 'GET' ? $query : $body, ['Accept' => 'text/html']));

        // Pembina 403 pada semua modul Fase 5
        loginAsUser($pembina['id']);
        foreach (['/kas', '/tabungan', '/shodaqoh', '/notulensi', '/log'] as $path) {
            assertSame(403, $handle('GET', $path)->status(), "Pembina harus 403 pada {$path}");
        }

        // Sekretaris 403 pada keuangan, peserta, dan log; 200 pada notulensi
        loginAsUser($sekretaris['id']);
        foreach (['/kas', '/tabungan', '/shodaqoh', '/peserta', '/log'] as $path) {
            assertSame(403, $handle('GET', $path)->status(), "Sekretaris harus 403 pada {$path}");
        }
        assertSame(200, $handle('GET', '/notulensi')->status(), 'Sekretaris harus 200 pada /notulensi');

        // Bendahara 403 pada notulensi, peserta, dan log; 200 pada keuangan
        loginAsUser($bendahara['id']);
        foreach (['/notulensi', '/peserta', '/log'] as $path) {
            assertSame(403, $handle('GET', $path)->status(), "Bendahara harus 403 pada {$path}");
        }
        foreach (['/kas', '/tabungan', '/shodaqoh'] as $path) {
            assertSame(200, $handle('GET', $path)->status(), "Bendahara harus 200 pada {$path}");
        }

        // Ketua desa 200 pada semua read Fase 5 termasuk /log, tapi 403 pada POST ubah/hapus
        loginAsUser($ketua['id']);
        foreach (['/kas', '/tabungan', '/shodaqoh', '/notulensi', '/log'] as $path) {
            assertSame(200, $handle('GET', $path)->status(), "Ketua desa harus 200 pada {$path}");
        }
        assertSame(403, $handle('POST', '/kas/tambah', ['_csrf' => \App\Core\Csrf::token()])->status());
        assertSame(403, $handle('POST', '/tabungan', ['_csrf' => \App\Core\Csrf::token()])->status());
        assertSame(403, $handle('POST', '/shodaqoh', ['_csrf' => \App\Core\Csrf::token()])->status());
        assertSame(403, $handle('POST', '/notulensi/tambah', ['_csrf' => \App\Core\Csrf::token()])->status());

        // Tidak ada endpoint ubah/hapus log (404)
        assertSame(404, $handle('POST', '/log/1/hapus', ['_csrf' => \App\Core\Csrf::token()])->status());
    });
});

test('Fase 5: Uji IDOR peserta pada tabungan & shodaqoh, serta perlindungan lampiran privat', function (): void {
    withTransaction(function (): void {
        $ketua = createUserFixture('ketua_desa');
        $k1 = createKelompokFixture('Kelompok IDOR');
        $p1 = createPesertaFixture($k1, $ketua['id']);
        $p2 = createPesertaFixture($k1, $ketua['id']);
        $handle = static fn (string $m, string $p): Response =>
            app()->handle(Request::create($m, $p, [], ['Accept' => 'text/html']));

        loginAsPeserta($p1['id']);
        assertSame(200, $handle('GET', '/tabungan')->status(), 'Peserta harus bisa melihat tabungan sendiri');
        assertSame(403, $handle('GET', '/shodaqoh')->status(), 'Peserta tidak punya akses ke shodaqoh kas');
        assertSame(403, app()->handle(Request::create('POST', '/shodaqoh', ['_csrf' => \App\Core\Csrf::token()], ['Accept' => 'text/html']))->status(), 'Peserta ditolak 403 saat POST /shodaqoh');

        // IDOR: peserta 1 mencoba mengakses riwayat peserta 2 atau endpoint pencarian bendahara
        assertSame(403, $handle('GET', '/tabungan/peserta/' . $p2['id'])->status(), 'Peserta 1 tidak boleh mengakses tabungan peserta 2');
        assertSame(403, $handle('GET', '/tabungan/cari-peserta')->status(), 'Peserta tidak boleh mengakses pencarian tabungan');
        assertSame(403, $handle('GET', '/shodaqoh/cari-peserta')->status(), 'Peserta tidak boleh mengakses pencarian shodaqoh');
        assertSame(403, $handle('GET', '/notulensi/1/lampiran/1')->status(), 'Peserta tidak boleh mengakses lampiran notulensi');
        assertSame(403, $handle('GET', '/kas/1/bukti')->status(), 'Peserta tidak boleh mengakses bukti kas');
    });
});

test('Fase 5: Halaman log aktivitas ketua desa dan bebas dari kebocoran PIN/token', function (): void {
    withTransaction(function (): void {
        $ketua = createUserFixture('ketua_desa');
        loginAsUser($ketua['id']);

        $res = app()->handle(Request::create('GET', '/log', ['modul' => 'auth'], ['Accept' => 'text/html']));
        assertSame(200, $res->status());
        assertContains('Log Aktivitas', $res->body());

        $badStmt = pdo()->query(
            "SELECT COUNT(*) FROM audit_logs
             WHERE (data_lama IS NOT NULL AND (data_lama LIKE '%\$2y\$%' OR data_lama LIKE '%qr_token_hash\":\"%' AND data_lama NOT LIKE '%[redacted]%'))
                OR (data_baru IS NOT NULL AND (data_baru LIKE '%\$2y\$%' OR data_baru LIKE '%qr_token_hash\":\"%' AND data_baru NOT LIKE '%[redacted]%'))"
        );
        assertSame(0, (int) $badStmt->fetchColumn(), 'Audit log tidak boleh menyimpan hash PIN atau token QR');
    });
});

test('Profil peserta: tombol Tampilkan QR dan gambar QR presensi tersedia setelah login QR', function (): void {
    withTransaction(function (): void {
        $ketua = createUserFixture('ketua_desa');
        $k1 = createKelompokFixture('Kelompok QR');
        $p1 = createPesertaFixture($k1, $ketua['id']);

        $authSvc = new \App\Services\AuthService();
        $loginRes = $authSvc->submitQr($p1['token'], new Request('POST', '/auth/qr'));
        assertTrue((bool) ($loginRes['ok'] ?? false), 'Login QR peserta harus berhasil');

        $profilRes = app()->handle(Request::create('GET', '/profil', [], ['Accept' => 'text/html']));
        assertSame(200, $profilRes->status());
        assertContains('Tampilkan QR', $profilRes->body(), 'Halaman profil peserta harus menyediakan tombol Tampilkan QR');

        $qrRes = app()->handle(Request::create('GET', '/profil/qr', [], ['Accept' => 'image/png']));
        assertSame(200, $qrRes->status());
        assertTrue(str_starts_with($qrRes->body(), "\x89PNG"), 'Endpoint /profil/qr harus mengembalikan gambar PNG valid');

        // Non-peserta ditolak 403 pada /profil/qr
        loginAsUser($ketua['id']);
        $nonPesertaQr = app()->handle(Request::create('GET', '/profil/qr', [], ['Accept' => 'text/html']));
        assertSame(403, $nonPesertaQr->status());
    });
});

require __DIR__ . '/fase6_tests.php';
require __DIR__ . '/fase7_tests.php';
require __DIR__ . '/tabungan_pengajuan_tests.php';
require __DIR__ . '/perangkat_login_tests.php';

// ============================================================================
// Runner
// ============================================================================

app();

$passed = 0;
$failed = 0;
$lines = [];

foreach ($tests as $index => $case) {
    $number = $index + 1;
    resetSession();

    try {
        $case['fn']();
        $passed++;
        $lines[] = sprintf('[PASS] %02d. %s', $number, $case['name']);
    } catch (Throwable $exception) {
        $failed++;
        $lines[] = sprintf('[FAIL] %02d. %s', $number, $case['name']);
        $lines[] = '       ' . $exception::class . ': ' . $exception->getMessage();
        $lines[] = '       ' . $exception->getFile() . ':' . $exception->getLine();
    }
}

resetSession();

while (ob_get_level() > 0) {
    ob_end_clean();
}

echo implode(PHP_EOL, $lines) . PHP_EOL . PHP_EOL;
echo sprintf('Hasil: %d lulus, %d gagal, total %d tes.', $passed, $failed, count($tests)) . PHP_EOL;

exit($failed > 0 ? 1 : 0);
