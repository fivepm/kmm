# PROGRESS

## Status saat ini
- Fase selesai: Fase 7 — Notifikasi WhatsApp & Penyempurnaan UI (17 Desember 2026)
- Fase berikutnya: Pemeliharaan & uji browser manual
- Commit terakhir: `d3b845d` — `ui(theme): terapkan tema Daylight Navy & Midnight Navy serta perbarui PROGRESS.md`
- Verifikasi terakhir: `php tests/run.php` lulus **76/76**; `npm run build:css` serta `node --check public/assets/js/app.js` dan `presensi-scan.js` sukses.

## Riwayat fase
- Fase 1 (16 Desember 2026): Struktur PHP native, 25 migrasi awal, `KetuaSeeder`, autentikasi QR + PIN, matriks hak akses, middleware, `Scope`, `AuditLog::catat()`, layout sidebar/navbar peserta, dan runner tes.
- Fase 2 (16 Desember 2026): Data Master (Kelompok, Peserta, Kategori Usia, Akun non-peserta, Pengaturan Situs), Foto 3:4 (Cropper.js + server 600x800 + permohonan ganti foto), dan QR lokal.
- Fase 3 (16 Desember 2026): Pengajian Rutin, Presensi QR (`html5-qrcode` + SweetAlert2), Perizinan pengajian rutin, cron alpa `bin/presensi-tutup.php`, dan navbar bawah peserta.
- Fase 4 (16 Desember 2026): Event Besar, multi-sesi presensi, Form Builder ala Google Form, form respons + shodaqoh event, konfirmasi shodaqoh bendahara, rekap, dan ekspor CSV aman.
- Fase 5 (16 Desember 2026): Kas Desa (`cash`/`saldo`, soft delete `dihapus_at`, ekspor CSV aman), Shodaqoh Kas (input langsung & konfirmasi idempoten ke kas), Tabungan Peserta (`SELECT ... FOR UPDATE` anti-negatif, pencarian minimal), Notulensi + daftar hadir + lampiran dokumen privat + ekspor PDF Dompdf (kop surat & TTD), Log Aktivitas (`ketua_desa`), dan tombol Tampilkan QR di profil peserta.
- Fase 6 (16 Desember 2026): Passkey WebAuthn (`lbuchs/webauthn`), login langsung tanpa QR/PIN, pencabutan passkey saat reset PIN/regenerasi QR, PWA (`manifest.webmanifest` + `sw.js` minimal), header keamanan & CSP, pembersihan `login_attempts`, cadangan database (`bin/backup.php`), `docs/DEPLOY.md`, serta tes matriks hak akses semua route dan IDOR.
- Fase 7 & Penyempurnaan UI (17 Desember 2026): Notifikasi WhatsApp (`LogWaGateway`, `SyncraftGateway`, `WaQueue`, `WaTemplate`, `WaTemplateSeeder`, `bin/wa-kirim.php`, `bin/wa-pengingat.php`), perapian palet netral satu aksen (`#0f766e` / `#14b8a6`), perbaikan kelas view & dukungan mode gelap, aksesibilitas (`skip-link`, `Escape` sidebar, tunggal `<h1>`), perbaikan `Request::queryParam()` di 4 controller, restrukturisasi menu sidebar (ikon `/foto`, menu utama WhatsApp, accordion akun ke atas), serta prompt PWA "Tambahkan ke Layar Utama" di `app.js`.
- Perubahan Kebutuhan Tabungan (17 Desember 2026): Pengajuan setoran & penarikan tabungan oleh peserta (`tabungan_pengajuan`, migrasi `20261217000028`, `TabunganPengajuan`, `TabunganPengajuanService`, bukti transfer wajib untuk QRIS via `UploadBerkas`, persetujuan atomik & idempoten bendahara, badge menunggu di sidebar, dan 3 suite tes baru di `tests/tabungan_pengajuan_tests.php`).
- Perubahan Login Ingat Perangkat (17 Desember 2026): `perangkat_login` (migrasi `20261217000029`), `PerangkatLogin`, `PerangkatLoginService` (cookie persisten `HttpOnly/Secure/SameSite=Lax`, rotasi validator, toleransi 60 detik, deteksi pemakaian ulang, pencabutan otomatis saat logout/reset PIN/regenerasi QR/nonaktif/cabut passkey), pengaturan masa berlaku peserta (90 hari) & non-peserta (30 hari) di `/pengaturan/situs`, halaman `/perangkat` ("Perangkat Saya"), `PinConfirmMiddleware` + `/auth/verifikasi-pin` untuk aksi sensitif non-peserta (15 menit), pembersihan cron di `bin/cleanup-login-attempts.php`, serta 6 suite tes di `tests/perangkat_login_tests.php`.
- Pembaruan Tema Daylight Navy & Midnight Navy (18 Desember 2026): `tailwind.config.js` (`darkMode: 'class'`) + `resources/css/app.css` dengan CSS variable untuk tema terang **Daylight Navy** (`#F5F7FB`, `#FFFFFF`, `#E6EDF8`, `#0C1B33`, `#2A5DA8`, `#5B6880`) dan tema gelap **Midnight Navy** (`#0C1B33`, `#16294A`, `#1D345C`, `#EEF1F6`, `#8FB4E3`, `#8793A8`), penyesuaian SweetAlert2, Cropper.js, `html5-qrcode`, dan kanvas `.qr-canvas`, skrip anti-kedipan di `<head>` (`localStorage` + `prefers-color-scheme` + `<meta name="theme-color">`), tombol pengalih tema di navbar & auth, peningkatan kontras teks sidebar/navbar bawah/`<thead>` menjadi `text-foreground`, serta perbaikan listener awal `beforeinstallprompt` di `app.js`.
- Sistem Desain (`DESIGN.md`, 18 Desember 2026): Menyusun `DESIGN.md` di root proyek berdasarkan `tailwind.config.js`, `resources/css/app.css`, layout, dan view aktual, serta menambahkan aturan kepatuhan `DESIGN.md` di `AGENTS.md`.

