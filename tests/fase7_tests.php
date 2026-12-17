<?php

declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Models\Setting;
use App\Models\WaOutbox;
use App\Models\WaTemplate;
use App\Services\ValidasiException;
use App\Services\Wa\LogWaGateway;
use App\Services\Wa\SyncraftGateway;
use App\Services\Wa\WaGatewayFactory;
use App\Services\Wa\WaSendResult;
use App\Services\WaKirimService;
use App\Services\WaPengingatService;
use App\Services\WaQueue;
use App\Services\WaTemplateService;

$tests[] = [
    'name' => 'Fase 7.1: WaGatewayFactory bawaan memakai LogWaGateway dan menulis log tanpa token',
    'fn' => static function (): void {
        $tmpLog = sys_get_temp_dir() . '/kmm_wa_test_' . bin2hex(random_bytes(4)) . '.log';
        $gw = new LogWaGateway($tmpLog);
        assertSame('log', $gw->name());
        $res = $gw->send('081234567890', 'Halo tes pesan rahasia');
        assertTrue($res->sukses);
        assertTrue(str_starts_with((string) $res->providerMessageId, 'log-'));
        assertTrue(is_file($tmpLog));
        $content = (string) file_get_contents($tmpLog);
        assertTrue(str_contains($content, '6281234567890'));
        assertTrue(!str_contains($content, 'rahasia'), 'LogWaGateway tidak boleh mencatat isi pesan.');
        @unlink($tmpLog);

        $defaultGw = WaGatewayFactory::make('');
        assertSame('log', $defaultGw->name());
    },
];

$tests[] = [
    'name' => 'Fase 7.1: SyncraftGateway memetakan 200, 400, 401/403/404, 429 Retry-After, 5xx, timeout, dan JSON rusak tanpa jaringan',
    'fn' => static function (): void {
        $secretToken = 'sc_secret_token_xyz_999';
        $capturedRequest = null;

        $makeGw = static function (array $mockResponse) use ($secretToken, &$capturedRequest): SyncraftGateway {
            return new SyncraftGateway(
                'https://api.getsyncraft.com/v1',
                $secretToken,
                static function (string $url, array $headers, string $body, int $ct, int $t) use ($mockResponse, &$capturedRequest): array {
                    $capturedRequest = compact('url', 'headers', 'body', 'ct', 't');
                    return $mockResponse;
                }
            );
        };

        // 200 dengan message_id
        $res200 = $makeGw(['status' => 200, 'headers' => [], 'body' => '{"data":{"id":"msg_123"}}', 'error' => null])
            ->send('0812-3456-7890', 'Tes');
        assertTrue($res200->sukses);
        assertSame('msg_123', $res200->providerMessageId);
        assertSame('https://api.getsyncraft.com/v1/send/text', $capturedRequest['url']);
        assertTrue(in_array('X-API-Key: ' . $secretToken, $capturedRequest['headers'], true));
        $decodedBody = json_decode((string) $capturedRequest['body'], true);
        assertSame('6281234567890', $decodedBody['phone_number'] ?? null);

        // 200 dengan JSON rusak -> tetap sukses, providerMessageId null
        $res200BadJson = $makeGw(['status' => 200, 'headers' => [], 'body' => '{invalid', 'error' => null])
            ->send('6281234567890', 'Tes');
        assertTrue($res200BadJson->sukses);
        assertSame(null, $res200BadJson->providerMessageId);

        // 400 -> permanen, potongan maks 200 char, token teredaksi
        $longErr = str_repeat('x', 250) . ' ' . $secretToken;
        $res400 = $makeGw(['status' => 400, 'headers' => [], 'body' => $longErr, 'error' => null])
            ->send('081234567890', 'Tes');
        assertTrue(!$res400->sukses);
        assertTrue(!$res400->retryable);
        assertTrue(!$res400->configError);
        assertSame(400, $res400->httpStatus);
        assertTrue(!str_contains((string) $res400->error, $secretToken));

        // 401, 403, 404 -> configError = true
        foreach ([401, 403, 404] as $code) {
            $resCfg = $makeGw(['status' => $code, 'headers' => [], 'body' => 'unauthorized', 'error' => null])
                ->send('081234567890', 'Tes');
            assertTrue(!$resCfg->sukses);
            assertTrue($resCfg->configError);
            assertSame($code, $resCfg->httpStatus);
        }

        // 429 dengan Retry-After
        $res429 = $makeGw(['status' => 429, 'headers' => ['Retry-After' => '45'], 'body' => '', 'error' => null])
            ->send('081234567890', 'Tes');
        assertTrue(!$res429->sukses);
        assertTrue($res429->retryable);
        assertTrue(!$res429->configError);
        assertSame(45, $res429->retryAfterSeconds);

        // 503 -> retryable
        $res503 = $makeGw(['status' => 503, 'headers' => [], 'body' => '', 'error' => null])
            ->send('081234567890', 'Tes');
        assertTrue(!$res503->sukses);
        assertTrue($res503->retryable);

        // Timeout / jaringan -> retryable
        $resNet = $makeGw(['status' => 0, 'headers' => [], 'body' => '', 'error' => 'Operation timed out'])
            ->send('081234567890', 'Tes');
        assertTrue(!$resNet->sukses);
        assertTrue($resNet->retryable);
        assertSame(0, $resNet->httpStatus);
    },
];

