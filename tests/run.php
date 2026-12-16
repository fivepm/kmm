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
use App\Models\LoginAttempt;
use App\Services\Access;
use App\Services\AccessDeniedException as AccessDenied;
use App\Services\AuditLog;
use App\Services\Auth;
use App\Services\Scope;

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

// ============================================================================
// Tes
// ============================================================================

test('Migrasi: 24 tabel dibuat sesuai skema dan seluruh migrasi tercatat', function (): void {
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
        'notulensi_lampiran',
        'passkeys',
        'peserta',
        'peserta_foto_request',
        'presensi',
        'settings',
        'shodaqoh_kas',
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
    assertSame(24, $applied);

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
                '/dashboard', '/kelompok', '/peserta', '/kategori-usia', '/event/rutin', '/event/besar',
                '/presensi', '/izin', '/profil', '/passkey',
            ],
            'pembina_kelompok' => [
                '/dashboard', '/kelompok', '/peserta', '/kategori-usia', '/event/rutin', '/event/besar',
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
                '/dashboard', '/kelompok', '/peserta', '/kategori-usia', '/event/rutin', '/event/besar',
                '/presensi', '/izin', '/profil', '/passkey',
            ],
            'divisi_presensi' => [
                '/dashboard', '/event/rutin', '/event/besar', '/presensi', '/izin', '/profil', '/passkey',
            ],
            'ketua_kelompok' => [
                '/dashboard', '/kelompok', '/peserta', '/kategori-usia', '/event/rutin', '/event/besar',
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
            '/beranda', '/event', '/izin', '/tabungan', '/shodaqoh',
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
