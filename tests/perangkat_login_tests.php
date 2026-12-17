<?php

declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Models\PerangkatLogin;
use App\Services\AkunService;
use App\Services\Auth;
use App\Services\AuthService;
use App\Services\PerangkatLoginService;
use App\Services\PesertaService;

test('Ingat Perangkat: login menerbitkan cookie, sesi kosong dipulihkan, dan validator dirotasi', function (): void {
    withTransaction(function (): void {
        $cookieName = PerangkatLoginService::cookieName();
        unset($_COOKIE[$cookieName]);

        $user = createUserFixture('bendahara_desa', null, '123456');
        $authService = new AuthService();

        // Login user QR + PIN
        $qrRes = $authService->submitQr($user['token'], new Request('POST', '/auth/qr', [], [], ['REMOTE_ADDR' => '127.0.0.1']));
        assertTrue($qrRes['ok']);
        $pinRes = $authService->submitPin('123456', new Request('POST', '/auth/pin', [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Linux; Android 14) Chrome/120.0.0.0 Mobile',
        ]));
        assertTrue($pinRes['ok']);

        $issuedCookie = $_COOKIE[$cookieName] ?? '';
        assertTrue($issuedCookie !== '', 'Cookie ingat perangkat harus diterbitkan saat login berhasil');
        [$selector, $validator1] = explode('.', $issuedCookie, 2);

        $row = PerangkatLogin::findBySelector($selector);
        assertTrue($row !== null, 'Baris perangkat_login harus tersimpan');
        assertSame('user', $row['owner_type']);
        assertSame((int) $user['id'], (int) $row['owner_id']);
        assertSame(hash('sha256', $validator1), $row['validator_hash']);

        // Simulasikan sesi PHP habis, hanya cookie yang tersisa
        Session::clear();
        Auth::resetCache();

        $principal = Auth::principal();
        assertTrue($principal !== null, 'Sesi harus pulih otomatis dari cookie valid');
        assertSame((int) $user['id'], (int) $principal['id']);
        assertTrue(Auth::viaRemember(), 'Sesi hasil pemulihan harus ditandai viaRemember');
        assertTrue(Auth::needsPinReverification(), 'Aksi sensitif harus meminta PIN ulang untuk sesi viaRemember');

        // Pastikan validator dirotasi
        $rotatedCookie = $_COOKIE[$cookieName] ?? '';
        assertTrue($rotatedCookie !== $issuedCookie, 'Cookie validator harus dirotasi');
        [$selector2, $validator2] = explode('.', $rotatedCookie, 2);
        assertSame($selector, $selector2);
        $rowAfter = PerangkatLogin::findBySelector($selector);
        assertSame(hash('sha256', $validator2), $rowAfter['validator_hash']);
        assertSame(hash('sha256', $validator1), $rowAfter['prev_validator_hash']);

        // Login peserta juga menerbitkan token dengan masa berlaku peserta (90 hari)
        Session::clear();
        Auth::resetCache();
        unset($_COOKIE[$cookieName]);
        $kelompokId = createKelompokFixture('Kelompok Perangkat');
        $peserta = createPesertaFixture($kelompokId, (int) $user['id']);
        $pRes = $authService->submitQr($peserta['token'], new Request('POST', '/auth/qr', [], [], ['REMOTE_ADDR' => '127.0.0.1']));
        assertTrue($pRes['ok']);
        $pCookie = $_COOKIE[$cookieName] ?? '';
        assertTrue($pCookie !== '', 'Peserta juga mendapat cookie ingat perangkat');
        [$pSel] = explode('.', $pCookie, 2);
        $pRow = PerangkatLogin::findBySelector($pSel);
        assertSame('peserta', $pRow['owner_type']);
        $diffDays = (int) round((strtotime((string) $pRow['absolute_expires_at']) - strtotime((string) $pRow['created_at'])) / 86400);
        assertSame(90, $diffDays);

        unset($_COOKIE[$cookieName]);
    });
});

