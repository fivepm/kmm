# Panduan Deploy Shared Hosting — Aplikasi Manajemen KMM

Dokumen ini berisi langkah pemasangan, konfigurasi cron, cadangan & pemulihan database, serta checklist pasca-deploy di shared hosting (PHP 8.1+, MySQL/MariaDB, HTTPS).

---

## 1. Prasyarat Server

- PHP `>= 8.1` dengan ekstensi: `pdo_mysql`, `openssl`, `mbstring`, `json`, `gd`, `fileinfo`, `intl`, `zlib`.
- MySQL `>= 5.7` atau MariaDB `>= 10.3`.
- Akses SSH, Composer, dan Cron Job di panel hosting (cPanel / DirectAdmin / CyberPanel).
- Sertifikat SSL aktif (**HTTPS wajib** untuk kamera pemindai QR dan Passkey WebAuthn).

---

## 2. Langkah Deploy Awal

1. **Unggah atau clone kode** ke folder aplikasi di luar `public_html` (mis. `/home/user/kmm-app`).
2. **Arahkan Document Root** domain/subdomain langsung ke folder `public/` (mis. `/home/user/kmm-app/public`).
   - Jika hosting memaksa memakai `public_html`, ubah `public_html` menjadi symlink ke `public/` atau letakkan isi `public/` di `public_html` dengan penyesuaian path di `index.php`. File `.htaccess` di root tetap memblokir akses langsung ke `.env`, `app/`, `bin/`, `config/`, `db/`, `storage/`, dan `vendor/`.
3. **Pasang dependensi produksi:**
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
4. **Buat file `.env`** dari `.env.example` dan isi seluruh variabel berikut (jangan pernah commit `.env` ke Git):
   ```dotenv
   APP_ENV=production
   APP_URL=https://domain-anda.id
   DB_HOST=localhost
   DB_NAME=
   DB_USER=
   DB_PASS=
   DESA_NAMA=
   KETUA_NAMA=
   KETUA_PIN=
   KETUA_QR_TOKEN=
   WA_PROVIDER=syncraft
   WA_API_URL=https://api.getsyncraft.com/v1
   WA_API_TOKEN=
   WA_BATCH=10
   WA_JEDA_MIN=3
   WA_JEDA_MAX=6
   WEBAUTHN_RP_ID=domain-anda.id
   WEBAUTHN_RP_NAME=
   WEBAUTHN_ORIGIN=https://domain-anda.id
   ```
   - `KETUA_QR_TOKEN` boleh dikosongkan agar digenerate otomatis saat seeder dijalankan.
   - `WEBAUTHN_RP_ID` diisi domain tanpa protokol/port (mis. `kmm.desa.id`), dan `WEBAUTHN_ORIGIN` diisi URL lengkap dengan `https://` tanpa garis miring di akhir.
   - `WA_PROVIDER` diisi `syncraft` di produksi (atau `log` untuk uji lokal). `WA_API_TOKEN` diisi API key dari penyedia, sedangkan `WA_BATCH`, `WA_JEDA_MIN`, dan `WA_JEDA_MAX` mengatur batas batch dan jeda antar pesan.
5. **Atur izin folder `storage/`** agar dapat ditulis oleh PHP (umumnya `0750` atau `0755`):
   ```bash
   chmod -R 750 storage
   ```
   Pastikan subfolder berikut ada dan writable:
   - `storage/logs`
   - `storage/backups`
   - `storage/uploads/peserta`, `storage/uploads/peserta_pending`, `storage/uploads/logo`, `storage/uploads/qris`, `storage/uploads/notulensi`, `storage/uploads/bukti`
6. **Jalankan migrasi database:**
   ```bash
   php vendor/bin/phinx migrate -e production
   ```
7. **Jalankan seeder akun Ketua KMM Desa dan template WhatsApp:**
   ```bash
   php vendor/bin/phinx seed:run -s KetuaSeeder -e production
   php vendor/bin/phinx seed:run -s WaTemplateSeeder -e production
   ```
   - Catat/cetak token QR mentah Ketua KMM Desa yang tampil sekali di terminal.
   - Setelah `KetuaSeeder` berhasil, hapus atau kosongkan `KETUA_PIN` dan `KETUA_QR_TOKEN` di `.env`, lalu minta Ketua KMM Desa login dan mengganti PIN bila perlu.
   - Uji koneksi WhatsApp ke nomor Anda sendiri sebelum mengaktifkan saklar global:
     ```bash
     php bin/wa-tes.php 0812xxxxxxxx "Uji koneksi WhatsApp KMM"
     ```
     (Ketik `ya` saat diminta konfirmasi.)

