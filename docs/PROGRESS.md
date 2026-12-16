# PROGRESS

## Status saat ini
- Fase selesai: Fase 3 — Pengajian (16 Desember 2026)
- Fase berikutnya: Fase 4 — Event Besar & Notulensi (PRD 13)
- Commit terakhir: `1b2eaf3` — `feat(fase-3): jadwal pengajian rutin, presensi QR/manual, izin, alpa otomatis, dan animasi login` (sebelum pembaruan PROGRESS.md ini)
- Verifikasi terakhir: `php tests/run.php` lulus 37/37; `php bin/presensi-tutup.php` sukses.

## Riwayat fase
- Fase 1 (16 Desember 2026): Struktur PHP native, 24 migrasi Phinx, `KetuaSeeder`, autentikasi QR + PIN, matriks hak akses, middleware, helper `Scope`, `AuditLog::catat()`, layout sidebar/navbar peserta, dan runner tes.
- Fase 2 (16 Desember 2026): Data Master lengkap — Kelompok, Peserta (usia & kategori usia di query `DATABASE.md` 4b, normalisasi WA), Foto 3:4 (Cropper.js + server 600x800 + permohonan ganti foto), Kategori Usia, Akun non-peserta (buat PIN saat login pertama), Pengaturan Situs, dan QR lokal (`endroid/qr-code`).
- Fase 3 (16 Desember 2026): Pengajian Rutin (status awal `draft`, buka/tutup, 1 `event_sesi` otomatis), Presensi QR (`html5-qrcode` + SweetAlert2 tanpa refresh, jendela dari `settings`, input manual cadangan, rekap per event/sesi/peserta), Perizinan pengajian rutin, cron alpa otomatis `bin/presensi-tutup.php`, navbar bawah peserta (Beranda, Event, Izin, Tabungan placeholder, Profil/QR), serta animasi login & cache-busting aset.

## Peta kode
*(Berdasarkan graf kode `graphify-out/graph.json`: 161 file kode, 2.355 node, 5.569 edge, 169 komunitas)*
- `public/index.php`, `public/.htaccess`, `.htaccess` akar: front controller & rewrite.
- `app/Core/`: `App`, `Config`, `Env`, `Database`, `Request`, `Response`, `Session`, `Flash`, `Csrf`, `View`, `Router` (auto CSRF & read-only pembina), `helpers.php` (`e`, `asset` dengan `?v=filemtime`, `csrf_field`, `icon_svg`, `inisial`).
- `config/`: `app.php` (timezone `Asia/Jakarta`), `database.php`, `auth.php`, `permissions.php` (matriks izin tunggal), `menu.php`, `modules.php`, `routes.php`.
- `app/Middleware/`: `AuthMiddleware`, `GuestMiddleware`, `RoleMiddleware` (`can:resource,ability`), `ReadOnlyPembinaMiddleware`, `CsrfMiddleware`.
- `app/Controllers/`: `BaseController`, `AuthController`, `HomeController`, `DashboardController`, `BerandaController`, `KelompokController`, `KategoriUsiaController`, `PesertaController`, `FotoController`, `FotoRequestController`, `AkunController`, `PengaturanController`, `EventRutinController`, `PresensiController`, `IzinController`, `EventPesertaController`, `PlaceholderController`, `ProfilController`.
- `app/Models/`: `User`, `Peserta`, `Kelompok`, `KategoriUsia`, `FotoRequest`, `LoginAttempt`, `Setting`, `Event`, `EventSesi`, `Presensi`, `Izin`.
- `app/Services/`:
  - `Access` (`canPrincipal`, `isPembinaRole`, `roleLabel`).
  - `Scope` — helper cakupan WAJIB: desa (`kelompokIds() === null`), kelompok (`[kelompok_id]`), peserta (`ownPesertaId()`). Pakai `constrain()`, `assertKelompok()`, `allowsKelompok()`.
  - `AuditLog::catat()` — WAJIB untuk semua tulis/transaksi dalam `Database::transaction()`; redaksi kunci sensitif.
  - `WaQueue::tambah()` — belum ada (Fase 6).
  - Lainnya: `Auth`, `AuthService`, `QrToken`, `LoginThrottle`, `Menu`, `KelompokService`, `KategoriUsiaService`, `PesertaService`, `AkunService`, `PengaturanService`, `FotoService`, `FotoRequestService`, `UploadGambar`, `NomorWa`, `QrCode`, `EventRutinService`, `PresensiService`, `IzinService`, `PresensiTutupService`, `ValidasiException`.
