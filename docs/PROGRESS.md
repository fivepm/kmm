# PROGRESS

## Status saat ini
- Fase selesai: Fase 2 — Data Master (16 Desember 2026)
- Fase berikutnya: Fase 3 — Pengajian (PRD 13)
- Commit terakhir: `e8bcd04` — tes Fase 2 (sebelum pembaruan PROGRESS.md ini)
- Verifikasi terakhir: `php tests/run.php` lulus 32/32; migrasi dari database kosong (25 migrasi + `KetuaSeeder`) berhasil.

## Riwayat fase
- Fase 1 (16 Desember 2026): Struktur proyek PHP native, 24 migrasi Phinx, seeder ketua dari `.env`, autentikasi QR + PIN dengan kunci/rate limit, matriks hak akses + middleware + helper cakupan, audit log, layout sidebar/navbar peserta, halaman placeholder modul, dan tes regresi tanpa dependensi tambahan.
- Fase 2 (16 Desember 2026): Modul Data Master lengkap — Kelompok, Peserta (usia & kategori usia di query, normalisasi WA, audit log perubahan parsial), Foto Peserta 3:4 (Cropper.js lokal + validasi rasio/resize 600x800 server + permohonan ganti foto), Kategori Usia (validasi tumpang tindih + deteksi celah), Akun non-peserta (reset PIN, regenerasi QR, proteksi ketua desa terakhir, alur buat PIN saat login pertama), Pengaturan Situs (nama web, logo, QRIS via controller privat), dan Cetak QR lokal (`endroid/qr-code`).

## Peta kode
*(Diperbarui berdasarkan graf kode `graphify-out/GRAPH_REPORT.md`: 142 file, 2.209 node, 4.908 edge, 148 komunitas)*
- `public/index.php`, `public/.htaccess`, `.htaccess` akar: front controller, rewrite; `.htaccess` akar hanya fallback bila document root mengarah ke akar proyek.
- `app/Core/`: `App` (bootstrap + log error), `Config`, `Env`, `Database` (PDO + transaction nested), `Request`, `Response`, `Session`, `Flash`, `Csrf`, `View`, `Router` (pipeline middleware, auto CSRF, auto read-only pembina), `helpers.php` (`e`, `asset`, `csrf_field`, `icon_svg`, `inisial`).
- `config/`: `app.php` (env/session/debug), `database.php`, `auth.php` (PIN, lock, throttle), `permissions.php` (satu-satunya matriks izin), `menu.php`, `modules.php` (metadata placeholder/pintasan), `routes.php`.
- `app/Middleware/`: `AuthMiddleware`, `GuestMiddleware`, `RoleMiddleware` (`can:resource,ability`), `ReadOnlyPembinaMiddleware` (tolak write pembina; opsi `allow_pembina_write` untuk logout), `CsrfMiddleware` (otomatis semua non-GET).
- `app/Controllers/`: `BaseController`, `AuthController` (QR, PIN, buat PIN awal, logout), `HomeController`, `DashboardController`, `BerandaController` (beranda peserta), `KelompokController`, `KategoriUsiaController`, `PesertaController`, `FotoController` (penyajian privat foto peserta, berkas pending, QRIS), `FotoRequestController` (permohonan ganti foto), `AkunController`, `PengaturanController` (situs, logo, QRIS), `PlaceholderController`, `ProfilController`.
- `app/Models/`: `User`, `Peserta` (query usia & kategori usia `DATABASE.md` 4b + filter/paginasi), `Kelompok`, `KategoriUsia`, `FotoRequest`, `LoginAttempt`, `Setting` (PDO prepared statement).
- `app/Services/`:
  - `Access` — baca matriks izin (`can`, `isOwnOnly`, `isPembinaRole`, `roleLabel`).
  - `Scope` — helper cakupan WAJIB: desa = semua kelompok (`kelompokIds() === null`), kelompok = `[kelompok_id]`, peserta = `[]` + `ownPesertaId()`. Gunakan `constrain()`, `assertKelompok()`, `queryKelompok()`.
  - `AuditLog::catat()` — WAJIB untuk semua tambah/ubah/hapus/transaksi; redaksi kunci sensitif; tulis di transaksi DB yang sama dengan aksi.
  - `WaQueue::tambah()` — belum ada (Fase 6); jangan panggil API gateway langsung dari controller/service.
  - `Auth`, `AuthService`, `QrToken`, `LoginThrottle`, `Menu`.
  - Layanan Fase 2: `KelompokService`, `KategoriUsiaService`, `PesertaService`, `AkunService`, `PengaturanService`, `FotoService`, `FotoRequestService`, `UploadGambar`, `NomorWa`, `QrCode` (`endroid/qr-code`), `ValidasiException`.
