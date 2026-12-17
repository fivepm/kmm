<?php

declare(strict_types=1);

use App\Core\Request;
use App\Models\Setting;
use App\Models\TabunganPengajuan;
use App\Models\TabunganTransaksi;
use App\Services\Auth;
use App\Services\TabunganPengajuanService;
use App\Services\TabunganService;
use App\Services\UploadBerkas;
use App\Services\ValidasiException;

test('Pengajuan Tabungan: validasi nominal, saldo tersedia, satu menunggu per jenis, QRIS & wajib bukti TF', function (): void {
    withTransaction(function (): void {
        $ketua = createUserFixture('ketua_desa');
        $bendahara = createUserFixture('bendahara_desa');
        $kelId = createKelompokFixture('TBP1');
        $p1 = createPesertaFixture($kelId, $ketua['id'], 'Peserta TBP 1');

        // Setor awal manual 100.000
        loginAsUser((int) $bendahara['id']);
        $tabSvc = new TabunganService();
        $tabSvc->catat([
            'peserta_id' => $p1['id'],
            'tanggal' => date('Y-m-d'),
            'jenis' => 'setor',
            'nominal' => '100000',
            'keterangan' => 'Saldo awal',
        ], Auth::principal(), new Request('POST', '/tabungan'));

        // Pastikan QRIS belum tersedia
        Setting::simpan('qris_path', null, (int) $ketua['id']);
        assertFalse(TabunganPengajuanService::isQrisTersedia(), 'QRIS seharusnya belum tersedia');

        loginAsPeserta((int) $p1['id']);
        $svc = new TabunganPengajuanService();

        // Halaman tabungan peserta menampilkan opsi QRIS disabled
        $pageRes = getHtml('/tabungan');
        assertSame(200, $pageRes->status());
        assertContains('Ajukan Setoran', $pageRes->body());
        assertContains('Ajukan Penarikan', $pageRes->body());
        assertContains('gambar QRIS belum diunggah', $pageRes->body());

        // Nominal <= 0 atau negatif ditolak
        assertThrows(ValidasiException::class, static fn () => $svc->ajukan([
            'jenis' => 'setor',
            'nominal' => '0',
            'metode' => 'tunai',
        ], Auth::principal(), new Request('POST', '/tabungan/ajukan')));

        assertThrows(ValidasiException::class, static fn () => $svc->ajukan([
            'jenis' => 'setor',
            'nominal' => '-5000',
            'metode' => 'tunai',
        ], Auth::principal(), new Request('POST', '/tabungan/ajukan')));

        // QRIS ditolak saat gambar belum diunggah
        assertThrows(ValidasiException::class, static fn () => $svc->ajukan([
            'jenis' => 'setor',
            'nominal' => '25000',
            'metode' => 'qris',
        ], Auth::principal(), new Request('POST', '/tabungan/ajukan')));

        // Penarikan melebihi saldo ditolak
        assertThrows(ValidasiException::class, static fn () => $svc->ajukan([
            'jenis' => 'tarik',
            'nominal' => '150000',
        ], Auth::principal(), new Request('POST', '/tabungan/ajukan')));

        // Ajukan penarikan 60.000 berhasil, saldo tersedia turun menjadi 40.000
        $tarikId = $svc->ajukan([
            'jenis' => 'tarik',
            'nominal' => '60000',
            'catatan' => 'Keperluan buku',
        ], Auth::principal(), new Request('POST', '/tabungan/ajukan'));
        assertSame(100000, TabunganTransaksi::saldoPeserta((int) $p1['id']));
        assertSame(40000, TabunganPengajuan::saldoTersedia((int) $p1['id']));

        // Tidak boleh dua pengajuan penarikan menunggu
        assertThrows(ValidasiException::class, static fn () => $svc->ajukan([
            'jenis' => 'tarik',
            'nominal' => '10000',
        ], Auth::principal(), new Request('POST', '/tabungan/ajukan')));

        // Boleh mengajukan setoran tunai saat penarikan masih menunggu (masing-masing 1 per jenis)
        $setorTunaiId = $svc->ajukan([
            'jenis' => 'setor',
            'nominal' => '20000',
            'metode' => 'tunai',
            'catatan' => 'Setor tunai',
        ], Auth::principal(), new Request('POST', '/tabungan/ajukan'));
        assertTrue($setorTunaiId > 0);

        // Tidak boleh dua pengajuan setoran menunggu
        assertThrows(ValidasiException::class, static fn () => $svc->ajukan([
            'jenis' => 'setor',
            'nominal' => '15000',
            'metode' => 'tunai',
        ], Auth::principal(), new Request('POST', '/tabungan/ajukan')));

        // Batalkan pengajuan tarik & setor -> saldo tersedia kembali 100.000 dan boleh ajukan lagi
        $svc->batalkan($tarikId, Auth::principal(), new Request('POST', '/tabungan/pengajuan/' . $tarikId . '/batal'));
        assertSame(100000, TabunganPengajuan::saldoTersedia((int) $p1['id']));
        $svc->batalkan($setorTunaiId, Auth::principal(), new Request('POST', '/tabungan/pengajuan/' . $setorTunaiId . '/batal'));

        // Unggah gambar QRIS statis ke settings
        $qrisTmp = tempnam(sys_get_temp_dir(), 'qris');
        $img = imagecreatetruecolor(200, 200);
        imagepng($img, $qrisTmp);
        imagedestroy($img);
        $qrisUpload = UploadBerkas::simpan([
            'name' => 'qris.png',
            'tmp_name' => $qrisTmp,
            'size' => filesize($qrisTmp),
            'error' => UPLOAD_ERR_OK,
        ], 'qris', UploadBerkas::MIME_BUKTI_KAS);
        Setting::simpan('qris_path', $qrisUpload['path'], (int) $ketua['id']);
        assertTrue(TabunganPengajuanService::isQrisTersedia(), 'QRIS seharusnya tersedia setelah diunggah');

        // Setor QRIS tanpa bukti transfer ditolak
        assertThrows(ValidasiException::class, static fn () => $svc->ajukan([
            'jenis' => 'setor',
            'nominal' => '30000',
            'metode' => 'qris',
        ], Auth::principal(), new Request('POST', '/tabungan/ajukan')));

        // Setor QRIS dengan bukti transfer valid berhasil
        $buktiTmp = tempnam(sys_get_temp_dir(), 'bukti');
        $bImg = imagecreatetruecolor(150, 150);
        imagejpeg($bImg, $buktiTmp, 85);
        imagedestroy($bImg);
        $setorQrisId = $svc->ajukan([
            'jenis' => 'setor',
            'nominal' => '30000',
            'metode' => 'qris',
            'catatan' => 'Transfer QRIS',
        ], Auth::principal(), new Request('POST', '/tabungan/ajukan'), [
            'name' => 'bukti-tf.jpg',
            'tmp_name' => $buktiTmp,
            'size' => filesize($buktiTmp),
            'error' => UPLOAD_ERR_OK,
        ]);
        $rowQris = TabunganPengajuan::findById($setorQrisId);
        assertTrue($rowQris !== null && !empty($rowQris['bukti_path']), 'bukti_path wajib tersimpan untuk QRIS');

        // Bukti transfer dapat diakses oleh pemiliknya
        $buktiRes = app()->handle(Request::create('GET', '/tabungan/pengajuan/' . $setorQrisId . '/bukti'));
        assertSame(200, $buktiRes->status());

        // Bersihkan file uji
        UploadBerkas::hapus((string) $rowQris['bukti_path']);
        UploadBerkas::hapus($qrisUpload['path']);
        @unlink($qrisTmp);
        @unlink($buktiTmp);
    });
});

