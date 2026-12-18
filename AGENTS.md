# AGENTS.md — Aplikasi Manajemen KMM Desa & Kelompok

Baca `docs/PRD.md` (kebutuhan fungsional) dan `docs/DATABASE.md` (skema) sebelum menulis kode. Jika ada konflik, tanyakan; jangan menebak aturan bisnis.

## Stack dan batasan

- PHP native (8.1+), tanpa framework full-stack. Composer untuk dependensi.
- MySQL/MariaDB lewat PDO dengan prepared statement. Tanpa ORM.
- Migrasi dan seeder: Phinx. Perubahan skema HANYA lewat migrasi baru; jangan ubah migrasi yang sudah dijalankan.
- Frontend: HTML + Tailwind CSS + JavaScript biasa, notifikasi dengan SweetAlert2. Arahan visual ada di PRD bagian 7.4.
- Target: shared hosting (ada SSH, Composer, cron). Tidak ada daemon, queue worker, atau Docker di produksi. Jangan tambah layanan yang butuh proses berjalan terus.
- HTTPS wajib (kamera QR dan WebAuthn). Aplikasi harus berjalan dengan document root di `public/`.

## Struktur proyek

```
app/Controllers  app/Models  app/Middleware  app/Services  app/Views
config/          db/migrations  db/seeds
public/          (index.php, assets)
storage/         (uploads, logs; tidak publik)
docs/            (PRD.md, DATABASE.md)
.env  phinx.php  composer.json
```

Front controller `public/index.php` dengan router ringan. Controller tipis, logika bisnis di `Services`, akses data di `Models`.

## Aturan yang tidak boleh dilanggar

1. Hak akses ditegakkan di server lewat middleware per route, bukan hanya menyembunyikan menu.
2. Setiap query data peserta, presensi, izin, tabungan, dan event wajib difilter cakupan role (desa = semua kelompok, kelompok = `kelompok_id` milik pengguna). Buat satu helper cakupan dan pakai di mana-mana.
3. Role pembina read-only murni: semua endpoint POST/PUT/DELETE ditolak (403) untuk pembina.
4. Token QR: acak minimal 32 byte (`random_bytes`), simpan hanya hash SHA-256. Token mentah tidak pernah disimpan atau dicatat di log.
5. PIN disimpan dengan `password_hash()`; batasi percobaan login (kunci sementara per akun dan per IP).
6. Peserta login hanya dengan QR (tanpa PIN). Non-peserta: QR + PIN. Passkey (WebAuthn) sebagai fast-login untuk keduanya.
7. Sesi: cookie `HttpOnly`, `Secure`, `SameSite=Lax`; regenerasi session ID saat login; token CSRF di semua form POST. Cookie ingat perangkat (`perangkat_login`) menyimpan `selector` dan `validator` acak (hanya hash SHA-256 `validator_hash` yang disimpan di DB, dibandingkan dengan `hash_equals`), dirotasi setiap pemulihan sesi dengan toleransi 60 detik untuk `prev_validator_hash`, dan aksi sensitif non-peserta meminta PIN ulang bila sesi berasal dari ingat perangkat (> 15 menit).
8. Escape semua output HTML. Validasi tipe, ukuran, dan ekstensi upload; simpan di `storage/uploads`, bukan di folder publik bila tidak perlu.
9. Uang selalu integer rupiah (`BIGINT`), tidak pernah float. Operasi yang menyentuh saldo atau konfirmasi shodaqoh memakai transaksi database.
10. Jangan membaca, mencetak, atau meng-commit `.env`. Sediakan `.env.example` tanpa nilai rahasia.
11. Semua proses tambah, ubah, dan hapus di seluruh modul, termasuk transaksi kas masuk/keluar, tabungan peserta, shodaqoh kas, dan shodaqoh/respons event, ditulis ke `audit_logs` (pelaku, aksi, data lama/baru) dalam transaksi database yang sama dengan aksinya. Log append-only dan tidak boleh memuat PIN atau token. Buat satu helper `AuditLog::catat()` dan wajib dipakai oleh semua service yang menulis data.
12. Kas desa memiliki `bentuk` (`cash` atau `saldo`) yang ditentukan bendahara; saldo dilaporkan per bentuk dan total. Transaksi kas dan tabungan memakai soft delete (`dihapus_at`).