- `app/Views/`: `layouts/{auth,app_sidebar,app_bottom_nav}`, `partials/{sidebar,bottom_nav,flash}`, halaman `auth/`, `dashboard/`, `peserta/`, `kelompok/`, `kategori_usia/`, `akun/`, `foto/`, `pengaturan/`, `event/`, `presensi/`, `izin/`, `profile/`, `errors/`.
- `bin/presensi-tutup.php`: skrip cron 5 menit untuk alpa otomatis setelah sesi selesai.
- `public/assets/js/`: `app.js`, `login.js` (SweetAlert2 animasi berhasil login), `crop.js`, `presensi-scan.js`.
- `tests/run.php`: runner tes PHP kustom (37 tes).

## Keputusan dan penyimpangan
- `users.pin_hash` nullable (`20261216000025`): akun baru/reset membuat PIN sendiri saat login pertama lewat `/auth/pin-baru`.
- Impor CSV peserta (PRD 6.3) dilewati karena konflik foto wajib rasio 3:4.
- Pengaturan situs hanya mendukung unggah/ganti ulang logo dan QRIS (tanpa hapus).
- Jadwal pengajian rutin dibuat dengan status awal `draft` dan dibuka manual ke `terbuka` oleh `ketua_desa`/`sekretaris_desa`; jadwal yang sudah memiliki presensi atau izin dikunci dari pengubahan waktu/target (hanya dapat ditutup ke `ditutup`).
- Endpoint `/presensi/foto/{id}` dan `/presensi/scan/{id}/cari-peserta` disediakan khusus `divisi_presensi` (`can:presensi,C`) untuk konfirmasi foto scan dan input manual tanpa membuka menu/biodata peserta.
- Izin hanya dapat diajukan peserta pada event rutin `terbuka` sebelum `selesai_at` dan sebelum presensi tercatat.

## Migrasi dan data
- `db/migrations/`: 25 file (`20261216000001_create_desa.php` s.d. `20261216000024_create_wa_template.php` + `20261216000025_alter_users_pin_nullable.php`).
- Seeder: `db/seeds/KetuaSeeder.php` (idempoten; mengisi desa, akun ketua, dan `settings` awal termasuk `presensi_buka_menit=15`, `presensi_toleransi_menit=15`).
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
php bin/presensi-tutup.php
```
- Hasil tes terakhir: **37 lulus, 0 gagal** (`kmm_test` via `TEST_DB_NAME`, transaksi + rollback).

## Masalah diketahui dan utang teknis
- **Audit graf kode (`graphify`):**
  - (a) Seluruh endpoint tulis (`POST`) pada Fase 1–3 melewati `CsrfMiddleware`, `ReadOnlyPembinaMiddleware`, dan `auth` + `can:<resource>,<ability>`, serta penegakan cakupan lewat `Scope::for($principal)`.
  - (b) Seluruh service penulis data (termasuk `EventRutinService`, `PresensiService`, `IzinService`, `PresensiTutupService`) memanggil `AuditLog::catat()` di dalam transaksi DB tanpa menyertakan PIN atau token QR.
- Uji kamera langsung (`html5-qrcode`), Cropper.js 3:4, dan SweetAlert2 di browser belum terotomasi (perlu verifikasi manual).
- Modul Event Besar, Notulensi, Keuangan, WhatsApp (`WaQueue`, `WaGateway`, `WaTemplate`), Log Aktivitas, dan Passkey WebAuthn masih placeholder/belum dibuat (Fase 4–6).

## Fase berikutnya
Fase 4 — Event Besar & Notulensi (PRD 13):
- Event Besar (PRD 6.4B, 6.5, 8.3; `DATABASE.md` tabel 7, 7a, 8, 9, 10, 12): CRUD `ketua_desa`/`sekretaris_desa`, multi-sesi presensi, kolom tambahan (`event_form_fields`), form respons & pilihan metode shodaqoh peserta sebelum `deadline_form` (`event_responses`), konfirmasi shodaqoh event oleh bendahara, serta integrasi presensi QR multi-sesi + ekspor CSV.
- Notulensi Musyawarah (PRD 6.7; `DATABASE.md` tabel 16, 17): CRUD `sekretaris_desa`, baca `ketua_desa`, serta lampiran privat di `storage/uploads/`.
- Perhatikan: jaga jumlah sesi event besar agar tidak bisa dikurangi bila sesi yang dihapus sudah memiliki presensi (`DATABASE.md` aturan 3a), dan pastikan `PresensiTutupService` menghormati respons `izin` pada event besar.