test('Pengajuan Tabungan: persetujuan atomik & idempoten, saldo tidak negatif, penolakan wajib alasan, & audit log', function (): void {
    withTransaction(function (): void {
        $ketua = createUserFixture('ketua_desa');
        $bendahara = createUserFixture('bendahara_desa');
        $kelId = createKelompokFixture('TBP2');
        $p1 = createPesertaFixture($kelId, $ketua['id'], 'Peserta TBP 2');

        loginAsUser((int) $bendahara['id']);
        $tabSvc = new TabunganService();
        $tabSvc->catat([
            'peserta_id' => $p1['id'],
            'tanggal' => date('Y-m-d'),
            'jenis' => 'setor',
            'nominal' => '100000',
            'keterangan' => 'Setor awal',
        ], Auth::principal(), new Request('POST', '/tabungan'));

        $svc = new TabunganPengajuanService();

        // 1. Peserta ajukan setoran tunai 25.000
        loginAsPeserta((int) $p1['id']);
        $setorId = $svc->ajukan([
            'jenis' => 'setor',
            'nominal' => '25000',
            'metode' => 'tunai',
            'catatan' => 'Setor rutin',
        ], Auth::principal(), new Request('POST', '/tabungan/ajukan'));

        // Bendahara setujui -> saldo jadi 125.000, klik kedua kali ditolak (idempoten)
        loginAsUser((int) $bendahara['id']);
        $trxId = $svc->setujui($setorId, Auth::principal(), new Request('POST', '/tabungan/pengajuan/' . $setorId . '/setujui'));
        assertTrue($trxId > 0);
        assertSame(125000, TabunganTransaksi::saldoPeserta((int) $p1['id']));

        $pgApproved = TabunganPengajuan::findById($setorId);
        assertSame('disetujui', $pgApproved['status']);
        assertSame($trxId, (int) $pgApproved['tabungan_transaksi_id']);

        assertThrows(
            ValidasiException::class,
            static fn () => $svc->setujui($setorId, Auth::principal(), new Request('POST', '/tabungan/pengajuan/' . $setorId . '/setujui')),
            'Persetujuan ganda tidak boleh membuat transaksi kedua'
        );
        assertSame(125000, TabunganTransaksi::saldoPeserta((int) $p1['id']));

        // 2. Uji saldo tidak negatif saat persetujuan tarik
        loginAsPeserta((int) $p1['id']);
        $tarikId = $svc->ajukan([
            'jenis' => 'tarik',
            'nominal' => '100000',
            'catatan' => 'Tarik besar',
        ], Auth::principal(), new Request('POST', '/tabungan/ajukan'));

        // Bendahara tarik manual 50.000 -> saldo tinggal 75.000
        loginAsUser((int) $bendahara['id']);
        $tabSvc->catat([
            'peserta_id' => $p1['id'],
            'tanggal' => date('Y-m-d'),
            'jenis' => 'tarik',
            'nominal' => '50000',
            'keterangan' => 'Tarik manual',
        ], Auth::principal(), new Request('POST', '/tabungan'));
        assertSame(75000, TabunganTransaksi::saldoPeserta((int) $p1['id']));

        // Persetujuan pengajuan tarik 100.000 harus ditolak karena saldo tinggal 75.000
        assertThrows(
            ValidasiException::class,
            static fn () => $svc->setujui($tarikId, Auth::principal(), new Request('POST', '/tabungan/pengajuan/' . $tarikId . '/setujui'))
        );
        assertSame(75000, TabunganTransaksi::saldoPeserta((int) $p1['id']));

        // 3. Penolakan wajib alasan
        assertThrows(
            ValidasiException::class,
            static fn () => $svc->tolak($tarikId, ['alasan_penolakan' => '   '], Auth::principal(), new Request('POST', '/tabungan/pengajuan/' . $tarikId . '/tolak'))
        );

        $svc->tolak($tarikId, ['alasan_penolakan' => 'Saldo sudah terpakai penarikan manual'], Auth::principal(), new Request('POST', '/tabungan/pengajuan/' . $tarikId . '/tolak'));
        $pgRejected = TabunganPengajuan::findById($tarikId);
        assertSame('ditolak', $pgRejected['status']);
        assertSame('Saldo sudah terpakai penarikan manual', $pgRejected['alasan_penolakan']);

        // 4. Audit logs tercatat untuk create, approve, reject
        $logs = pdo()->query("SELECT aksi FROM audit_logs WHERE modul = 'tabungan_pengajuan' ORDER BY id ASC")->fetchAll(PDO::FETCH_COLUMN);
        assertTrue(in_array('create', $logs, true), 'AuditLog create harus tercatat');
        assertTrue(in_array('approve', $logs, true), 'AuditLog approve harus tercatat');
        assertTrue(in_array('reject', $logs, true), 'AuditLog reject harus tercatat');
    });
});