## Matriks hak akses (baseline)

Kode: C=tambah, R=lihat, U=ubah, D=hapus. "own" = hanya kelompoknya/datanya sendiri. `-` = menu dan endpoint tidak tersedia (tolak 403, jangan hanya disembunyikan).

| Sumber daya | Pembina Desa | Pembina Kelompok | Ketua Desa | Sekretaris | Bendahara | Div. Administrasi | Div. Presensi | Ketua Kelompok | Peserta |
|---|---|---|---|---|---|---|---|---|---|
| Akun non-peserta | - | - | CRUD | - | - | - | - | - | - |
| Pengaturan situs (nama, logo, QRIS) | R | R | CRU | - | - | - | - | - | R |
| Kelompok | R | R own | CRUD | - | - | R | - | R own | - |
| Peserta (menu daftar peserta) | R | R own | CRUD | - | - | CRUD | - | CRUD own | R (diri sendiri) |
| Event (rutin, besar) | R | R own | CRUD | CRUD | R | R | R | R own | R (yang ditujukan) |
| Presensi | R | R own | R | R | - | R | CRUD | R own | R (diri sendiri) |
| Foto peserta & permohonan ganti foto | R | R own | R, U (setujui/tolak) | - | - | R, U (setujui/tolak) | - | R own | C (ajukan), R (diri sendiri) |
| Kategori usia (master dan jenjang) | R | R | CRUD | - | - | R | - | R | R (kategori sendiri) |
| Izin | R | R own | R, U (setujui/tolak) | R | - | R, U (setujui/tolak) | R | R own | C, R (diri sendiri) |
| Respons event besar | R | R own | R | R | R, U (konfirmasi) | R | - | R own | C, U, R (diri sendiri, sebelum deadline) |
| Shodaqoh kas | - | - | R | - | C, R, U (input langsung dan konfirmasi) | - | - | - | C, R (diri sendiri) |
| Kas desa (masuk/keluar, bentuk cash atau saldo) | - | - | R | - | CRUD | - | - | - | - |
| Tabungan | - | - | R | - | CRUD (setor/tarik manual per peserta) | - | - | - | R (diri sendiri) |
| Pengajuan tabungan (setor/tarik) | - | - | R | - | R, U (setujui/tolak) | - | - | - | C, R, U batal (diri sendiri) |
| Notifikasi WhatsApp (pengaturan dan riwayat) | - | - | CRUD | - | - | - | - | - | - |
| Log aktivitas | - | - | R | - | - | - | - | - | - |
| Notulensi | - | - | R | CRUD | - | - | - | - | - |

Catatan implementasi:

- Pembina melihat data operasional sesuai cakupannya, tetapi tidak memiliki menu akun, kas desa, tabungan, shodaqoh kas, dan notulensi.
- Divisi presensi tidak punya menu daftar peserta atau kelompok. Pemindaian QR hanya mengembalikan nama, kelompok, dan foto peserta (data minimal) untuk konfirmasi petugas.
- Bendahara tidak punya menu daftar peserta atau kelompok. Di menu tabungan, bendahara memilih peserta lewat pencarian khusus yang hanya mengembalikan id, nama, dan kelompok; endpoint ini milik modul tabungan, bukan modul peserta.
- Sekretaris tidak punya akses data kelompok atau peserta.
- Peserta mengajukan setoran atau penarikan tabungan lewat `tabungan_pengajuan` (lihat tabel 15a di `docs/DATABASE.md`). Pengajuan baru menjadi transaksi tabungan hanya saat bendahara menyetujui, secara atomik dan idempoten (kunci baris, status harus `menunggu`). Saldo tersedia untuk penarikan dikurangi pengajuan tarik yang menunggu. Peserta hanya boleh melihat dan membatalkan pengajuan miliknya (uji IDOR). Menu Tabungan bendahara menampilkan jumlah pengajuan menunggu.
- Setoran dan penarikan tabungan manual dicatat sebagai transaksi; bendahara dapat mengubah atau menghapusnya (soft delete) dan setiap perubahan tercatat di log aktivitas. Saldo tidak boleh negatif setelah perubahan apa pun.
- Shodaqoh kas yang diinput bendahara langsung berstatus `dikonfirmasi` dan membuat transaksi kas dalam satu transaksi database; shodaqoh yang diajukan peserta menunggu konfirmasi bendahara. Shodaqoh kas tunai masuk kas sebagai `cash`, shodaqoh QRIS sebagai `saldo`.

