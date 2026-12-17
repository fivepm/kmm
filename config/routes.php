<?php

declare(strict_types=1);

use App\Controllers\AkunController;
use App\Controllers\AuthController;
use App\Controllers\BerandaController;
use App\Controllers\DashboardController;
use App\Controllers\EventBesarController;
use App\Controllers\EventPesertaController;
use App\Controllers\EventResponseController;
use App\Controllers\EventRutinController;
use App\Controllers\FotoController;
use App\Controllers\FotoRequestController;
use App\Controllers\HomeController;
use App\Controllers\IzinController;
use App\Controllers\KasController;
use App\Controllers\KategoriUsiaController;
use App\Controllers\KelompokController;
use App\Controllers\LogAktivitasController;
use App\Controllers\NotulensiController;
use App\Controllers\PasskeyController;
use App\Controllers\PengaturanController;
use App\Controllers\PerangkatController;
use App\Controllers\PesertaController;
use App\Controllers\PlaceholderController;
use App\Controllers\PresensiController;
use App\Controllers\ProfilController;
use App\Controllers\ShodaqohKasController;
use App\Controllers\TabunganController;
use App\Controllers\WaController;
use App\Core\Router;

return static function (Router $router): void {
    $router->get('/', [HomeController::class, 'index']);

    $router->get('/login', [AuthController::class, 'showLogin'], ['guest']);
    $router->post('/auth/qr', [AuthController::class, 'qr'], ['guest']);
    $router->post('/auth/pin', [AuthController::class, 'pin'], ['guest']);
    $router->post('/auth/pin-baru', [AuthController::class, 'buatPin'], ['guest']);
    $router->get('/auth/pin', [AuthController::class, 'showPin'], ['guest']);
    $router->post('/auth/passkey/options', [AuthController::class, 'passkeyOptions'], ['guest']);
    $router->post('/auth/passkey/verify', [AuthController::class, 'passkeyVerify'], ['guest']);
    $router->post('/auth/verifikasi-pin', [AuthController::class, 'verifikasiPin'], ['auth:user']);
    $router->post('/auth/logout', [AuthController::class, 'logout'], ['auth'], ['allow_pembina_write' => true]);

    $router->get('/dashboard', [DashboardController::class, 'index'], ['auth:user']);
    $router->get('/beranda', [BerandaController::class, 'beranda'], ['auth:peserta']);

    // Data master: kelompok
    $router->get('/kelompok', [KelompokController::class, 'index'], ['auth:user', 'can:kelompok,R']);
    $router->get('/kelompok/tambah', [KelompokController::class, 'create'], ['auth:user', 'can:kelompok,C']);
    $router->post('/kelompok', [KelompokController::class, 'store'], ['auth:user', 'can:kelompok,C']);
    $router->get('/kelompok/{id}/ubah', [KelompokController::class, 'edit'], ['auth:user', 'can:kelompok,U']);
    $router->post('/kelompok/{id}', [KelompokController::class, 'update'], ['auth:user', 'can:kelompok,U']);
    $router->post('/kelompok/{id}/aktif', [KelompokController::class, 'toggle'], ['auth:user', 'can:kelompok,U']);

    // Data master: kategori usia
    $router->get('/kategori-usia', [KategoriUsiaController::class, 'index'], ['auth:user', 'can:kategori_usia,R']);
    $router->get('/kategori-usia/tambah', [KategoriUsiaController::class, 'create'], ['auth:user', 'can:kategori_usia,C']);
    $router->post('/kategori-usia', [KategoriUsiaController::class, 'store'], ['auth:user', 'can:kategori_usia,C']);
    $router->get('/kategori-usia/{id}/ubah', [KategoriUsiaController::class, 'edit'], ['auth:user', 'can:kategori_usia,U']);
    $router->post('/kategori-usia/{id}', [KategoriUsiaController::class, 'update'], ['auth:user', 'can:kategori_usia,U']);
    $router->post('/kategori-usia/{id}/aktif', [KategoriUsiaController::class, 'toggle'], ['auth:user', 'can:kategori_usia,U']);

    // Data master: peserta (rute statis sebelum rute berparameter)
    $router->get('/peserta', [PesertaController::class, 'index'], ['auth:user', 'can:peserta,R']);
    $router->get('/peserta/tambah', [PesertaController::class, 'create'], ['auth:user', 'can:peserta,C']);
    $router->post('/peserta', [PesertaController::class, 'store'], ['auth:user', 'can:peserta,C']);
    $router->post('/peserta/qr-massal', [PesertaController::class, 'regenerasiMassal'], ['auth:user', 'can:peserta,U', 'pin_confirm']);
    $router->get('/peserta/{id}', [PesertaController::class, 'show'], ['auth:user', 'can:peserta,R']);
    $router->get('/peserta/{id}/ubah', [PesertaController::class, 'edit'], ['auth:user', 'can:peserta,U']);
    $router->get('/peserta/{id}/qr', [PesertaController::class, 'qr'], ['auth:user', 'can:peserta,U']);
    $router->post('/peserta/{id}/qr', [PesertaController::class, 'regenerasi'], ['auth:user', 'can:peserta,U', 'pin_confirm']);
    $router->post('/peserta/{id}', [PesertaController::class, 'update'], ['auth:user', 'can:peserta,U']);
    $router->post('/peserta/{id}/aktif', [PesertaController::class, 'toggle'], ['auth:user', 'can:peserta,U']);
    $router->get('/peserta/{id}/foto', [FotoController::class, 'peserta'], ['auth']);

    // Foto peserta: permohonan pergantian foto
    $router->get('/foto', [FotoRequestController::class, 'index'], ['auth', 'can:foto_peserta,R']);
    $router->post('/foto', [FotoRequestController::class, 'submit'], ['auth', 'can:foto_peserta,C']);
    $router->get('/foto/{id}/berkas', [FotoController::class, 'permohonan'], ['auth', 'can:foto_peserta,U']);
    $router->post('/foto/{id}/setujui', [FotoRequestController::class, 'setujui'], ['auth', 'can:foto_peserta,U']);
    $router->post('/foto/{id}/tolak', [FotoRequestController::class, 'tolak'], ['auth', 'can:foto_peserta,U']);

    // Data master: akun non-peserta
    $router->get('/akun', [AkunController::class, 'index'], ['auth:user', 'can:akun,R']);
    $router->get('/akun/tambah', [AkunController::class, 'create'], ['auth:user', 'can:akun,C']);
    $router->post('/akun', [AkunController::class, 'store'], ['auth:user', 'can:akun,C']);
    $router->get('/akun/{id}/ubah', [AkunController::class, 'edit'], ['auth:user', 'can:akun,U']);
    $router->post('/akun/{id}', [AkunController::class, 'update'], ['auth:user', 'can:akun,U', 'pin_confirm']);
    $router->post('/akun/{id}/aktif', [AkunController::class, 'toggle'], ['auth:user', 'can:akun,U', 'pin_confirm']);
    $router->post('/akun/{id}/reset-pin', [AkunController::class, 'resetPin'], ['auth:user', 'can:akun,U', 'pin_confirm']);
    $router->post('/akun/{id}/qr', [AkunController::class, 'regenerasiQr'], ['auth:user', 'can:akun,U', 'pin_confirm']);

    // Pengaturan situs
    $router->get('/pengaturan/situs', [PengaturanController::class, 'situs'], ['auth', 'can:pengaturan_situs,R']);
    $router->post('/pengaturan/situs/nama', [PengaturanController::class, 'simpanNama'], ['auth', 'can:pengaturan_situs,U']);
    $router->post('/pengaturan/situs/logo', [PengaturanController::class, 'simpanLogo'], ['auth', 'can:pengaturan_situs,U']);
    $router->post('/pengaturan/situs/sesi', [PengaturanController::class, 'simpanIngatPerangkat'], ['auth', 'can:pengaturan_situs,U']);
    $router->get('/pengaturan/qris', [PengaturanController::class, 'qris'], ['auth', 'can:pengaturan_situs,R']);
    $router->post('/pengaturan/qris', [PengaturanController::class, 'simpanQris'], ['auth', 'can:pengaturan_situs,U']);
    $router->get('/logo', [PengaturanController::class, 'logo']);
    $router->get('/manifest.webmanifest', [PengaturanController::class, 'manifest']);
    $router->get('/qris/gambar', [FotoController::class, 'qris'], ['auth', 'can:pengaturan_situs,R']);

    // Fase 3: Pengajian Rutin, Presensi, Perizinan, dan tampilan peserta
    $router->get('/event/rutin', [EventRutinController::class, 'index'], ['auth:user', 'can:event,R']);
    $router->get('/event/rutin/tambah', [EventRutinController::class, 'create'], ['auth:user', 'can:event,C']);
    $router->post('/event/rutin', [EventRutinController::class, 'store'], ['auth:user', 'can:event,C']);
    $router->get('/event/rutin/{id}', [EventRutinController::class, 'show'], ['auth:user', 'can:event,R']);
    $router->get('/event/rutin/{id}/ubah', [EventRutinController::class, 'edit'], ['auth:user', 'can:event,U']);
    $router->post('/event/rutin/{id}', [EventRutinController::class, 'update'], ['auth:user', 'can:event,U']);
    $router->post('/event/rutin/{id}/status', [EventRutinController::class, 'status'], ['auth:user', 'can:event,U']);

    $router->get('/presensi', [PresensiController::class, 'index'], ['auth:user', 'can:presensi,R']);
    $router->get('/presensi/rekap', [PresensiController::class, 'rekap'], ['auth:user', 'can:presensi,R']);
    $router->get('/presensi/scan/{id}', [PresensiController::class, 'scanPage'], ['auth:user', 'can:presensi,C']);
    $router->post('/presensi/scan/{id}', [PresensiController::class, 'scanSubmit'], ['auth:user', 'can:presensi,C']);
    $router->post('/presensi/manual/{id}', [PresensiController::class, 'manualSubmit'], ['auth:user', 'can:presensi,C']);
    $router->get('/presensi/scan/{id}/cari-peserta', [PresensiController::class, 'cariPeserta'], ['auth:user', 'can:presensi,C']);
    $router->get('/presensi/foto/{id}', [PresensiController::class, 'foto'], ['auth:user', 'can:presensi,C']);

    $router->get('/izin', [IzinController::class, 'index'], ['auth', 'can:izin,R']);
    $router->post('/izin', [IzinController::class, 'store'], ['auth:peserta', 'can:izin,C']);
    $router->post('/izin/{id}/setujui', [IzinController::class, 'setujui'], ['auth:user', 'can:izin,U']);
    $router->post('/izin/{id}/tolak', [IzinController::class, 'tolak'], ['auth:user', 'can:izin,U']);

    $router->get('/event', [EventPesertaController::class, 'index'], ['auth:peserta', 'can:event,R']);

    // Fase 4: Event Besar, Form Builder, Respons Peserta & Konfirmasi Shodaqoh Event
    $router->get('/event/besar', [EventBesarController::class, 'index'], ['auth:user', 'can:event,R']);
    $router->get('/event/besar/tambah', [EventBesarController::class, 'create'], ['auth:user', 'can:event,C']);
    $router->post('/event/besar', [EventBesarController::class, 'store'], ['auth:user', 'can:event,C']);
    $router->get('/event/besar/{id}/form', [EventResponseController::class, 'form'], ['auth:peserta', 'can:event_responses,R']);
    $router->post('/event/besar/{id}/form', [EventResponseController::class, 'simpan'], ['auth:peserta', 'can:event_responses,C']);
    $router->get('/event/besar/{id}/berkas/{responseId}/{fieldId}', [EventBesarController::class, 'berkas'], ['auth', 'can:event_responses,R']);
    $router->get('/event/besar/{id}/form-builder', [EventBesarController::class, 'formBuilder'], ['auth:user', 'can:event,U']);
    $router->post('/event/besar/{id}/form-builder', [EventBesarController::class, 'simpanFormFields'], ['auth:user', 'can:event,U']);
    $router->get('/event/besar/{id}/ubah', [EventBesarController::class, 'edit'], ['auth:user', 'can:event,U']);
    $router->get('/event/besar/{id}/ekspor', [EventBesarController::class, 'ekspor'], ['auth:user', 'can:event_responses,R']);
    $router->get('/event/besar/{id}', [EventBesarController::class, 'show'], ['auth:user', 'can:event,R']);
    $router->post('/event/besar/{id}', [EventBesarController::class, 'update'], ['auth:user', 'can:event,U']);
    $router->post('/event/besar/{id}/status', [EventBesarController::class, 'status'], ['auth:user', 'can:event,U']);
    $router->post('/event/besar/{id}/hapus', [EventBesarController::class, 'hapus'], ['auth:user', 'can:event,D']);
    $router->post('/event/besar/{id}/sesi', [EventBesarController::class, 'tambahSesi'], ['auth:user', 'can:event,U']);
    $router->post('/event/besar/{id}/sesi/{sesiId}/ubah', [EventBesarController::class, 'ubahSesi'], ['auth:user', 'can:event,U']);
    $router->post('/event/besar/{id}/sesi/{sesiId}/hapus', [EventBesarController::class, 'hapusSesi'], ['auth:user', 'can:event,U']);
    $router->post('/event/besar/{id}/form-fields', [EventBesarController::class, 'simpanFormFields'], ['auth:user', 'can:event,U']);
    $router->post('/event/besar/{id}/shodaqoh/{responseId}/konfirmasi', [EventBesarController::class, 'konfirmasiShodaqoh'], ['auth:user', 'can:event_responses,U']);
    $router->post('/event/besar/{id}/shodaqoh/{responseId}/tolak', [EventBesarController::class, 'tolakShodaqoh'], ['auth:user', 'can:event_responses,U']);

    // Fase 5: Notulensi Musyawarah, Keuangan & Log Aktivitas
    $router->get('/notulensi', [NotulensiController::class, 'index'], ['auth:user', 'can:notulensi,R']);
    $router->get('/notulensi/tambah', [NotulensiController::class, 'formTambah'], ['auth:user', 'can:notulensi,C']);
    $router->post('/notulensi/tambah', [NotulensiController::class, 'simpan'], ['auth:user', 'can:notulensi,C']);
    $router->get('/notulensi/{id}', [NotulensiController::class, 'detail'], ['auth:user', 'can:notulensi,R']);
    $router->get('/notulensi/{id}/edit', [NotulensiController::class, 'formEdit'], ['auth:user', 'can:notulensi,U']);
    $router->post('/notulensi/{id}/edit', [NotulensiController::class, 'perbarui'], ['auth:user', 'can:notulensi,U']);
    $router->post('/notulensi/{id}/hapus', [NotulensiController::class, 'hapus'], ['auth:user', 'can:notulensi,D']);
    $router->get('/notulensi/{id}/pdf', [NotulensiController::class, 'eksporPdf'], ['auth:user', 'can:notulensi,R']);
    $router->get('/notulensi/{id}/lampiran/{lampiranId}', [NotulensiController::class, 'unduhLampiran'], ['auth:user', 'can:notulensi,R']);
    $router->post('/notulensi/{id}/lampiran/{lampiranId}/hapus', [NotulensiController::class, 'hapusLampiran'], ['auth:user', 'can:notulensi,U']);

    $router->get('/kas', [KasController::class, 'index'], ['auth:user', 'can:kas_desa,R']);
    $router->get('/kas/ekspor', [KasController::class, 'eksporCsv'], ['auth:user', 'can:kas_desa,R']);
    $router->get('/kas/tambah', [KasController::class, 'formTambah'], ['auth:user', 'can:kas_desa,C']);
    $router->post('/kas/tambah', [KasController::class, 'simpan'], ['auth:user', 'can:kas_desa,C']);
    $router->get('/kas/{id}/edit', [KasController::class, 'formEdit'], ['auth:user', 'can:kas_desa,U']);
    $router->post('/kas/{id}/edit', [KasController::class, 'perbarui'], ['auth:user', 'can:kas_desa,U', 'pin_confirm']);
    $router->post('/kas/{id}/hapus', [KasController::class, 'hapus'], ['auth:user', 'can:kas_desa,D', 'pin_confirm']);
    $router->get('/kas/{id}/bukti', [KasController::class, 'bukti'], ['auth:user', 'can:kas_desa,R']);

    $router->get('/tabungan', [TabunganController::class, 'index'], ['auth', 'can:tabungan,R']);
    $router->get('/tabungan/cari-peserta', [TabunganController::class, 'cariPeserta'], ['auth:user', 'can:tabungan,R']);
    $router->get('/tabungan/pengajuan', [TabunganController::class, 'pengajuan'], ['auth:user', 'can:tabungan_pengajuan,R']);
    $router->post('/tabungan/ajukan', [TabunganController::class, 'ajukan'], ['auth:peserta', 'can:tabungan_pengajuan,C']);
    $router->post('/tabungan/pengajuan/{id}/batal', [TabunganController::class, 'batalkanPengajuan'], ['auth:peserta', 'can:tabungan_pengajuan,U']);
    $router->post('/tabungan/pengajuan/{id}/setujui', [TabunganController::class, 'setujuiPengajuan'], ['auth:user', 'can:tabungan_pengajuan,U', 'pin_confirm']);
    $router->post('/tabungan/pengajuan/{id}/tolak', [TabunganController::class, 'tolakPengajuan'], ['auth:user', 'can:tabungan_pengajuan,U', 'pin_confirm']);
    $router->get('/tabungan/pengajuan/{id}/bukti', [TabunganController::class, 'buktiPengajuan'], ['auth', 'can:tabungan_pengajuan,R']);
    $router->get('/tabungan/peserta/{pesertaId}', [TabunganController::class, 'riwayat'], ['auth', 'can:tabungan,R']);
    $router->post('/tabungan', [TabunganController::class, 'simpan'], ['auth:user', 'can:tabungan,C']);
    $router->post('/tabungan/{id}/edit', [TabunganController::class, 'perbarui'], ['auth:user', 'can:tabungan,U', 'pin_confirm']);
    $router->post('/tabungan/{id}/hapus', [TabunganController::class, 'hapus'], ['auth:user', 'can:tabungan,D', 'pin_confirm']);

    $router->get('/shodaqoh', [ShodaqohKasController::class, 'index'], ['auth:user', 'can:shodaqoh_kas,R']);
    $router->get('/shodaqoh/cari-peserta', [ShodaqohKasController::class, 'cariPeserta'], ['auth:user', 'can:shodaqoh_kas,C']);
    $router->post('/shodaqoh', [ShodaqohKasController::class, 'simpan'], ['auth:user', 'can:shodaqoh_kas,C']);
    $router->post('/shodaqoh/{id}/konfirmasi', [ShodaqohKasController::class, 'konfirmasi'], ['auth:user', 'can:shodaqoh_kas,U', 'pin_confirm']);
    $router->post('/shodaqoh/{id}/tolak', [ShodaqohKasController::class, 'tolak'], ['auth:user', 'can:shodaqoh_kas,U', 'pin_confirm']);

    $router->get('/wa/template', [WaController::class, 'template'], ['auth:user', 'can:wa,R']);
    $router->post('/wa/template/simpan', [WaController::class, 'simpanTemplate'], ['auth:user', 'can:wa,U']);
    $router->post('/wa/template/reset', [WaController::class, 'resetTemplate'], ['auth:user', 'can:wa,U']);
    $router->get('/wa/riwayat', [WaController::class, 'riwayat'], ['auth:user', 'can:wa,R']);
    $router->post('/wa/riwayat/{id}/kirim-ulang', [WaController::class, 'kirimUlang'], ['auth:user', 'can:wa,U']);
    $router->get('/wa/pengaturan', [WaController::class, 'pengaturan'], ['auth:user', 'can:wa,R']);
    $router->post('/wa/pengaturan', [WaController::class, 'simpanPengaturan'], ['auth:user', 'can:wa,U']);
    $router->get('/log', [LogAktivitasController::class, 'index'], ['auth:user', 'can:log_aktivitas,R']);

    $router->get('/profil', [ProfilController::class, 'show'], ['auth']);
    $router->get('/profil/qr', [ProfilController::class, 'qrImage'], ['auth:peserta']);
    $router->get('/passkey', [PasskeyController::class, 'index'], ['auth']);
    $router->post('/passkey/register/options', [PasskeyController::class, 'registerOptions'], ['auth']);
    $router->post('/passkey/register/verify', [PasskeyController::class, 'registerVerify'], ['auth']);
    $router->post('/passkey/{id}/hapus', [PasskeyController::class, 'destroy'], ['auth']);

    $router->get('/perangkat', [PerangkatController::class, 'index'], ['auth']);
    $router->post('/perangkat/{id}/cabut', [PerangkatController::class, 'cabut'], ['auth']);
    $router->post('/perangkat/cabut-semua', [PerangkatController::class, 'cabutSemua'], ['auth']);
};