## Peta kode
*(Berdasarkan graf kode `graphify-out/graph.json`: 2.781 node, 7.530 edge, 191 komunitas)*
- `public/`: `index.php`, `.htaccess`, `manifest.webmanifest`, `sw.js`, `assets/{css,fonts,icons,js,vendor}` (termasuk `passkey.js`, `login.js`, `app.js`).
- `.htaccess`, `docs/DEPLOY.md`: proteksi direktori non-publik & panduan deploy shared hosting.
- `app/Core/`: `App` (matikan `display_errors` di JSON/produksi), `Config`, `Env`, `Database`, `Request`, `Response` (header keamanan & CSP), `Session`, `Flash`, `Csrf`, `View`, `Router` (auto CSRF & read-only pembina), `helpers.php`.
- `config/`: `app.php` (`Asia/Jakarta`), `database.php`, `auth.php` (termasuk `webauthn`), `permissions.php` (matriks tunggal), `menu.php`, `modules.php`, `routes.php`.
- `app/Middleware/`: `AuthMiddleware`, `GuestMiddleware`, `RoleMiddleware` (`can:resource,ability`), `ReadOnlyPembinaMiddleware`, `CsrfMiddleware`, `PinConfirmMiddleware`.
- `app/Controllers/`: `BaseController`, `AuthController`, `HomeController`, `DashboardController`, `BerandaController`, `KelompokController`, `KategoriUsiaController`, `PesertaController`, `FotoController`, `FotoRequestController`, `AkunController`, `PengaturanController`, `PerangkatController`, `EventRutinController`, `EventBesarController`, `EventResponseController`, `PresensiController`, `IzinController`, `EventPesertaController`, `KasController`, `ShodaqohKasController`, `TabunganController`, `NotulensiController`, `LogAktivitasController`, `PasskeyController`, `PlaceholderController`, `ProfilController`.
- `app/Models/`: `User`, `Peserta`, `Kelompok`, `KategoriUsia`, `FotoRequest`, `Passkey`, `PerangkatLogin`, `LoginAttempt`, `Setting`, `Event`, `EventSesi`, `EventFormField`, `EventResponse`, `Presensi`, `Izin`, `KasTransaksi`, `ShodaqohKas`, `TabunganTransaksi`, `TabunganPengajuan`, `Notulensi`, `NotulensiLampiran`, `AuditLogModel`.
- `app/Services/`:
  - `Access`, `Scope` (helper cakupan WAJIB: `constrain()`, `assertKelompok()`, `allowsKelompok()`, `ownPesertaId()`).
  - `AuditLog::catat()` — WAJIB untuk semua tulis/transaksi/ekspor dalam `Database::transaction()`; redaksi kunci sensitif (termasuk `credential_id`, `public_key`).
  - `WaQueue::tambah()` — belum ada (dipindahkan ke Fase 7).
  - Lainnya: `Auth`, `AuthService`, `PasskeyService`, `PerangkatLoginService`, `QrToken`, `LoginThrottle`, `Menu`, `KelompokService`, `KategoriUsiaService`, `PesertaService`, `AkunService`, `PengaturanService`, `FotoService`, `FotoRequestService`, `UploadGambar`, `UploadBerkas`, `CsvExport`, `NomorWa`, `QrCode`, `EventRutinService`, `EventBesarService`, `EventResponseService`, `EventRekapExportService`, `PresensiService`, `IzinService`, `PresensiTutupService`, `KasService`, `ShodaqohKasService`, `TabunganService`, `TabunganPengajuanService`, `NotulensiService`, `NotulensiPdfService`, `ValidasiException`.
