# PROGRESS

## Status saat ini
- Fase selesai: Fase 4 (Bagian Event Besar) (16 Desember 2026)
- Fase berikutnya: Fase 4 (Notulensi Musyawarah) & Fase 5 (Keuangan) (PRD 13)
- Commit terakhir: `b8b1ae7` — `feat(fase-4): event besar, multi-sesi, form builder ala google form, shodaqoh event, dan ekspor csv` (sebelum pembaruan PROGRESS.md ini)
- Verifikasi terakhir: `php tests/run.php` lulus 46/46; `php bin/presensi-tutup.php` sukses.

## Riwayat fase
- Fase 1 (16 Desember 2026): Struktur PHP native, 25 migrasi Phinx awal, `KetuaSeeder`, autentikasi QR + PIN, matriks hak akses, middleware, `Scope`, `AuditLog::catat()`, layout sidebar/navbar peserta, dan runner tes.
- Fase 2 (16 Desember 2026): Data Master lengkap — Kelompok, Peserta (usia & kategori usia query `DATABASE.md` 4b, normalisasi WA), Foto 3:4 (Cropper.js + server 600x800 + permohonan ganti foto), Kategori Usia, Akun non-peserta (PIN saat login pertama), Pengaturan Situs, dan QR lokal.
- Fase 3 (16 Desember 2026): Pengajian Rutin, Presensi QR (`html5-qrcode` + SweetAlert2 tanpa refresh, jendela dari `settings`, input manual, rekap), Perizinan pengajian rutin, cron alpa otomatis `bin/presensi-tutup.php`, dan navbar bawah peserta.
- Fase 4 — Event Besar (16 Desember 2026): CRUD Event Besar (`ketua_desa`/`sekretaris_desa`), multi-sesi presensi, Form Builder ala Google Form (`semua`/`hadir`/`izin`, tipe `teks`/`radio`/`pilihan`/`file`/`link`), form respons peserta (tunai wajib nama penerima; QRIS wajib upload bukti TF; izin tanpa shodaqoh & otomatis izin di semua sesi), konfirmasi shodaqoh terpisah oleh `bendahara_desa`, rekap terfilter `Scope`, dan ekspor CSV UTF-8 BOM anti-injection.

## Peta kode
*(Berdasarkan graf kode `graphify-out/graph.json`: 2.489 node, 6.308 edge, 171 komunitas)*
- `public/index.php`, `public/.htaccess`, `.htaccess` akar: front controller & rewrite.
- `app/Core/`: `App`, `Config`, `Env`, `Database`, `Request`, `Response`, `Session`, `Flash`, `Csrf`, `View`, `Router` (auto CSRF & read-only pembina), `helpers.php` (`e`, `asset`, `csrf_field`, `icon_svg`, `inisial`).
- `config/`: `app.php` (`Asia/Jakarta`), `database.php`, `auth.php`, `permissions.php` (matriks izin tunggal), `menu.php`, `modules.php`, `routes.php`.
- `app/Middleware/`: `AuthMiddleware`, `GuestMiddleware`, `RoleMiddleware` (`can:resource,ability`), `ReadOnlyPembinaMiddleware`, `CsrfMiddleware`.
- `app/Controllers/`: `BaseController`, `AuthController`, `HomeController`, `DashboardController`, `BerandaController`, `KelompokController`, `KategoriUsiaController`, `PesertaController`, `FotoController`, `FotoRequestController`, `AkunController`, `PengaturanController`, `EventRutinController`, `EventBesarController`, `EventResponseController`, `PresensiController`, `IzinController`, `EventPesertaController`, `PlaceholderController`, `ProfilController`.
- `app/Models/`: `User`, `Peserta`, `Kelompok`, `KategoriUsia`, `FotoRequest`, `LoginAttempt`, `Setting`, `Event`, `EventSesi`, `EventFormField`, `EventResponse`, `Presensi`, `Izin`.
- `app/Services/`:
  - `Access` (`canPrincipal`, `isPembinaRole`, `roleLabel`).
  - `Scope` — helper cakupan WAJIB: `constrain()`, `assertKelompok()`, `allowsKelompok()`, `ownPesertaId()`.
  - `AuditLog::catat()` — WAJIB untuk semua tulis/transaksi/ekspor dalam `Database::transaction()`; redaksi kunci sensitif.
  - `WaQueue::tambah()` — belum ada (Fase 6).
  - Lainnya: `Auth`, `AuthService`, `QrToken`, `LoginThrottle`, `Menu`, `KelompokService`, `KategoriUsiaService`, `PesertaService`, `AkunService`, `PengaturanService`, `FotoService`, `FotoRequestService`, `UploadGambar`, `NomorWa`, `QrCode`, `EventRutinService`, `EventBesarService`, `EventResponseService`, `EventRekapExportService`, `PresensiService`, `IzinService`, `PresensiTutupService`, `ValidasiException`.