## Data peserta

Field: kelompok, nama, tempat lahir, tanggal lahir, jenis kelamin (L/P), domisili, nomor WA, nama ayah, nomor WA ayah, nama ibu, nomor WA ibu, foto. Ditambah dua kolom turunan yang tampil di daftar dan profil: usia (dihitung dari tanggal lahir) dan kategori usia (ditentukan dari usia berdasarkan master `kategori_usia`). Keduanya dihitung saat query, tidak disimpan; pakai pola query di `docs/DATABASE.md` tabel 4b. Ketua KMM desa mengelola kategori dan jenjang usianya. Tambahkan filter kategori usia di daftar peserta. Wajib: kelompok, nama, tempat dan tanggal lahir, jenis kelamin, domisili, foto. Nomor WA dan data orang tua boleh kosong (mis. yatim/piatu).

- Normalisasi nomor WA ke format `62xxxxxxxxxx` (buang spasi, tanda hubung, awalan `0` atau `+62`) dan validasi panjang sebelum disimpan.
- Data ini bersifat pribadi (termasuk kontak orang tua, kemungkinan peserta di bawah umur): tampilkan hanya ke role yang berwenang, jangan masukkan ke URL, dan batasi ekspor.

## Foto peserta

- Foto wajib saat membuat peserta (validasi server; tolak tanpa foto valid) dan harus berrasio 3x4 (potret), ukuran standar 600x800 px.
- Alat crop rasio 3x4 wajib tersedia di semua tempat foto dimasukkan: form tambah/edit peserta (ketua KMM desa, ketua KMM kelompok, divisi administrasi) dan form permohonan pergantian foto oleh peserta. Pakai Cropper.js (dari cdnjs, versi dipatok) dengan `aspectRatio: 3/4`, area crop dikunci ke rasio tersebut, lalu keluarkan kanvas 600x800 (`toBlob`, JPEG kualitas sekitar 0.85) dan kirim sebagai multipart. Tolak gambar sumber yang lebih kecil dari 300x400 px dengan pesan swal.
- Jangan percaya hasil crop dari klien: server memeriksa rasio gambar yang diterima (toleransi 1%) dan menolak bila bukan 3:4, lalu memproses ulang ke 600x800.
- Upload: hanya JPG/PNG/WebP (sumber), maksimal 2 MB, cek MIME asli (bukan hanya ekstensi). Proses ulang dengan GD/Imagick (buang metadata EXIF, simpan sebagai JPEG/WebP) lalu simpan dengan nama acak di `storage/uploads/peserta/`.
- Foto TIDAK boleh diakses langsung lewat URL publik. Sajikan lewat controller yang memeriksa login dan hak akses role/cakupan.
- Peserta mengajukan pergantian foto dari halaman profilnya; permohonan masuk ke `peserta_foto_request` berstatus `menunggu` (satu permohonan aktif per peserta). Foto lama tetap berlaku sampai disetujui.
- Hanya ketua KMM desa atau divisi administrasi yang menyetujui atau menolak (semua kelompok). Pemroses dan waktu dicatat, penolakan memakai alasan, dan semuanya ditulis ke `audit_logs`.

## Notifikasi WhatsApp

> Status: dikerjakan di Fase 7 (setelah penyedia WhatsApp ditentukan pemilik proyek). Jangan membuat tabel, kerangka, atau pemicu WhatsApp sebelum diminta secara eksplisit.