test('Ingat Perangkat: token kedaluwarsa, dicabut, dan akun nonaktif ditolak', function (): void {
    withTransaction(function (): void {
        $cookieName = PerangkatLoginService::cookieName();
        $user = createUserFixture('sekretaris_desa', null, '123456');
        $authService = new AuthService();

        $authService->submitQr($user['token'], new Request('POST', '/auth/qr'));
        $authService->submitPin('123456', new Request('POST', '/auth/pin'));
        $cookie = $_COOKIE[$cookieName] ?? '';
        [$selector] = explode('.', $cookie, 2);

        // 1. Kedaluwarsa
        pdo()->prepare('UPDATE perangkat_login SET expires_at = ? WHERE selector = ?')
            ->execute([date('Y-m-d H:i:s', time() - 60), $selector]);
        Session::clear();
        Auth::resetCache();
        $_COOKIE[$cookieName] = $cookie;
        assertTrue(Auth::principal() === null, 'Token kedaluwarsa harus ditolak');

        // 2. Batas mutlak kedaluwarsa
        pdo()->prepare('UPDATE perangkat_login SET expires_at = ?, absolute_expires_at = ? WHERE selector = ?')
            ->execute([date('Y-m-d H:i:s', time() + 86400), date('Y-m-d H:i:s', time() - 60), $selector]);
        Session::clear();
        Auth::resetCache();
        $_COOKIE[$cookieName] = $cookie;
        assertTrue(Auth::principal() === null, 'Token melewati absolute_expires_at harus ditolak');

        // 3. Dicabut
        pdo()->prepare('UPDATE perangkat_login SET expires_at = ?, absolute_expires_at = ?, revoked_at = ? WHERE selector = ?')
            ->execute([date('Y-m-d H:i:s', time() + 86400), date('Y-m-d H:i:s', time() + 86400), date('Y-m-d H:i:s'), $selector]);
        Session::clear();
        Auth::resetCache();
        $_COOKIE[$cookieName] = $cookie;
        assertTrue(Auth::principal() === null, 'Token yang dicabut harus ditolak');

        // 4. Akun nonaktif
        pdo()->prepare('UPDATE perangkat_login SET revoked_at = NULL WHERE selector = ?')->execute([$selector]);
        pdo()->prepare('UPDATE users SET aktif = 0 WHERE id = ?')->execute([$user['id']]);
        Session::clear();
        Auth::resetCache();
        $_COOKIE[$cookieName] = $cookie;
        assertTrue(Auth::principal() === null, 'Token milik akun nonaktif harus ditolak');

        unset($_COOKIE[$cookieName]);
    });
});

test('Ingat Perangkat: toleransi 60 detik untuk validator lama dan pencabutan massal saat reuse di luar toleransi', function (): void {
    withTransaction(function (): void {
        $cookieName = PerangkatLoginService::cookieName();
        $user = createUserFixture('ketua_desa', null, '123456');
        $authService = new AuthService();

        $authService->submitQr($user['token'], new Request('POST', '/auth/qr'));
        $authService->submitPin('123456', new Request('POST', '/auth/pin'));
        $cookie1 = $_COOKIE[$cookieName] ?? '';
        [$selector] = explode('.', $cookie1, 2);

        // Permintaan pertama merotasi ke cookie2
        Session::clear();
        Auth::resetCache();
        $_COOKIE[$cookieName] = $cookie1;
        assertTrue(Auth::principal() !== null);
        $cookie2 = $_COOKIE[$cookieName] ?? '';
        assertTrue($cookie2 !== $cookie1);

        // Permintaan paralel dengan cookie1 dalam <= 60 detik tetap diizinkan dan TIDAK mencabut perangkat
        Session::clear();
        Auth::resetCache();
        $_COOKIE[$cookieName] = $cookie1;
        assertTrue(Auth::principal() !== null, 'Validator sebelumnya dalam 60 detik harus ditoleransi');
        $rowGrace = PerangkatLogin::findBySelector($selector);
        assertTrue($rowGrace['revoked_at'] === null, 'Toleransi 60 detik tidak boleh mencabut perangkat');

        // Pemakaian ulang cookie1 di luar 60 detik memicu pencabutan seluruh perangkat & tercatat di audit_logs
        pdo()->prepare('UPDATE perangkat_login SET rotated_at = ? WHERE selector = ?')
            ->execute([date('Y-m-d H:i:s', time() - 120), $selector]);
        Session::clear();
        Auth::resetCache();
        $_COOKIE[$cookieName] = $cookie1;
        assertTrue(Auth::principal() === null, 'Reuse validator lama > 60 detik harus ditolak');

        $rowRevoked = PerangkatLogin::findBySelector($selector);
        assertTrue($rowRevoked['revoked_at'] !== null, 'Seluruh perangkat harus dicabut saat reuse terdeteksi');

        $reuseLog = pdo()->prepare("SELECT COUNT(*) FROM audit_logs WHERE actor_type = 'user' AND actor_id = ? AND aksi = 'perangkat.reuse_detected'");
        $reuseLog->execute([$user['id']]);
        assertSame(1, (int) $reuseLog->fetchColumn(), 'Kejadian reuse harus dicatat di audit_logs');

        unset($_COOKIE[$cookieName]);
    });
});

