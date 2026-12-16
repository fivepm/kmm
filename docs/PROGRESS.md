# PROGRESS

## Status saat ini
- Fase selesai: Fase 1 — Fondasi (16 Desember 2026)
- Fase berikutnya: Fase 2 — Data Master (PRD 13)
- Commit terakhir: `a714276` — Fase 1
- Verifikasi terakhir: `php tests/run.php` lulus 18/18; login QR → PIN → dashboard berjalan di Laragon lokal.

## Riwayat fase
- Fase 1 (16 Desember 2026): Struktur proyek PHP native, 24 migrasi Phinx, seeder ketua dari `.env`, autentikasi QR + PIN dengan kunci/rate limit, matriks hak akses + middleware + helper cakupan, audit log, layout sidebar/navbar peserta, halaman placeholder modul, dan tes regresi tanpa dependensi tambahan.

## Peta kode
- `public/index.php`, `public/.htaccess`, `.htaccess` akar: front controller, rewrite; `.htaccess` akar hanya fallback bila document root mengarah ke akar proyek.
- `app/Core/`: `App` (bootstrap + log error), `Config`, `Env`, `Database` (PDO + transaction nested), `Request`, `Response`, `Session`, `Flash`, `Csrf`, `View`, `Router` (pipeline middleware, auto CSRF, auto read-only pembina), `helpers.php` (`e`, `asset`, `csrf_field`, `icon_svg`, `inisial`).
- `config/`: `app.php` (env/session/debug), `database.php`, `auth.php` (PIN, lock, throttle), `permissions.php` (satu-satunya matriks izin), `menu.php`, `modules.php` (metadata placeholder/pintasan), `routes.php`.
- `app/Middleware/`: `AuthMiddleware`, `GuestMiddleware`, `RoleMiddleware` (`can:resource,ability`), `ReadOnlyPembinaMiddleware` (tolak write pembina; opsi `allow_pembina_write` untuk logout), `CsrfMiddleware` (otomatis semua non-GET).
- `app/Controllers/`: `BaseController` (share principal/settings/flash/CSRF), `AuthController`, `HomeController`, `DashboardController`, `PesertaController`, `PlaceholderController`, `ProfilController`.
- `app/Models/`: `User`, `Peserta`, `LoginAttempt`, `Setting` (PDO prepared statement).
- `app/Services/`:
  - `Access` — baca matriks izin (`can`, `isOwnOnly`, `isPembinaRole`, `roleLabel`).
  - `Scope` — helper cakupan WAJIB: desa = semua kelompok (`kelompokIds() === null`), kelompok = `[kelompok_id]`, peserta = `[]` + `ownPesertaId()`. Gunakan `constrain()`, `assertKelompok()`, `queryKelompok()`.
  - `AuditLog::catat()` — WAJIB untuk semua tambah/ubah/hapus/transaksi; redaksi kunci sensitif; tulis di transaksi DB yang sama dengan aksi.
  - `WaQueue::tambah()` — belum ada (Fase 6); jangan panggil API gateway langsung dari controller/service.
  - `Auth` (principal sesi), `AuthService` (alur QR/PIN/lock), `QrToken` (generate acak + hash SHA-256), `LoginThrottle`, `Menu` (filter menu per role).
- `app/Views/`: `layouts/auth`, `layouts/app_sidebar`, `layouts/app_bottom_nav`; partial `sidebar`, `bottom_nav`, `flash`; halaman `auth/login`, `dashboard/index`, `dashboard/placeholder`, `peserta/beranda`, `profile/show`, `errors/error`.
- `db/migrations/`: 24 file migrasi berurutan sesuai `DATABASE.md`.
- `db/seeds/KetuaSeeder.php`: idempoten; baca `.env`; hash PIN dan QR; cetak token mentah sekali; isi desa, akun ketua, settings awal, audit awal.
- Aset: `resources/css/app.css`, `tailwind.config.js`, `scripts/copy-vendor.mjs`, `package.json`; hasil build lokal di `public/assets/` (CSS, JS, SweetAlert2, html5-qrcode, font). `public/assets/js/app.js` (tema, sidebar, accordion, flash Swal, konfirmasi logout), `public/assets/js/login.js` (scan kamera/upload QR, PIN, panel terkunci).
- `tests/run.php`: runner tes kustom PHP tanpa tambahan dependensi.