- Kirim lewat gateway WhatsApp pihak ketiga memakai HTTP API (cURL). Buat interface `WaGateway` dengan satu adapter per penyedia; pilih adapter dari `WA_PROVIDER`. Kredensial hanya dari `.env` (`WA_API_URL`, `WA_API_TOKEN`), jangan disimpan di database atau ditulis ke log.
- Controller dan service TIDAK memanggil API gateway langsung. Mereka memasukkan pesan ke `wa_outbox` (dalam transaksi database yang sama dengan aksi pemicu) lewat satu helper `WaQueue::tambah()`.
- Pengiriman dilakukan skrip cron `bin/wa-kirim.php` (jalan tiap menit): ambil batch kecil (mis. 20 pesan, batas waktu eksekusi di bawah 50 detik), tandai `diproses` secara atomik agar tidak terkirim ganda bila cron tumpang tindih, beri jeda acak 2-5 detik antar pesan, ulangi maksimal 3 kali dengan jeda bertahap, lalu set `terkirim` atau `gagal` beserta galatnya.
- Hormati `wa_aktif` di `settings` dan `wa_template.aktif` per jenis; bila nonaktif, pesan tidak dimasukkan ke antrean.
- Isi pesan tidak boleh memuat PIN, token QR, atau data sensitif yang tidak perlu. Normalisasi nomor ke `62xxxxxxxxxx` sebelum antre.
- Jenis notifikasi tetap sesuai tabel di `docs/DATABASE.md` (tabel 21): `izin.disetujui`, `izin.ditolak`, `event.pengingat`, `form.pengingat_deadline`, `shodaqoh.dikonfirmasi`, `foto.disetujui`, `foto.ditolak`, `presensi.alpa`. Jangan menambah jenis sendiri.
- Isi pesan berasal dari `wa_template`. Buat `WaTemplate::render($jenis, $data)` yang mengganti placeholder `{nama}`; daftar placeholder yang sah per jenis didefinisikan di kode. Isi bawaan ada di `WaTemplateDefaults` dan dimasukkan lewat seeder `WaTemplateSeeder` (idempoten, tidak menimpa template yang sudah diubah ketua).
- Menu **Template Pesan** (hanya ketua KMM desa): daftar jenis, ubah isi, pilih penerima (peserta/ayah/ibu), saklar aktif per jenis, atur H-n untuk jenis pengingat, tombol sisipkan placeholder, pratinjau dengan data contoh, batas 1000 karakter, dan tombol reset ke default. Tolak simpan bila ada placeholder yang tidak sah untuk jenis tersebut. Pengguna tidak dapat menambah atau menghapus jenis. Setiap perubahan tercatat di `audit_logs`.
- Pesan `presensi.alpa` (ke orang tua) nonaktif secara bawaan; hanya bisa diaktifkan ketua KMM desa.
- Pengingat dijadwalkan oleh skrip cron harian `bin/wa-pengingat.php` (mis. pukul 08:00) yang memasukkan pesan ke antrean sesuai `hari_sebelum`; gunakan kunci unik `wa_outbox` agar tidak terkirim ganda.
- Menu "Notifikasi WhatsApp" (hanya ketua KMM desa) berisi tiga submenu: Template Pesan, Riwayat Pengiriman (`wa_outbox`, dengan tombol kirim ulang untuk yang gagal), dan Pengaturan (saklar global).
- Cron di shared hosting: `* * * * * php /path/ke/app/bin/wa-kirim.php` dan `0 8 * * * php /path/ke/app/bin/wa-pengingat.php` dan `*/5 * * * * php /path/ke/app/bin/presensi-tutup.php` (pemrosesan alpa otomatis setelah sesi selesai), selain cron backup.

## Antarmuka dan notifikasi

- Semua notifikasi di web (sukses, gagal, peringatan, konfirmasi hapus/aksi) memakai SweetAlert2 (`Swal.fire`). Dilarang memakai `alert()`, `confirm()`, atau `prompt()` bawaan browser. Pesan flash dari server ditampilkan lewat satu fungsi JavaScript bersama yang memanggil swal.
- Muat SweetAlert2 dari satu tempat (layout utama) agar konsisten di layout sidebar dan navbar bawah.

### Halaman scan presensi (Divisi Presensi)