test('Ingat Perangkat: pencabutan otomatis saat logout, reset PIN, regenerasi QR, dan nonaktif', function (): void {
    withTransaction(function (): void {
        $cookieName = PerangkatLoginService::cookieName();
        $ketua = createUserFixture('ketua_desa', null, '123456');
        $target = createUserFixture('bendahara_desa', null, '123456');
        $authService = new AuthService();
        $akunService = new AkunService();

        // Buat 2 sesi perangkat untuk target
        $authService->submitQr($target['token'], new Request('POST', '/auth/qr'));
        $authService->submitPin('123456', new Request('POST', '/auth/pin'));
        $c1 = $_COOKIE[$cookieName] ?? '';
        Session::clear();
        Auth::resetCache();
        unset($_COOKIE[$cookieName]);

        $authService->submitQr($target['token'], new Request('POST', '/auth/qr'));
        $authService->submitPin('123456', new Request('POST', '/auth/pin'));
        $c2 = $_COOKIE[$cookieName] ?? '';
        [$sel1] = explode('.', $c1, 2);
        [$sel2] = explode('.', $c2, 2);

        // Logout hanya mencabut perangkat saat ini (c2), c1 tetap aktif
        $authService->logout(new Request('POST', '/auth/logout', [], [], [], '', '127.0.0.1', '', [$cookieName => $c2]));
        assertTrue(PerangkatLogin::findBySelector($sel2)['revoked_at'] !== null, 'Logout harus mencabut perangkat saat ini');
        assertTrue(PerangkatLogin::findBySelector($sel1)['revoked_at'] === null, 'Logout tidak boleh mencabut perangkat lain');

        // Reset PIN mencabut seluruh perangkat target
        $ketuaPrincipal = Auth::fromUserRow(pdo()->query('SELECT * FROM users WHERE id = ' . $ketua['id'])->fetch());
        $akunService->resetPin((int) $target['id'], $ketuaPrincipal, new Request('POST', '/akun/' . $target['id'] . '/reset-pin'));
        assertTrue(PerangkatLogin::findBySelector($sel1)['revoked_at'] !== null, 'Reset PIN harus mencabut semua perangkat');

        // Terbitkan lagi lalu uji regenerasi QR & penonaktifan
        Session::clear();
        Auth::resetCache();
        $svcPerangkat = new PerangkatLoginService();
        $svcPerangkat->terbitkan('user', (int) $target['id'], new Request('POST', '/auth/pin'));
        [$sel3] = explode('.', $_COOKIE[$cookieName], 2);
        $akunService->regenerasiQr((int) $target['id'], $ketuaPrincipal, new Request('POST', '/akun/' . $target['id'] . '/qr'));
        assertTrue(PerangkatLogin::findBySelector($sel3)['revoked_at'] !== null, 'Regenerasi QR user harus mencabut semua perangkat');

        $svcPerangkat->terbitkan('user', (int) $target['id'], new Request('POST', '/auth/pin'));
        [$sel4] = explode('.', $_COOKIE[$cookieName], 2);
        $akunService->aturAktif((int) $target['id'], false, $ketuaPrincipal, new Request('POST', '/akun/' . $target['id'] . '/aktif'));
        assertTrue(PerangkatLogin::findBySelector($sel4)['revoked_at'] !== null, 'Penonaktifan user harus mencabut semua perangkat');

        // Peserta: regenerasi QR & penonaktifan mencabut perangkat
        $kelompokId = createKelompokFixture('Kelompok Cabut Peserta');
        $peserta = createPesertaFixture($kelompokId, (int) $ketua['id']);
        $svcPerangkat->terbitkan('peserta', (int) $peserta['id'], new Request('POST', '/auth/qr'));
        [$pSel1] = explode('.', $_COOKIE[$cookieName], 2);
        $pesertaService = new PesertaService();
        $pesertaService->regenerasiQr((int) $peserta['id'], $ketuaPrincipal, new Request('POST', '/peserta/' . $peserta['id'] . '/qr'));
        assertTrue(PerangkatLogin::findBySelector($pSel1)['revoked_at'] !== null, 'Regenerasi QR peserta harus mencabut semua perangkat');

        $svcPerangkat->terbitkan('peserta', (int) $peserta['id'], new Request('POST', '/auth/qr'));
        [$pSel2] = explode('.', $_COOKIE[$cookieName], 2);
        $pesertaService->aturAktif((int) $peserta['id'], false, $ketuaPrincipal, new Request('POST', '/peserta/' . $peserta['id'] . '/aktif'));
        assertTrue(PerangkatLogin::findBySelector($pSel2)['revoked_at'] !== null, 'Penonaktifan peserta harus mencabut semua perangkat');

        unset($_COOKIE[$cookieName]);
    });
});