- `app/Views/`: `layouts/{auth,app_sidebar,app_bottom_nav}`, `partials/{sidebar,bottom_nav,flash}`, halaman `auth/`, `dashboard/`, `peserta/`, `kelompok/`, `kategori_usia/`, `akun/`, `foto/`, `pengaturan/`, `perangkat/`, `event/`, `presensi/`, `izin/`, `kas/`, `shodaqoh/`, `tabungan/`, `notulensi/`, `log/`, `passkey/`, `profile/`, `errors/`.
- `bin/`: `presensi-tutup.php` (cron 5 menit alpa otomatis), `backup.php` (cron harian dump `.sql.gz` retensi 14 file), `cleanup-login-attempts.php` (cron harian hapus `login_attempts` > 30 hari & `perangkat_login` kedaluwarsa/dicabut > 30 hari).
- `tests/`: `run.php`, `fase6_tests.php`, `fase7_tests.php`, `tabungan_pengajuan_tests.php`, `perangkat_login_tests.php` (runner tes PHP kustom, 76 tes).

## Keputusan dan penyimpangan
- `users.pin_hash` nullable (`20261216000025`); impor CSV peserta dilewati (konflik foto 3:4); pengaturan logo/QRIS tanpa hapus.
- `event_form_fields` diperluas (`20261216000026`) untuk Form Builder ala Google Form; izin event besar tanpa shodaqoh & otomatis izin di semua sesi; form/target terkunci setelah ada respons.
- **Fase 5:**
  - Akses peserta ke `shodaqoh_kas` dihapus (`permissions.php` diset `-`, rute `/shodaqoh` memakai `auth:user`); shodaqoh kas dikelola bendahara (`CRU`) dan dipantau `ketua_desa` (`R`).
  - Halaman profil peserta menyediakan tombol **Tampilkan QR** (`/profil/qr`) memakai token QR mentah yang disimpan sementara di sesi PHP (`Session::put('peserta_qr_raw')` saat login QR; tidak disimpan di DB atau log).
  - Ekspor Notulensi memakai `dompdf/dompdf` (`^3.1`) dengan kop surat, daftar hadir terstruktur (`notulensi_hadir`, migrasi `20261216000027`), dan blok TTD Ketua KMM Desa & Sekretaris.
  - **Fase 6:**
  - Layanan WhatsApp (`WaQueue`, `WaGateway`, `WaTemplate`, menu Notifikasi WhatsApp, `bin/wa-kirim.php`, `bin/wa-pengingat.php`) **dipindahkan ke Fase 7** karena penyedia gateway WhatsApp belum ditentukan.
  - Role `pembina_desa` dan `pembina_kelompok` tetap read-only murni (`403` pada seluruh `POST` kecuali `/auth/logout`), termasuk tidak dapat mendaftarkan/menghapus passkey.
  - Reset PIN dan regenerasi QR (akun maupun peserta) mencabut seluruh passkey akun terkait dan mencatatnya ke `audit_logs`.
  - Kebijakan CSP tetap mengizinkan `'unsafe-inline'` pada `script-src`/`style-src` agar skrip inline di view Fase 2–5, Cropper.js, SweetAlert2, dan `html5-qrcode` berjalan tanpa regresi, sambil membatasi seluruh sumber ke `'self'`.