test('Pengajuan Tabungan: hak akses 403 per role dan uji IDOR antar peserta', function (): void {
    withTransaction(function (): void {
        $ketuaDesa = createUserFixture('ketua_desa');
        $bendahara = createUserFixture('bendahara_desa');
        $kelId = createKelompokFixture('TBP3');
        $p1 = createPesertaFixture($kelId, $ketuaDesa['id'], 'Peserta IDOR 1');
        $p2 = createPesertaFixture($kelId, $ketuaDesa['id'], 'Peserta IDOR 2');

        $roles403 = [
            createUserFixture('pembina_desa'),
            createUserFixture('pembina_kelompok', $kelId),
            createUserFixture('sekretaris_desa'),
            createUserFixture('divisi_administrasi'),
            createUserFixture('divisi_presensi'),
            createUserFixture('ketua_kelompok', $kelId),
        ];

        // Peserta 1 buat pengajuan setoran tunai
        loginAsPeserta((int) $p1['id']);
        $svc = new TabunganPengajuanService();
        $pgId = $svc->ajukan([
            'jenis' => 'setor',
            'nominal' => '15000',
            'metode' => 'tunai',
        ], Auth::principal(), new Request('POST', '/tabungan/ajukan'));

        $postForm = static function (string $path, array $data = []): \App\Core\Response {
            return app()->handle(Request::create(
                'POST',
                $path,
                array_merge(['_token' => \App\Core\Csrf::token()], $data)
            ));
        };

        // IDOR: Peserta 2 mencoba batalkan & lihat bukti pengajuan Peserta 1 -> 403
        loginAsPeserta((int) $p2['id']);
        $idorBatal = $postForm('/tabungan/pengajuan/' . $pgId . '/batal', []);
        assertSame(403, $idorBatal->status(), 'Peserta lain tidak boleh membatalkan pengajuan peserta lain');
        $idorBukti = getHtml('/tabungan/pengajuan/' . $pgId . '/bukti');
        assertSame(403, $idorBukti->status(), 'Peserta lain tidak boleh mengakses bukti pengajuan peserta lain');
        assertSame('menunggu', TabunganPengajuan::findById($pgId)['status']);

        // Peserta tidak boleh akses halaman & aksi persetujuan bendahara -> 403
        assertSame(403, getHtml('/tabungan/pengajuan')->status());
        assertSame(403, $postForm('/tabungan/pengajuan/' . $pgId . '/setujui', [])->status());
        assertSame(403, $postForm('/tabungan/pengajuan/' . $pgId . '/tolak', ['alasan_penolakan' => 'x'])->status());

        // Ketua KMM Desa boleh GET /tabungan/pengajuan (read-only), tapi 403 pada setujui/tolak/ajukan
        loginAsUser((int) $ketuaDesa['id']);
        $ketuaList = getHtml('/tabungan/pengajuan');
        assertSame(200, $ketuaList->status());
        assertSame(403, $postForm('/tabungan/pengajuan/' . $pgId . '/setujui', [])->status());
        assertSame(403, $postForm('/tabungan/pengajuan/' . $pgId . '/tolak', ['alasan_penolakan' => 'x'])->status());
        assertSame(403, $postForm('/tabungan/ajukan', ['jenis' => 'setor', 'nominal' => '1000', 'metode' => 'tunai'])->status());

        // Role lain -> 403 pada semua endpoint pengajuan tabungan
        foreach ($roles403 as $u) {
            loginAsUser((int) $u['id']);
            assertSame(403, getHtml('/tabungan/pengajuan')->status(), 'Role ' . $u['role'] . ' harus 403 di GET /tabungan/pengajuan');
            assertSame(403, $postForm('/tabungan/pengajuan/' . $pgId . '/setujui', [])->status());
            assertSame(403, $postForm('/tabungan/pengajuan/' . $pgId . '/tolak', ['alasan_penolakan' => 'x'])->status());
            assertSame(403, $postForm('/tabungan/ajukan', ['jenis' => 'setor', 'nominal' => '1000', 'metode' => 'tunai'])->status());
        }

        // Bendahara boleh GET /tabungan/pengajuan dan setujui/tolak, tapi 403 pada /tabungan/ajukan & batal
        loginAsUser((int) $bendahara['id']);
        assertSame(200, getHtml('/tabungan/pengajuan')->status());
        assertSame(403, $postForm('/tabungan/ajukan', ['jenis' => 'setor', 'nominal' => '1000', 'metode' => 'tunai'])->status());
        assertSame(403, $postForm('/tabungan/pengajuan/' . $pgId . '/batal', [])->status());

        $approveRes = $postForm('/tabungan/pengajuan/' . $pgId . '/setujui', []);
        assertSame(302, $approveRes->status());
        assertSame('disetujui', TabunganPengajuan::findById($pgId)['status']);

        // Peserta tidak bisa membatalkan pengajuan yang sudah disetujui
        loginAsPeserta((int) $p1['id']);
        assertThrows(
            ValidasiException::class,
            static fn () => $svc->batalkan($pgId, Auth::principal(), new Request('POST', '/tabungan/pengajuan/' . $pgId . '/batal'))
        );

        // Uji HTTP POST /tabungan/ajukan dan POST /tabungan/pengajuan/{id}/tolak langsung lewat controller
        $httpAjukan = $postForm('/tabungan/ajukan', [
            'jenis' => 'setor',
            'nominal' => '12000',
            'metode' => 'tunai',
            'catatan' => 'Via HTTP',
        ]);
        assertSame(302, $httpAjukan->status());
        $listP1 = TabunganPengajuan::listByPeserta((int) $p1['id']);
        $httpPgId = (int) $listP1[0]['id'];
        assertSame('menunggu', $listP1[0]['status']);

        loginAsUser((int) $bendahara['id']);
        $httpTolak = $postForm('/tabungan/pengajuan/' . $httpPgId . '/tolak', [
            'alasan_penolakan' => 'Ditolak via HTTP test',
        ]);
        assertSame(302, $httpTolak->status());
        assertSame('ditolak', TabunganPengajuan::findById($httpPgId)['status']);
    });
});