1. Divisi presensi hanya memilih event dan sesi (event besar dapat memiliki beberapa sesi; event rutin satu sesi). Daftar pilihan hanya memuat sesi yang sedang berada di jendela presensi. Setelah itu halaman scan terbuka dengan kamera dalam keadaan siaga (pakai library pemindai QR seperti html5-qrcode).
2. Setiap QR yang terbaca dikirim lewat AJAX (`fetch`) ke endpoint presensi; halaman tidak boleh di-refresh atau dinavigasi.
3. Server memeriksa: token QR dikenal (cocokkan hash SHA-256), peserta aktif, peserta termasuk target event, waktu server berada di jendela presensi sesi (dibuka 15 menit sebelum mulai sampai selesai), dan belum ada presensi untuk sesi ini. Status presensi: `hadir` bila tercatat sampai 15 menit setelah sesi dimulai, `terlambat` bila lebih dari itu; kedua angka 15 menit dibaca dari `settings` (`presensi_buka_menit`, `presensi_toleransi_menit`).
4. Respons JSON seragam: `{"status":"success|error","code":"...","message":"...","peserta":{"nama":"...","kelompok":"...","foto_url":"..."}}`. Kode galat: `qr_tidak_dikenal`, `peserta_nonaktif`, `bukan_target_event`, `sesi_belum_dibuka`, `sesi_sudah_berakhir`, `sudah_presensi`. Pesan sukses menyebut status (hadir atau terlambat).
5. Tampilkan hasilnya dengan swal (toast singkat untuk sukses, pesan jelas untuk gagal termasuk "sudah presensi"). Kamera tetap berjalan untuk scan berikutnya.
6. Cegah pengiriman ganda: abaikan QR yang sama selama beberapa detik setelah terbaca dan jangan kirim permintaan baru selagi permintaan sebelumnya berjalan.
7. Halaman ini tidak menampilkan daftar peserta atau kelompok; hanya nama, kelompok, dan foto peserta dari hasil scan (foto membantu petugas memastikan QR dipakai pemiliknya).

## Alur kerja yang diharapkan

1. Kerjakan per fase sesuai PRD bagian 13. Jangan mengerjakan fase berikutnya sebelum fase saat ini selesai dan lolos tes.
2. Sebelum menulis kode setiap fase: tulis rencana singkat (file yang akan dibuat/diubah, migrasi yang diperlukan) dan tunggu persetujuan.
3. Fase 1 dimulai dari migrasi sesuai `docs/DATABASE.md`, seeder ketua KMM desa, autentikasi QR + PIN, middleware role dan cakupan, lalu layout sidebar/navbar.
4. Tulis tes untuk aturan hak akses dan cakupan (minimal: tiap role hanya bisa mengakses endpoint yang diizinkan, ketua kelompok tidak bisa melihat kelompok lain, pembina tidak bisa menulis).
5. Setelah selesai tiap fase: jalankan migrasi dari nol di database kosong, jalankan tes, dan ringkas apa yang berubah serta apa yang belum dikerjakan.

## Perintah umum

```
composer install
vendor/bin/phinx migrate
vendor/bin/phinx seed:run -s KetuaSeeder
vendor/bin/phinx rollback          # hanya di lingkungan pengembangan
php -S localhost:8000 -t public    # server pengembangan
```

## Gaya kode

- PSR-12, `declare(strict_types=1);` di setiap file PHP.
- Nama tabel dan kolom bahasa Indonesia sesuai `docs/DATABASE.md`; nama kelas dan fungsi bahasa Inggris.
- Pesan antarmuka bahasa Indonesia.
- Satu tanggung jawab per class; jangan taruh SQL di View.
- Commit kecil dengan pesan yang jelas, satu fitur per commit.

## Jangan lakukan

- Jangan menambah framework, ORM, atau layanan eksternal tanpa persetujuan.
- Jangan mengubah aturan bisnis di PRD; tandai pertanyaan dan tanyakan.
- Jangan membuat akun, PIN, atau token bawaan di kode (kecuali seeder yang membaca `.env`).
- Jangan menjalankan perintah yang menghapus data (`DROP`, `TRUNCATE`, `rollback`) di luar database pengembangan.

## Sistem desain

- Semua perubahan tampilan (view, layout, komponen CSS, dan interaksi UI JS) wajib mengikuti `DESIGN.md`.
- Jika ada perubahan desain, token warna, atau pola komponen, `DESIGN.md` wajib ikut diperbarui dalam perubahan yang sama.