- `app/Views/`: `layouts/auth`, `layouts/app_sidebar`, `layouts/app_bottom_nav`; partial `sidebar`, `bottom_nav`, `flash`; halaman `auth/login`, `dashboard/index`, `dashboard/placeholder`, `peserta/{beranda,index,form,show,qr,qr-aksi}`, `kelompok/{index,form}`, `kategori_usia/{index,form}`, `akun/{index,form,qr}`, `foto/{index,peserta}`, `pengaturan/{situs,qris}`, `profile/show`, `errors/error`.
- `db/migrations/`: 25 file migrasi berurutan sesuai `DATABASE.md` + `alter_users_pin_nullable`.
- `db/seeds/KetuaSeeder.php`: idempoten; baca `.env`; hash PIN dan QR; cetak token mentah sekali; isi desa, akun ketua, settings awal, audit awal.
- Aset: `resources/css/app.css`, `tailwind.config.js`, `scripts/copy-vendor.mjs`, `package.json`; hasil build lokal di `public/assets/` (CSS, JS, SweetAlert2, html5-qrcode, Cropper.js, font). `public/assets/js/app.js` (tema, sidebar, accordion, flash Swal, konfirmasi logout & `data-confirm`), `public/assets/js/login.js` (scan kamera/upload QR, PIN, buat PIN awal, panel terkunci), `public/assets/js/crop.js` (Cropper.js 3:4 -> 600x800).
- `tests/run.php`: runner tes kustom PHP tanpa tambahan dependensi.

## Keputusan dan penyimpangan
- Namespace `App\` → `app/`; router ringan dengan pipeline middleware; peta izin tunggal di `config/permissions.php`.
- Pembina tidak punya akses ke Pengaturan situs (penyesuaian matriks AGENTS atas arahan pengguna Fase 1).
- PIN tepat 6 digit; 5 PIN salah mengunci akun 15 menit; 20 kegagalan per IP dalam 15 menit dibatasi; percobaan sukses/gagal masuk `login_attempts`; login/logout masuk `audit_logs` modul `auth`.
- **Penyimpangan Fase 2 (`pin_hash` nullable & buat PIN saat login pertama)**: kolom `users.pin_hash` diubah menjadi nullable (`20261216000025_alter_users_pin_nullable.php` dan `DATABASE.md`). Akun baru dari modul Akun serta akun yang di-reset PIN-nya tidak diberi PIN oleh pengurus; pengguna membuat PIN 6 digit sendiri saat login pertama lewat `/auth/pin-baru` (hanya berlaku sekali selama `pin_hash` masih `NULL`).
- **Impor CSV peserta ditunda/dilewati**: fitur opsional impor CSV di PRD 6.3 dilewati pada Fase 2 karena berkonflik dengan aturan foto wajib rasio 3:4.
- **Pengaturan situs**: tidak ada aksi hapus logo atau hapus QRIS; hanya unggah/ganti ulang.
- Token QR disimpan hanya sebagai hash SHA-256; token mentah tidak pernah masuk DB/log. Generator QR memakai `endroid/qr-code` (^6.0) lokal tanpa CDN/API eksternal, dan crop foto memakai `cropperjs` (^1.6.2) lokal.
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
- `20261216000025_alter_users_pin_nullable.php`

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
- Hasil tes terakhir: **32 lulus, 0 gagal**.
- `APP_ENV=development` memungkinkan cookie tanpa `Secure` untuk HTTP lokal; produksi wajib HTTPS dan `APP_ENV=production`.

## Masalah diketahui dan utang teknis
- **Audit graf kode (`graphify`)**:
  - (a) Seluruh endpoint tulis (`POST`) pada Fase 1–2 melewati `CsrfMiddleware`, `ReadOnlyPembinaMiddleware`, dan middleware `auth`/`can:<resource>,<ability>` (kecuali rute autentikasi tamu dan `/auth/logout` yang memang mengizinkan `allow_pembina_write`), serta penegakan cakupan lewat `Scope::for($principal)` di modul Kelompok, Peserta, Foto, dan Permohonan Foto.
  - (b) Seluruh service yang menulis data (`AkunService`, `AuthService`, `FotoRequestService`, `KategoriUsiaService`, `KelompokService`, `PengaturanService`, `PesertaService`) memanggil `AuditLog::catat()` di dalam transaksi DB tanpa menyimpan `pin_hash`, hash token QR, atau token mentah.
- Uji visual/interaktif browser (Cropper.js 3:4, cetak QR, SweetAlert2) belum dijalankan otomatis dan perlu verifikasi manual.
- Passkey WebAuthn masih placeholder (Fase 6).
- Modul Pengajian, Event Besar, Notulensi, Keuangan, WhatsApp (`WaQueue`, `WaGateway`, `WaTemplate`), Log Aktivitas, dan skrip cron masih placeholder / belum dibuat (Fase 3–6).
- Log runtime `storage/logs/app.log`, `.env`, `vendor`, `node_modules`, `graphify-out/`, dan file di `storage/uploads/` tidak boleh di-commit.

## Fase berikutnya
Fase 3 — Pengajian (PRD 13), mengacu ke PRD 6.4–6.6, 6.9, `AGENTS.md` (aturan halaman scan presensi Divisi Presensi), dan `DATABASE.md` tabel 7–11:
- Jadwal Pengajian Rutin (CRUD ketua/sekretaris desa, 1 sesi otomatis per jadwal).
- Presensi QR Divisi Presensi (pilih event/sesi dalam jendela waktu, scan AJAX tanpa refresh, status `hadir`/`terlambat` dari `settings`, foto minimal saat scan, fallback input manual).
- Perizinan peserta (ajukan izin rutin oleh peserta, setujui/tolak oleh ketua desa/divisi administrasi dengan pencatatan ke `presensi`).
- Dashboard peserta (riwayat presensi, status izin, profil).