---

## 3. Pengaturan Cron Job

Tambahkan cron berikut di panel hosting (ganti `/path/ke/app` dengan path absolut aplikasi, dan pastikan binary `php` sesuai versi PHP 8.1+):

```cron
# 1. Tutup sesi presensi & proses alpa otomatis (setiap 5 menit)
*/5 * * * * php /path/ke/app/bin/presensi-tutup.php >> /path/ke/app/storage/logs/cron.log 2>&1

# 2. Cadangan database harian pukul 02:00 WIB (retensi 14 file terbaru)
0 2 * * * php /path/ke/app/bin/backup.php >> /path/ke/app/storage/logs/cron.log 2>&1

# 3. Pembersihan log percobaan login (> 30 hari) harian pukul 03:00 WIB
0 3 * * * php /path/ke/app/bin/cleanup-login-attempts.php >> /path/ke/app/storage/logs/cron.log 2>&1

# 4. Kirim antrean WhatsApp (setiap menit)
* * * * * php /path/ke/app/bin/wa-kirim.php >> /path/ke/app/storage/logs/cron.log 2>&1

# 5. Jadwalkan pengingat event dan deadline form H-n (setiap hari pukul 08:00 WIB)
0 8 * * * php /path/ke/app/bin/wa-pengingat.php >> /path/ke/app/storage/logs/cron.log 2>&1
```

### Cara Memeriksa Cron Berjalan
1. Jalankan manual satu kali lewat SSH untuk memastikan tidak ada galat PHP:
   ```bash
   php /path/ke/app/bin/presensi-tutup.php
   php /path/ke/app/bin/backup.php
   php /path/ke/app/bin/cleanup-login-attempts.php
   ```
2. Periksa `storage/logs/cron.log` setelah jadwal cron lewat (mis. 5–10 menit untuk `presensi-tutup.php`):
   ```bash
   tail -n 30 /path/ke/app/storage/logs/cron.log
   ```
3. Pastikan file cadangan baru muncul di `storage/backups/kmm_backup_*.sql.gz`.

---

## 4. Cadangan & Pemulihan Database

- Skrip `bin/backup.php` membuat dump SQL lengkap (`DROP TABLE` + `CREATE TABLE` + `INSERT`) langsung melalui PDO (tidak bergantung pada `exec`/`mysqldump`), dikompres `.sql.gz`, dan disimpan di `storage/backups/` (di luar `public/`).
- Retensi otomatis menjaga **14 file cadangan terbaru**. Unduh salinan berkala ke penyimpanan eksternal (komputer lokal / cloud) untuk keamanan ekstra.

### Cara Memulihkan Database
1. **Via SSH (CLI):**
   ```bash
   gzip -dc /path/ke/app/storage/backups/kmm_backup_YYYYMMDD_HHMMSS.sql.gz | mysql -h localhost -u DB_USER -p DB_NAME
   ```
2. **Via phpMyAdmin (Panel Hosting):**
   - Buka database tujuan di phpMyAdmin → tab **Import**.
   - Pilih file `.sql.gz` dari `storage/backups/` (phpMyAdmin mendukung unggah `.sql.gz` secara langsung) lalu klik **Go / Import**.

---

## 5. Checklist Pasca-Deploy

- [ ] Akses `https://domain-anda.id/login` tampil normal tanpa error PHP dan ikon gembok HTTPS aktif.
- [ ] Akses `https://domain-anda.id/.env` dan `https://domain-anda.id/storage/logs/app.log` ditolak (`403` / `404`).
- [ ] Header keamanan (`X-Content-Type-Options`, `X-Frame-Options`, `Content-Security-Policy`, `Referrer-Policy`) terbaca pada DevTools → Network.
- [ ] Login Ketua KMM Desa dengan QR + PIN berhasil, lalu uji pendaftaran & login Passkey di perangkat HTTPS.
- [ ] Unggah foto peserta (crop 3:4) dan scan presensi QR (`html5-qrcode`) berfungsi di perangkat seluler.
- [ ] Uji instalasi PWA ("Tambahkan ke Layar Utama" / Install App) muncul di browser mobile/desktop.
- [ ] Periksa `storage/logs/cron.log` dan `storage/backups/` setelah jadwal cron pertama berjalan.
- [ ] Uji kirim satu pesan via `php bin/wa-tes.php`, aktifkan saklar global di menu **Pengaturan → Notifikasi WhatsApp → Pengaturan**, lalu pastikan `wa-kirim.php` memproses baris `antri` menjadi `terkirim` di **Riwayat Pengiriman** tanpa galat di `storage/logs/wa-error.log`.