$tests[] = [
    'name' => 'Fase 7.2: WaQueue::tambah menghormati saklar, normalisasi nomor, anti-duplikat UNIQUE, dan rollback transaksi',
    'fn' => static function (): void {
        $pdo = Database::pdo();
        $pdo->beginTransaction();

        try {
            $now = '2026-12-17 10:00:00';
            $pdo->prepare(
                "INSERT INTO wa_template (jenis, nama, deskripsi, penerima, isi, aktif, hari_sebelum, created_at, updated_at)
                 VALUES ('izin.disetujui', 'Izin Disetujui', 'Test', 'peserta', 'Halo', 1, NULL, ?, ?)
                 ON DUPLICATE KEY UPDATE aktif = 1"
            )->execute([$now, $now]);

            // Saklar global nonaktif -> tidak antre
            Setting::simpan('wa_aktif', '0', null);
            $idOff = WaQueue::tambah('izin.disetujui', 'peserta', 1, '081234567890', 'Pesan 1', 'izin', 101);
            assertSame(null, $idOff);

            // Aktifkan global, nonaktifkan template -> tidak antre
            Setting::simpan('wa_aktif', '1', null);
            $pdo->exec("UPDATE wa_template SET aktif = 0 WHERE jenis = 'izin.disetujui'");
            $idTplOff = WaQueue::tambah('izin.disetujui', 'peserta', 1, '081234567890', 'Pesan 1', 'izin', 101);
            assertSame(null, $idTplOff);

            // Aktifkan template, nomor kosong / tidak valid -> dilewati diam-diam
            $pdo->exec("UPDATE wa_template SET aktif = 1 WHERE jenis = 'izin.disetujui'");
            assertSame(null, WaQueue::tambah('izin.disetujui', 'peserta', 1, '', 'Pesan 1', 'izin', 101));
            assertSame(null, WaQueue::tambah('izin.disetujui', 'peserta', 1, 'abc-invalid', 'Pesan 1', 'izin', 101));

            // Berhasil antre + duplikat kejadian yang sama ditangani tenang
            $id1 = WaQueue::tambah('izin.disetujui', 'peserta', 1, '0812-3456-7890', 'Pesan 1', 'izin', 101);
            assertTrue(is_int($id1) && $id1 > 0);
            $idDup = WaQueue::tambah('izin.disetujui', 'peserta', 1, '081234567890', 'Pesan 1', 'izin', 101);
            assertSame(null, $idDup);

            $row = WaOutbox::findById($id1);
            assertSame('6281234567890', $row['tujuan'] ?? null);
            assertSame('antri', $row['status'] ?? null);
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    },
];

$tests[] = [
    'name' => 'Fase 7.2: WaKirimService retry maks 3x, permanen 400, stop 401 tanpa ubah percobaan, klaim atomik, dan pulihkan macet',
    'fn' => static function (): void {
        $pdo = Database::pdo();
        $pdo->beginTransaction();

        try {
            $now = new DateTimeImmutable('2026-12-17 10:00:00', new DateTimeZone('Asia/Jakarta'));
            $nowStr = $now->format('Y-m-d H:i:s');
            $stuckStr = $now->modify('-10 minutes')->format('Y-m-d H:i:s');

            // 1. Baris macet di 'diproses' > 5 menit harus pulih
            $stuckId = (int) WaOutbox::insert([
                'jenis' => 'foto.disetujui',
                'penerima_tipe' => 'peserta',
                'penerima_id' => 1,
                'tujuan' => '628111111111',
                'pesan' => 'Stuck test',
                'entitas' => 'foto_req',
                'entitas_id' => 1,
                'status' => 'diproses',
                'percobaan' => 0,
                'jadwal_kirim' => $stuckStr,
                'created_at' => $stuckStr,
                'updated_at' => $stuckStr,
            ]);

            $tmpErrLog = sys_get_temp_dir() . '/kmm_wa_err_' . bin2hex(random_bytes(4)) . '.log';
            $svc = new WaKirimService($tmpErrLog);

            // Gateway sukses
            $okGw = new class implements \App\Services\Wa\WaGateway {
                public function name(): string { return 'mock-ok'; }
                public function send(string $nomor, string $pesan): WaSendResult {
                    return WaSendResult::ok('prov-1', 200);
                }
            };

            $res1 = $svc->prosesBatch($okGw, 10, 0, 0, 48, $now);
            assertSame(1, $res1['dipulihkan']);
            assertSame(1, $res1['terkirim']);
            assertSame('terkirim', WaOutbox::findById($stuckId)['status'] ?? null);

            // 2. Galat sementara (429) -> 3 kali gagal -> status 'gagal'
            $retryId = (int) WaOutbox::insert([
                'jenis' => 'foto.disetujui',
                'penerima_tipe' => 'peserta',
                'penerima_id' => 2,
                'tujuan' => '628222222222',
                'pesan' => 'Retry test',
                'entitas' => 'foto_req',
                'entitas_id' => 2,
                'status' => 'antri',
                'percobaan' => 0,
                'jadwal_kirim' => $nowStr,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ]);

            $retryGw = new class implements \App\Services\Wa\WaGateway {
                public function name(): string { return 'mock-429'; }
                public function send(string $nomor, string $pesan): WaSendResult {
                    return WaSendResult::temporaryFailure('HTTP 429 rate limit', 429, 30);
                }
            };

            $svc->prosesBatch($retryGw, 10, 0, 0, 48, $now);
            $r1 = WaOutbox::findById($retryId);
            assertSame('antri', $r1['status']);
            assertSame(1, (int) $r1['percobaan']);

            $svc->prosesBatch($retryGw, 10, 0, 0, 48, $now->modify('+2 minutes'));
            $r2 = WaOutbox::findById($retryId);
            assertSame('antri', $r2['status']);
            assertSame(2, (int) $r2['percobaan']);

            $svc->prosesBatch($retryGw, 10, 0, 0, 48, $now->modify('+10 minutes'));
            $r3 = WaOutbox::findById($retryId);
            assertSame('gagal', $r3['status']);
            assertSame(3, (int) $r3['percobaan']);

            // 3. Galat permanen 400 -> langsung gagal pada percobaan ke-1
            $permId = (int) WaOutbox::insert([
                'jenis' => 'foto.disetujui',
                'penerima_tipe' => 'peserta',
                'penerima_id' => 3,
                'tujuan' => '628333333333',
                'pesan' => 'Perm test',
                'entitas' => 'foto_req',
                'entitas_id' => 3,
                'status' => 'antri',
                'percobaan' => 0,
                'jadwal_kirim' => $nowStr,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ]);

            $permGw = new class implements \App\Services\Wa\WaGateway {
                public function name(): string { return 'mock-400'; }
                public function send(string $nomor, string $pesan): WaSendResult {
                    return WaSendResult::permanentFailure('HTTP 400 invalid payload', 400);
                }
            };

            $svc->prosesBatch($permGw, 10, 0, 0, 48, $now);
            $rp = WaOutbox::findById($permId);
            assertSame('gagal', $rp['status']);
            assertSame(1, (int) $rp['percobaan']);

            // 4. Galat konfigurasi 401 -> hentikan batch, tetap 'antri', percobaan tetap 0
            $cfgId1 = (int) WaOutbox::insert([
                'jenis' => 'foto.disetujui',
                'penerima_tipe' => 'peserta',
                'penerima_id' => 4,
                'tujuan' => '628444444444',
                'pesan' => 'Cfg 1',
                'entitas' => 'foto_req',
                'entitas_id' => 4,
                'status' => 'antri',
                'percobaan' => 0,
                'jadwal_kirim' => $nowStr,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ]);
            $cfgId2 = (int) WaOutbox::insert([
                'jenis' => 'foto.disetujui',
                'penerima_tipe' => 'peserta',
                'penerima_id' => 5,
                'tujuan' => '628555555555',
                'pesan' => 'Cfg 2',
                'entitas' => 'foto_req',
                'entitas_id' => 5,
                'status' => 'antri',
                'percobaan' => 0,
                'jadwal_kirim' => $nowStr,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ]);

            $cfgGw = new class implements \App\Services\Wa\WaGateway {
                public int $calls = 0;
                public function name(): string { return 'mock-401'; }
                public function send(string $nomor, string $pesan): WaSendResult {
                    $this->calls++;
                    return WaSendResult::configurationFailure('HTTP 401: API key tidak valid', 401);
                }
            };

            $resCfg = $svc->prosesBatch($cfgGw, 10, 0, 0, 48, $now);
            assertTrue($resCfg['dihentikan_konfigurasi']);
            assertSame(1, $cfgGw->calls);
            assertSame('antri', WaOutbox::findById($cfgId1)['status']);
            assertSame(0, (int) WaOutbox::findById($cfgId1)['percobaan']);
            assertSame('antri', WaOutbox::findById($cfgId2)['status']);
            assertTrue(str_contains((string) Setting::get('wa_config_error'), '401'));

            // 5. Klaim atomik: klaim kedua pada jadwal sama mendapat 0 baris
            $claimed1 = WaOutbox::claimBatch(10, $nowStr);
            assertTrue(count($claimed1) >= 2);
            $claimed2 = WaOutbox::claimBatch(10, $nowStr);
            assertSame(0, count($claimed2));

            @unlink($tmpErrLog);
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    },
];

$tests[] = [
    'name' => 'Fase 7.3: WaTemplateSeeder idempoten, presensi.alpa nonaktif bawaan, render format Indonesia, dan tolak placeholder ilegal',
    'fn' => static function (): void {
        $pdo = Database::pdo();
        $pdo->beginTransaction();

        try {
            $svc = new WaTemplateService();
            $svc->ensureDefaults();
            $all = WaTemplate::all();
            assertSame(8, count($all));

            $alpa = WaTemplate::findByJenis('presensi.alpa');
            assertSame(0, (int) ($alpa['aktif'] ?? -1));
            assertSame('ayah,ibu', $alpa['penerima'] ?? null);

            $ketua = $pdo->query("SELECT id FROM users WHERE role = 'ketua_desa' LIMIT 1")->fetch();
            $principal = ['id' => (int) $ketua['id'], 'role' => 'ketua_desa'];
            $req = new Request('POST', '/wa/template/izin.disetujui', [], [], [], '');

            // Ubah template izin.disetujui dengan placeholder sah
            $svc->update('izin.disetujui', [
                'isi' => 'Halo {nama_peserta}, izin {nama_event} ({tanggal_event}) OK - {nama_web}',
                'penerima' => ['peserta'],
                'aktif' => '1',
            ], $principal, $req);

            // Jalankan ensureDefaults lagi -> TIDAK boleh menimpa perubahan ketua
            $svc->ensureDefaults();
            $updated = WaTemplate::findByJenis('izin.disetujui');
            assertSame('Halo {nama_peserta}, izin {nama_event} ({tanggal_event}) OK - {nama_web}', $updated['isi']);

            // Tolak placeholder tidak sah
            $caughtInvalidPh = false;
            try {
                $svc->update('foto.disetujui', [
                    'isi' => 'Halo {nama_peserta}, PIN Anda {pin}',
                    'penerima' => ['peserta'],
                    'aktif' => '1',
                ], $principal, $req);
            } catch (ValidasiException) {
                $caughtInvalidPh = true;
            }
            assertTrue($caughtInvalidPh, 'Placeholder tidak sah harus ditolak.');

            // Tolak isi > 1000 karakter
            $caughtTooLong = false;
            try {
                $svc->update('foto.disetujui', [
                    'isi' => str_repeat('a', 1001),
                    'penerima' => ['peserta'],
                    'aktif' => '1',
                ], $principal, $req);
            } catch (ValidasiException) {
                $caughtTooLong = true;
            }
            assertTrue($caughtTooLong, 'Isi > 1000 karakter harus ditolak.');

            // Render format tanggal Indonesia, nominal, metode, tujuan_shodaqoh
            $renderedShodaqoh = WaTemplate::render('shodaqoh.dikonfirmasi', [
                'nama_peserta' => 'Budi',
                'nominal' => 50000,
                'metode' => 'qris',
                'tujuan_shodaqoh' => 'kas',
                'nama_web' => 'KMM Maju',
            ]);
            assertTrue(str_contains($renderedShodaqoh, 'Rp 50.000'));
            assertTrue(str_contains($renderedShodaqoh, 'QRIS'));
            assertTrue(str_contains($renderedShodaqoh, 'Kas KMM Desa'));

            $renderedIzin = WaTemplate::render('izin.disetujui', [
                'nama_peserta' => 'Budi',
                'nama_event' => 'Ngaji Rutin',
                'tanggal_event' => '2026-12-20 19:30:00',
                'nama_web' => 'KMM Maju',
            ]);
            assertTrue(str_contains($renderedIzin, '20 Desember 2026, 19:30 WIB'));

            // Reset ke default
            $svc->resetDefault('izin.disetujui', $principal, $req);
            $afterReset = WaTemplate::findByJenis('izin.disetujui');
            assertTrue(str_contains((string) $afterReset['isi'], "Assalamu'alaikum {nama_peserta}."));
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    },
];

$tests[] = [
    'name' => 'Fase 7.4: Menu & endpoint WhatsApp hanya untuk ketua_desa (403 untuk role lain) dan kirim ulang tanpa duplikat',
    'fn' => static function (): void {
        withTransaction(static function (): void {
            $pdo = Database::pdo();
            $desaId = seededDesaId();
            $ketuaId = seededKetuaId();
            $kelompokId = createKelompokFixture('Kelompok WA Uji');

            $rolesDenied = ['pembina_desa', 'pembina_kelompok', 'sekretaris_desa', 'bendahara_desa', 'divisi_administrasi', 'divisi_presensi', 'ketua_kelompok'];
            $routesGet = ['/wa/template', '/wa/riwayat', '/wa/pengaturan'];
            $routesPost = ['/wa/template/simpan', '/wa/template/reset', '/wa/riwayat/1/kirim-ulang', '/wa/pengaturan'];

            foreach ($rolesDenied as $role) {
                $userFix = createUserFixture($role, in_array($role, ['pembina_kelompok', 'ketua_kelompok'], true) ? $kelompokId : null);
                loginAsUser((int) $userFix['id']);
                $token = Csrf::token();
                foreach ($routesGet as $uri) {
                    $res = app()->handle(new Request('GET', $uri));
                    assertSame(403, $res->status(), "GET {$uri} harus 403 untuk {$role}");
                }
                foreach ($routesPost as $uri) {
                    $res = app()->handle(new Request('POST', $uri, [], ['_token' => $token]));
                    assertSame(403, $res->status(), "POST {$uri} harus 403 untuk {$role}");
                }
            }

            // Ketua desa: GET 200
            loginAsUser($ketuaId);
            $csrf = Csrf::token();
            foreach ($routesGet as $uri) {
                $res = app()->handle(new Request('GET', $uri));
                assertSame(200, $res->status(), "GET {$uri} harus 200 untuk ketua_desa");
            }

            // Ketua desa: toggle wa_aktif
            $resToggle = app()->handle(new Request('POST', '/wa/pengaturan', [], ['_token' => $csrf, 'wa_aktif' => '1']));
            assertSame(302, $resToggle->status());
            assertSame('1', Setting::get('wa_aktif'));

            // Kirim ulang pesan gagal tanpa membuat baris duplikat
            $now = date('Y-m-d H:i:s');
            $failedId = (int) WaOutbox::insert([
                'jenis' => 'foto.disetujui',
                'penerima_tipe' => 'peserta',
                'penerima_id' => 88,
                'tujuan' => '628888888888',
                'pesan' => 'Gagal tes',
                'entitas' => 'foto_req',
                'entitas_id' => 88,
                'status' => 'gagal',
                'percobaan' => 3,
                'jadwal_kirim' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $countBefore = (int) $pdo->query("SELECT COUNT(*) FROM wa_outbox WHERE entitas = 'foto_req' AND entitas_id = 88")->fetchColumn();
            $resRequeue = app()->handle(new Request('POST', '/wa/riwayat/' . $failedId . '/kirim-ulang', [], ['_token' => $csrf]));
            assertSame(302, $resRequeue->status());
            $countAfter = (int) $pdo->query("SELECT COUNT(*) FROM wa_outbox WHERE entitas = 'foto_req' AND entitas_id = 88")->fetchColumn();
            assertSame($countBefore, $countAfter);
            assertSame('antri', WaOutbox::findById($failedId)['status']);
            assertSame(0, (int) WaOutbox::findById($failedId)['percobaan']);
        });
    },
];

$tests[] = [
    'name' => 'Fase 7.5: Pemicu izin, shodaqoh, presensi.alpa (nonaktif bawaan & aktif ke ayah/ibu), dan pengingat harian idempoten',
    'fn' => static function (): void {
        withTransaction(static function (): void {
            $pdo = Database::pdo();
            $desaId = seededDesaId();
            $ketuaId = seededKetuaId();
            $kelompokId = createKelompokFixture('Kelompok Pemicu WA');
            $bendahara = createUserFixture('bendahara_desa', null);

            (new WaTemplateService())->ensureDefaults();
            Setting::simpan('wa_aktif', '1', $ketuaId);

            // Buat 2 peserta dengan no WA peserta + ayah + ibu
            $now = date('Y-m-d H:i:s');
            $insertPeserta = static function (string $nama, string $noWa, ?string $noAyah, ?string $noIbu) use ($pdo, $kelompokId, $ketuaId, $now): int {
                $hash = hash('sha256', uniqueToken('qr'));
                $pdo->prepare(
                    "INSERT INTO peserta (kelompok_id, nama, tempat_lahir, tanggal_lahir, jenis_kelamin, domisili, no_wa, nama_ayah, no_wa_ayah, nama_ibu, no_wa_ibu, foto_path, qr_token_hash, qr_version, aktif, created_by, created_at)
                     VALUES (?, ?, 'Solo', '2005-01-01', 'L', 'Desa', ?, 'Ayah', ?, 'Ibu', ?, 'peserta/dummy.jpg', ?, 1, 1, ?, ?)"
                )->execute([$kelompokId, $nama, $noWa, $noAyah, $noIbu, $hash, $ketuaId, $now]);
                return (int) $pdo->lastInsertId();
            };

            $p1 = $insertPeserta('Peserta Satu', '628121111111', '628122222222', '628123333333');
            $p2 = $insertPeserta('Peserta Dua', '628124444444', '628125555555', null);

            // 1. Pemicu shodaqoh kas langsung bendahara -> antre 1 pesan shodaqoh.dikonfirmasi
            $req = new Request('POST', '/shodaqoh');
            $shodaqohId = (new \App\Services\ShodaqohKasService())->inputLangsungBendahara([
                'peserta_id' => $p1,
                'nominal' => '50000',
                'metode' => 'tunai',
            ], $bendahara, $req);

            $stmtSh = $pdo->prepare("SELECT * FROM wa_outbox WHERE jenis = 'shodaqoh.dikonfirmasi' AND entitas = 'shodaqoh_kas' AND entitas_id = ?");
            $stmtSh->execute([$shodaqohId]);
            $rowsSh = $stmtSh->fetchAll();
            assertSame(1, count($rowsSh));
            assertTrue(str_contains((string) $rowsSh[0]['pesan'], 'Rp 50.000'));
            assertTrue(str_contains((string) $rowsSh[0]['pesan'], 'Kas KMM Desa'));

            // 2. Event besar + sesi selesai untuk uji presensi.alpa & pengingat
            $besok = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->modify('+1 day');
            $besokMulai = $besok->format('Y-m-d 19:00:00');
            $besokDeadline = $besok->format('Y-m-d 17:00:00');
            $kemarinMulai = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->modify('-2 hours')->format('Y-m-d H:i:s');
            $kemarinSelesai = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->modify('-1 hour')->format('Y-m-d H:i:s');

            $pdo->prepare(
                "INSERT INTO events (desa_id, jenis, judul, mulai_at, selesai_at, lokasi, target, status, deadline_form, nominal_shodaqoh_min, created_by, created_at)
                 VALUES (?, 'besar', 'Event Besok', ?, ?, 'Masjid', 'kelompok_tertentu', 'terbuka', ?, 10000, ?, ?)"
            )->execute([$desaId, $besokMulai, $besok->format('Y-m-d 21:00:00'), $besokDeadline, $ketuaId, $now]);
            $eventBesokId = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO event_kelompok (event_id, kelompok_id) VALUES (?, ?)')->execute([$eventBesokId, $kelompokId]);

            // Peserta p1 sudah mengisi form -> tidak boleh dapat form.pengingat_deadline
            $pdo->prepare(
                "INSERT INTO event_responses (event_id, peserta_id, kehadiran, jawaban_tambahan, status_konfirmasi, created_at)
                 VALUES (?, ?, 'hadir', '{}', 'belum', ?)"
            )->execute([$eventBesokId, $p1, $now]);

            $pengingatSvc = new WaPengingatService();
            $hasil1 = $pengingatSvc->prosesHarian();
            assertSame(2, $hasil1['event_antre']); // p1 dan p2
            assertSame(1, $hasil1['form_antre']);  // hanya p2 yang belum mengisi form

            // Jalankan ulang -> harus 0 (tidak duplikat)
            $hasil2 = $pengingatSvc->prosesHarian();
            assertSame(0, $hasil2['event_antre']);
            assertSame(0, $hasil2['form_antre']);

            // 3. Presensi alpa: nonaktif bawaan -> 0 pesan; saat diaktifkan -> kirim ke ayah & ibu (p1: 2, p2: 1 = 3)
            $pdo->prepare(
                "INSERT INTO events (desa_id, jenis, judul, mulai_at, selesai_at, lokasi, target, status, created_by, created_at)
                 VALUES (?, 'rutin', 'Event Lampau 1', ?, ?, 'Masjid', 'kelompok_tertentu', 'terbuka', ?, ?)"
            )->execute([$desaId, $kemarinMulai, $kemarinSelesai, $ketuaId, $now]);
            $ev1 = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO event_kelompok (event_id, kelompok_id) VALUES (?, ?)')->execute([$ev1, $kelompokId]);
            $pdo->prepare("INSERT INTO event_sesi (event_id, urutan, nama, mulai_at, selesai_at, created_at) VALUES (?, 1, 'Sesi 1', ?, ?, ?)")
                ->execute([$ev1, $kemarinMulai, $kemarinSelesai, $now]);
            $sesi1 = (int) $pdo->lastInsertId();

            (new \App\Services\PresensiTutupService())->prosesSesi($sesi1);
            $cntAlpaOff = (int) $pdo->query("SELECT COUNT(*) FROM wa_outbox WHERE jenis = 'presensi.alpa'")->fetchColumn();
            assertSame(0, $cntAlpaOff, 'presensi.alpa nonaktif bawaan tidak boleh mengirim pesan.');

            // Aktifkan presensi.alpa dan proses sesi lampau baru
            $pdo->exec("UPDATE wa_template SET aktif = 1 WHERE jenis = 'presensi.alpa'");
            $pdo->prepare(
                "INSERT INTO events (desa_id, jenis, judul, mulai_at, selesai_at, lokasi, target, status, created_by, created_at)
                 VALUES (?, 'rutin', 'Event Lampau 2', ?, ?, 'Masjid', 'kelompok_tertentu', 'terbuka', ?, ?)"
            )->execute([$desaId, $kemarinMulai, $kemarinSelesai, $ketuaId, $now]);
            $ev2 = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO event_kelompok (event_id, kelompok_id) VALUES (?, ?)')->execute([$ev2, $kelompokId]);
            $pdo->prepare("INSERT INTO event_sesi (event_id, urutan, nama, mulai_at, selesai_at, created_at) VALUES (?, 1, 'Sesi 1', ?, ?, ?)")
                ->execute([$ev2, $kemarinMulai, $kemarinSelesai, $now]);
            $sesi2 = (int) $pdo->lastInsertId();

            (new \App\Services\PresensiTutupService())->prosesSesi($sesi2);
            $cntAlpaOn = (int) $pdo->query("SELECT COUNT(*) FROM wa_outbox WHERE jenis = 'presensi.alpa' AND entitas_id = {$sesi2}")->fetchColumn();
            assertSame(3, $cntAlpaOn); // p1 (ayah + ibu) + p2 (ayah saja)
        });
    },
];