## Keputusan dan penyimpangan
- Namespace `App\` → `app/`; router ringan dengan pipeline middleware; peta izin tunggal di `config/permissions.php`.
- Pembina tidak punya akses ke Pengaturan situs (penyesuaian matriks AGENTS atas arahan pengguna Fase 1).
- PIN tepat 6 digit; 5 PIN salah mengunci akun 15 menit; 20 kegagalan per IP dalam 15 menit dibatasi; percobaan sukses/gagal masuk `login_attempts`; login/logout masuk `audit_logs` modul `auth`.
- Reset PIN setelah terkunci baru berupa tombol + arahan menghubungi Ketua KMM Desa; aksi reset aktual menyusul di modul Akun Fase 2.
- Token QR disimpan hanya sebagai hash SHA-256; token mentah tidak pernah masuk DB/log. Pilihan library QR generator ditunda ke Fase 2.
- Sesi memakai cookie `HttpOnly`, `SameSite=Lax`, `Secure` kecuali `APP_ENV=development`; regenerasi session ID + CSRF saat login; logout memakai regenerate + clear isi sesi.
- `dihapus_at` dipakai pada tabel transaksi (`kas_transaksi`, `tabungan_transaksi`) sesuai keputusan soft delete; tabel master memakai `aktif`.
- `WaQueue`, adapter gateway, dan skrip cron belum dibuat (Fase 6).
- Frontend memakai aset lokal tanpa CDN; SweetAlert2 untuk semua notifikasi web.
- `.htaccess` akar ditambahkan sebagai fallback Laragon/document root akar proyek; document root yang disarankan tetap `public/`.

## Migrasi dan data
Migrasi yang sudah ada di `db/migrations/`:
- `20261216000001_create_desa.php`
- `20261216000002_create_kelompok.php`
- `20261216000003_create_users.php`
- `20261216000004_create_peserta.php`
- `20261216000005_create_peserta_foto_request.php`
- `20261216000006_create_kategori_usia.php`
- `20261216000007_create_passkeys.php`
- `20261216000008_create_login_attempts.php`
- `20261216000009_create_events.php`
- `20261216000010_create_event_sesi.php`
- `20261216000011_create_event_kelompok.php`
- `20261216000012_create_event_form_fields.php`
- `20261216000013_create_presensi.php`
- `20261216000014_create_izin.php`
- `20261216000015_create_event_responses.php`
- `20261216000016_create_shodaqoh_kas.php`
- `20261216000017_create_kas_transaksi.php`
- `20261216000018_create_tabungan_transaksi.php`
- `20261216000019_create_notulensi.php`
- `20261216000020_create_notulensi_lampiran.php`
- `20261216000021_create_settings.php`
- `20261216000022_create_audit_logs.php`
- `20261216000023_create_wa_outbox.php`
- `20261216000024_create_wa_template.php`

- Seeder: `db/seeds/KetuaSeeder.php` (satu-satunya seeder saat ini).
- Variabel `.env` yang dibutuhkan (nama saja): `APP_ENV`, `APP_URL`, `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DESA_NAMA`, `KETUA_NAMA`, `KETUA_PIN`, `KETUA_QR_TOKEN`, `WA_PROVIDER`, `WA_API_URL`, `WA_API_TOKEN`, `WEBAUTHN_RP_ID`, `WEBAUTHN_RP_NAME`, `WEBAUTHN_ORIGIN`.

## Cara menjalankan dan menguji
```powershell
composer install
npm install
cmd /c npm run build
# siapkan database MySQL + salin .env.example menjadi .env, isi variabel yang diperlukan
php vendor/bin/phinx migrate -e development
php vendor/bin/phinx seed:run -s KetuaSeeder -e development
# lokal: arahkan document root ke public/ (mis. vhost Laragon) atau andalkan .htaccess akar
php -S 127.0.0.1:8000 -t public
php tests/run.php
```
- Tes memakai database `kmm_test` lewat override env `TEST_DB_NAME` (default `kmm_test`); migrasi dan seeder harus sudah dijalankan di DB tes sebelum `php tests/run.php`. Fixture tes dibungkus transaksi + rollback.
- Hasil tes terakhir: **18 lulus, 0 gagal**.
- `APP_ENV=development` memungkinkan cookie tanpa `Secure` untuk HTTP lokal; produksi wajib HTTPS dan `APP_ENV=production`.

## Masalah diketahui dan utang teknis
- Reset PIN belum mengubah PIN; hanya mengarahkan ke Ketua KMM Desa (menunggu modul Akun Fase 2).
- Tampilan QR pribadi, cetak QR, dan passkey WebAuthn masih placeholder (Fase 2/6).
- Seluruh modul selain dashboard/profil/beranda masih halaman placeholder yang sudah dijaga middleware role.
- `WaQueue`, `WaGateway`, `WaTemplate`, dan skrip cron (`bin/wa-kirim.php`, `bin/wa-pengingat.php`, `bin/presensi-tutup.php`, backup) belum dibuat.
- Belum ada generator QR internal; untuk uji lokal QR dibuat di luar aplikasi.
- Log runtime `storage/logs/app.log`, `.env`, `vendor`, `node_modules`, dan file di `storage/uploads/` tidak boleh di-commit.

## Fase berikutnya
Fase 2 — Data Master (PRD 13), mengacu ke PRD 6.1–6.3, PRD 6.2, AGENTS.md matriks akses, dan `DATABASE.md`:
- Kelompok (`DATABASE.md` tabel 2): CRUD ketua desa, R own untuk kelompok; pakai `Scope::assertKelompok()`.
- Peserta (`DATABASE.md` tabel 4, 4a, 4b): CRUD sesuai role, filter kategori usia, query usia memakai pola tabel 4b, foto wajib 3x4 dengan Cropper.js + validasi rasio/ukuran/MIME di server, penyajian foto lewat controller berizin, normalisasi nomor WA ke `62xxxxxxxxxx`.
- Kategori usia (`DATABASE.md` tabel 4b): CRUD ketua desa, validasi rentang tidak tumpang tindih.
- Akun non-peserta (`DATABASE.md` tabel 3): CRUD ketua desa, validasi cakupan `kelompok_id`, reset PIN, ganti/regenerasi QR.
- Pengaturan situs (`DATABASE.md` tabel 18): nama web, logo, QRIS; pembina tanpa akses, peserta hanya baca sesuai matriks; upload aman di `storage/uploads`.
- Cetak QR peserta/akun: putuskan library QR lokal tanpa CDN/API eksternal; token mentah hanya ditampilkan saat generate.
- Ganti route placeholder di `config/routes.php` dengan controller nyata; pertahankan middleware role, CSRF, `AuditLog::catat()`, dan SweetAlert2. Tambahkan tes akses/cakupan untuk endpoint baru dan jangan commit `.env` atau file upload.