- `app/Views/`: `layouts/{auth,app_sidebar,app_bottom_nav}`, `partials/{sidebar,bottom_nav,flash}`, halaman `auth/`, `dashboard/`, `peserta/`, `kelompok/`, `kategori_usia/`, `akun/`, `foto/`, `pengaturan/`, `event/` (rutin + besar + form builder), `presensi/`, `izin/`, `profile/`, `errors/`.
- `bin/presensi-tutup.php`: cron 5 menit untuk alpa otomatis setelah sesi selesai.
- `public/assets/js/`: `app.js`, `login.js`, `crop.js`, `presensi-scan.js`.
- `tests/run.php`: runner tes PHP kustom (46 tes).

## Keputusan dan penyimpangan
- `users.pin_hash` nullable (`20261216000025`): akun baru/reset membuat PIN sendiri saat login pertama lewat `/auth/pin-baru`.
- Impor CSV peserta (PRD 6.3) dilewati karena konflik foto wajib rasio 3:4.
- Pengaturan situs hanya mendukung unggah/ganti ulang logo dan QRIS (tanpa hapus).
- `event_form_fields` diperluas (`20261216000026`) dengan kolom `bagian` (`semua`, `hadir`, `izin`), `deskripsi`, serta tipe `radio` dan `file` untuk mendukung Form Builder ala Google Form; dibuat terpisah setelah pembuatan event (saat tambah event hanya mengatur tanggal/jam mulai–selesai tanpa nominal shodaqoh).
- Saat peserta memilih `izin` pada event besar, nominal shodaqoh tidak diinput (`0`, metode `NULL`) dan sistem otomatis mencatat status `izin` di semua sesi event tersebut (batal bila diubah ke `hadir`, kecuali sesi yang sudah memiliki presensi nyata).
- Shodaqoh tunai peserta mewajibkan `nama_penerima`, sedangkan QRIS mewajibkan unggahan `bukti_transfer` (disimpan privat di `storage/uploads/event_form/` dan diakses lewat `/event/besar/{id}/berkas/{responseId}/{fieldId}`).
- Pengaturan form, `nominal_shodaqoh_min`, dan `target` event besar dikunci setelah ada respons peserta.

## Migrasi dan data
- `db/migrations/`: 26 file (`20261216000001_create_desa.php` s.d. `20261216000024_create_wa_template.php`, `20261216000025_alter_users_pin_nullable.php`, `20261216000026_alter_event_form_fields_google_form.php`).
- Seeder: `db/seeds/KetuaSeeder.php` (idempoten; desa, akun ketua, dan `settings` awal).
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
- Hasil tes terakhir: **46 lulus, 0 gagal** (`kmm_test` via `TEST_DB_NAME`, transaksi + rollback).

## Masalah diketahui dan utang teknis
- **Audit graf kode (`graphify`):**
  - (a) Seluruh endpoint tulis (`POST`) pada Fase 1–4 melewati `CsrfMiddleware`, `ReadOnlyPembinaMiddleware`, dan `auth` + `can:<resource>,<ability>`, serta penegakan cakupan lewat `Scope::for($principal)` / `Event::bolehDiaksesScope()` / `Event::isTargetKelompok()`.
  - (b) Seluruh service penulis data (termasuk `EventBesarService`, `EventResponseService`, `EventRekapExportService`) memanggil `AuditLog::catat()` di dalam transaksi DB tanpa menyertakan PIN atau token QR.
- Uji kamera langsung (`html5-qrcode`), Cropper.js 3:4, Form Builder dinamis, dan SweetAlert2 di browser belum terotomasi (perlu verifikasi manual).
- Modul Notulensi, Keuangan (Kas Desa, Tabungan, Shodaqoh Kas), WhatsApp (`WaQueue`, `WaGateway`, `WaTemplate`), Log Aktivitas, dan Passkey WebAuthn masih placeholder/belum dibuat.

## Fase berikutnya
1. **Sisa Fase 4 — Notulensi Musyawarah** (PRD 6.7, 13; `DATABASE.md` tabel 16, 17): CRUD `sekretaris_desa`, baca `ketua_desa`, serta lampiran privat di `storage/uploads/` (`notulensi_lampiran`).
2. **Fase 5 — Keuangan** (PRD 6.8, 13; `DATABASE.md` tabel 13, 14, 15): Kas desa (`bentuk` cash/saldo, soft delete `dihapus_at`), Tabungan peserta (pencarian peserta khusus modul tabungan, saldo tidak boleh negatif), dan Shodaqoh kas (input langsung bendahara atau konfirmasi pengajuan peserta yang otomatis membuat `kas_transaksi` dalam satu transaksi DB).
3. **Fase 6 — WhatsApp, Log Aktivitas, Passkey WebAuthn** (PRD 5.3, 6.11, 13; `DATABASE.md` tabel 5, 19, 20, 21).