## Migrasi dan data
- `db/migrations/`: 29 file (`20261216000001_create_desa.php` s.d. `20261216000024_create_wa_template.php`, `000025_alter_users_pin_nullable.php`, `000026_alter_event_form_fields_google_form.php`, `000027_create_notulensi_hadir.php`, `20261217000028_create_tabungan_pengajuan.php`, `20261217000029_create_perangkat_login.php`).
- Seeder: `db/seeds/KetuaSeeder.php` (idempoten).
- Variabel `.env`: `APP_ENV`, `APP_URL`, `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DESA_NAMA`, `KETUA_NAMA`, `KETUA_PIN`, `KETUA_QR_TOKEN`, `WA_PROVIDER`, `WA_API_URL`, `WA_API_TOKEN`, `WEBAUTHN_RP_ID`, `WEBAUTHN_RP_NAME`, `WEBAUTHN_ORIGIN`.

## Cara menjalankan dan menguji
```powershell
composer install
npm install
cmd /c npm run build
php vendor/bin/phinx migrate -e development
php vendor/bin/phinx seed:run -s KetuaSeeder -e development
php -S 127.0.0.1:8000 -t public
php tests/run.php
```
- Hasil tes terakhir: **76 lulus, 0 gagal** (`kmm_test` via `TEST_DB_NAME`, transaksi + rollback).

## Masalah diketahui dan utang teknis
- **Audit graf kode (`graphify`):** seluruh endpoint tulis (`POST`) melewati `CsrfMiddleware`, `ReadOnlyPembinaMiddleware`, `auth`/`auth:user`/`auth:peserta`/`guest`, dan `can:<resource>,<ability>` (kecuali `/passkey/*` yang memakai `auth` + validasi pemilik akun); seluruh 20 service penulis Fase 1–6 memanggil `AuditLog::catat()` di dalam `Database::transaction()` tanpa data rahasia.
- Uji kamera langsung (`html5-qrcode`), WebAuthn browser nyata, Cropper.js 3:4, Form Builder dinamis, dan SweetAlert2 di browser belum terotomasi.
- Modul WhatsApp (`WaQueue`, `WaGateway`, `WaTemplate`, `bin/wa-kirim.php`, `bin/wa-pengingat.php`) ditunda ke Fase 7.

## Fase berikutnya
1. **Fase 7 — Notifikasi WhatsApp** (PRD 6.11, 13; `DATABASE.md` tabel 20, 21): `WaQueue::tambah()`, `WaGateway` adapter sesuai penyedia terpilih, `WaTemplate` + `WaTemplateSeeder`, menu Notifikasi WhatsApp (`ketua_desa`), dan skrip cron `bin/wa-kirim.php` + `bin/wa-pengingat.php`.