test('Ingat Perangkat: anti-IDOR pada halaman Perangkat Saya dan token tidak muncul di audit_logs', function (): void {
    withTransaction(function (): void {
        $cookieName = PerangkatLoginService::cookieName();
        $u1 = createUserFixture('sekretaris_desa', null, '123456');
        $u2 = createUserFixture('bendahara_desa', null, '123456');

        $svc = new PerangkatLoginService();
        $svc->terbitkan('user', (int) $u1['id'], new Request('POST', '/auth/pin'));
        $cookieU1 = $_COOKIE[$cookieName] ?? '';
        [$selU1, $valU1] = explode('.', $cookieU1, 2);
        $rowU1 = PerangkatLogin::findBySelector($selU1);

        // Login sebagai u2 dan coba cabut perangkat milik u1
        $u2Row = pdo()->query('SELECT * FROM users WHERE id = ' . $u2['id'])->fetch();
        Auth::start(Auth::fromUserRow($u2Row), true);

        $router = new Router();
        (require dirname(__DIR__) . '/config/routes.php')($router);
        $res = $router->dispatch(new Request(
            'POST',
            '/perangkat/' . $rowU1['id'] . '/cabut',
            [],
            ['_token' => Csrf::token()],
            ['Accept' => 'application/json']
        ));
        assertSame(403, $res->status(), 'Pengguna lain tidak boleh mencabut perangkat milik pengguna lain');
        assertTrue(PerangkatLogin::findBySelector($selU1)['revoked_at'] === null, 'Perangkat u1 tetap aktif');

        // Pastikan selector maupun validator mentah tidak pernah tercatat di audit_logs
        $logs = pdo()->query('SELECT data_lama, data_baru, keterangan FROM audit_logs ORDER BY id DESC LIMIT 20')->fetchAll();
        foreach ($logs as $log) {
            $blob = (string) ($log['data_lama'] ?? '') . (string) ($log['data_baru'] ?? '') . (string) ($log['keterangan'] ?? '');
            assertFalse(str_contains($blob, $selU1), 'Selector tidak boleh muncul di audit_logs');
            assertFalse(str_contains($blob, $valU1), 'Validator mentah tidak boleh muncul di audit_logs');
        }

        unset($_COOKIE[$cookieName]);
    });
});

test('Ingat Perangkat: verifikasi PIN ulang wajib untuk aksi sensitif saat sesi berasal dari ingat perangkat', function (): void {
    withTransaction(function (): void {
        $cookieName = PerangkatLoginService::cookieName();
        $ketua = createUserFixture('ketua_desa', null, '123456');
        $target = createUserFixture('sekretaris_desa', null, '123456');

        $authService = new AuthService();
        $authService->submitQr($ketua['token'], new Request('POST', '/auth/qr'));
        $authService->submitPin('123456', new Request('POST', '/auth/pin'));
        $cookie = $_COOKIE[$cookieName] ?? '';

        // Pulihkan sesi dari ingat perangkat
        Session::clear();
        Auth::resetCache();
        $_COOKIE[$cookieName] = $cookie;
        assertTrue(Auth::principal() !== null);
        assertTrue(Auth::needsPinReverification());

        $router = new Router();
        (require dirname(__DIR__) . '/config/routes.php')($router);

        // Aksi sensitif (reset PIN) harus ditolak dengan pin_required sebelum verifikasi PIN ulang
        $blocked = $router->dispatch(new Request(
            'POST',
            '/akun/' . $target['id'] . '/reset-pin',
            [],
            ['_token' => Csrf::token()],
            ['Accept' => 'application/json']
        ));
        assertSame(403, $blocked->status());
        $blockedBody = json_decode($blocked->body(), true);
        assertSame('pin_required', $blockedBody['code'] ?? null);

        // Verifikasi PIN ulang lewat endpoint /auth/verifikasi-pin
        $verifyRes = $router->dispatch(new Request(
            'POST',
            '/auth/verifikasi-pin',
            [],
            ['_token' => Csrf::token(), 'pin' => '123456'],
            ['Accept' => 'application/json']
        ));
        assertSame(200, $verifyRes->status());
        assertFalse(Auth::needsPinReverification(), 'Setelah verifikasi PIN ulang, needsPinReverification harus false');

        // Aksi sensitif kini diizinkan
        $allowed = $router->dispatch(new Request(
            'POST',
            '/akun/' . $target['id'] . '/reset-pin',
            [],
            ['_token' => Csrf::token()],
            ['Accept' => 'application/json']
        ));
        assertSame(302, $allowed->status(), 'Setelah verifikasi PIN, aksi sensitif harus berhasil dijalankan');

        // Simulasikan > 15 menit berlalu -> wajib verifikasi PIN ulang lagi
        Session::put('_pin_verified_at', time() - 901);
        assertTrue(Auth::needsPinReverification(), 'Setelah 15 menit, aksi sensitif wajib minta PIN lagi');

        unset($_COOKIE[$cookieName]);
    });
});
