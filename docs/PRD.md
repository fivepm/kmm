# PRD Aplikasi Manajemen KMM Desa & Kelompok

Versi 1.1 · Stack: PHP Native, Phinx, MySQL · Target hosting: Shared Hosting

## 1. Ringkasan

Aplikasi web untuk mengelola organisasi KMM yang terdiri dari dua tingkat: **desa** dan **kelompok** (beberapa kelompok bergabung menjadi satu desa). Aplikasi mencakup manajemen peserta, jadwal pengajian (rutin dan event besar), presensi berbasis QR code, perizinan, shodaqoh, notulensi musyawarah, serta keuangan (kas desa dan tabungan peserta).

### 1.1 Tujuan

- Menggantikan pencatatan manual presensi, izin, kas, tabungan, dan notulensi dengan satu sistem terpusat.
- Memisahkan hak akses secara tegas antara tingkat desa dan tingkat kelompok.
- Memberi peserta akses sederhana (QR code, tanpa PIN) untuk melihat data pribadi, mengajukan izin, dan mengisi form event.
- Berjalan stabil di shared hosting tanpa kebutuhan infrastruktur khusus.

### 1.2 Di Luar Lingkup (Versi 1)

- Aplikasi mobile native (cukup web responsif/PWA).
- Integrasi pembayaran otomatis (QRIS bersifat statis, konfirmasi manual oleh bendahara).
- Notifikasi email (notifikasi WhatsApp termasuk lingkup, lihat bagian 6.11).
- PIN opsional untuk peserta (dipertimbangkan di versi berikutnya).

## 2. Batasan Teknis & Stack

| Komponen | Keputusan |
| --- | --- |
| Bahasa | PHP native (tanpa framework full-stack), disarankan PHP 8.1+ |
| Database | MySQL/MariaDB (InnoDB, utf8mb4) |
| Migrasi & seeding | Phinx (via Composer) |
| Konfigurasi | File `.env` (di luar `public_html` bila memungkinkan) |
| Hosting | Shared hosting (tanpa daemon/queue worker, cron job terbatas) |
| Frontend | HTML, CSS, JavaScript; library QR scanner (mis. html5-qrcode) |
| Library PHP (Composer) | Phinx, vlucas/phpdotenv, generator QR (mis. endroid/qr-code atau chillerlan/php-qrcode), library WebAuthn untuk passkey |

### 2.1 Catatan Shared Hosting

- **Phinx** dijalankan lewat SSH (composer install, lalu phinx migrate). SSH, Composer, dan cron job tersedia di hosting target; cron dipakai untuk penutupan sesi otomatis dan backup berkala.
- Document root diarahkan ke folder `public/` (atau gunakan `.htaccess` agar folder `src/`, `vendor/`, `.env`, `db/` tidak dapat diakses publik).
- **Passkey (WebAuthn) mewajibkan HTTPS** dan domain yang konsisten. Pastikan SSL aktif.
- Pemakaian memori dan waktu eksekusi PHP terbatas: hindari proses berat sinkron (ekspor besar dipecah/di-paginate).
- Penyimpanan file (logo, QRIS, lampiran) memakai folder `storage/uploads/` dengan validasi tipe dan ukuran file.

## 3. Struktur Organisasi & Cakupan Data

- **Desa**: tingkat tertinggi. Pengguna tingkat desa dapat mengakses data **seluruh kelompok** di desanya.
- **Kelompok**: pengguna tingkat kelompok hanya dapat mengakses data **kelompoknya sendiri**.
- Setiap data operasional (peserta, jadwal, presensi, izin, notulensi, keuangan) memiliki atribut `kelompok_id` (atau penanda tingkat desa bila data milik desa), dan setiap query wajib difilter berdasarkan cakupan role pengguna.

## 4. Peran Pengguna & Hak Akses

| Role | Tingkat | Hak akses utama |
| --- | --- | --- |
| Pembina Desa | Desa | Melihat (read-only) data operasional seluruh kelompok: kelompok, peserta, event, presensi, izin, respons event. Tidak melihat daftar akun, kas desa, tabungan, shodaqoh kas, dan notulensi |
| Pembina Kelompok | Kelompok | Sama seperti pembina desa, terbatas pada kelompoknya |
| Ketua KMM Desa | Desa | Mengelola semua akun (kecuali peserta), QRIS statis, logo dan nama web; mengelola data kelompok, kategori usia (nama dan jenjang usia), dan data peserta seluruh kelompok; menjadwalkan event pengajian (rutin dan besar); menyetujui atau menolak izin dan permohonan pergantian foto peserta |
| Sekretaris KMM Desa | Desa | Mencatat notulensi musyawarah; menjadwalkan event pengajian (rutin dan besar); tidak mengakses data kelompok |
| Bendahara KMM Desa | Desa | Mengelola kas KMM desa; menambah atau mengurangi tabungan setiap peserta secara manual (peserta dipilih dari menu tabungan); menginput dan mengonfirmasi shodaqoh kas; mengonfirmasi shodaqoh event; tidak mengakses data kelompok |
| Divisi Administrasi KMM Desa | Desa | Mengubah (CRUD) data peserta seluruh kelompok; menyetujui atau menolak izin dan permohonan pergantian foto peserta; melihat menu lain (rekap presensi, event, izin) tanpa mengubahnya |
| Divisi Presensi | Desa | Memindai QR peserta untuk presensi dan mengelola data presensi; tidak memiliki menu daftar peserta atau kelompok |
| Ketua KMM Kelompok | Kelompok | Mengelola (CRUD) data peserta kelompoknya saja; melihat menu lain (rekap presensi, event, izin) kelompoknya tanpa mengubahnya |
| Peserta / User | Kelompok | Melihat data sendiri, mengajukan izin pengajian rutin, mengisi form event besar, memberi shodaqoh, mengajukan pergantian foto |

### 4.1 Aturan Umum

- Role pembina bersifat **read-only murni**: tombol dan endpoint tambah/ubah/hapus tidak tersedia dan ditolak di sisi server.
- Hak akses ditegakkan di **server** (middleware per route), bukan hanya dengan menyembunyikan menu.
- Satu akun memiliki satu role utama dan satu cakupan (desa atau kelompok tertentu).

## 5. Autentikasi

### 5.1 Akun Non-Peserta: QR Code + PIN

1. Setiap akun memiliki QR code unik berisi token acak (minimal 32 byte, disimpan dalam bentuk hash di database).
2. Login: pengguna memindai QR (kamera atau upload gambar) lalu memasukkan PIN.
3. PIN disimpan dengan `password_hash()` (bcrypt/argon2id), panjang minimal 6 digit.
4. Pembatasan percobaan: kunci sementara setelah N kali PIN salah (per akun dan per IP).
5. QR dapat dicetak/diunduh; pengelola akun dapat melakukan **regenerasi QR** dan **reset PIN** bila hilang.

### 5.2 Peserta: QR Code Saja

- Peserta login hanya dengan memindai QR code pribadi (tanpa PIN).
- QR peserta berfungsi untuk login ke web sekaligus untuk presensi (dipindai oleh divisi presensi).
- Karena QR menjadi satu-satunya kredensial, pengelola data peserta harus dapat **menonaktifkan dan meregenerasi QR** peserta bila hilang atau bocor.

### 5.3 Fast-Login Passkey (Biometrik)

- Pengguna dapat mendaftarkan passkey (WebAuthn) di perangkatnya setelah login pertama.
- Login berikutnya cukup dengan biometrik/passkey tanpa memindai QR dan PIN.
- Satu akun dapat memiliki beberapa passkey; pengguna dapat melihat dan menghapus passkey miliknya.
- Kredensial passkey disimpan di tabel `passkeys` (credential ID, public key, counter, nama perangkat).

### 5.4 Akun Ketua KMM Desa (Seeding)

- Akun ketua KMM desa dibuat melalui **migrasi/seeder Phinx** dengan data dari `.env` (mis. `KETUA_NAMA`, `KETUA_PIN`, `KETUA_QR_TOKEN` atau digenerate saat migrasi).
- Seeder bersifat idempoten: tidak menduplikasi akun jika dijalankan ulang.
- Setelah migrasi, nilai sensitif di `.env` sebaiknya diganti/dihapus dan PIN diubah oleh ketua lewat aplikasi.

### 5.5 Sesi & Keamanan

- Sesi PHP dengan cookie `HttpOnly`, `Secure`, `SameSite=Lax`; regenerasi session ID saat login.
- Login "ingat perangkat" dengan cookie persisten (`HttpOnly`, `Secure`, `SameSite=Lax`, rotasi validator, deteksi pemakaian ulang token lama dengan toleransi 60 detik), masa berlaku diatur di `settings` (bawaan peserta 90 hari, non-peserta 30 hari), halaman "Perangkat Saya", pencabutan otomatis saat logout/reset PIN/regenerasi QR/nonaktif/cabut passkey, dan verifikasi PIN ulang (15 menit) untuk aksi sensitif non-peserta.
- Proteksi CSRF pada semua form POST.
- Semua query memakai prepared statement (PDO).
- Output di-escape untuk mencegah XSS.
- Log aktivitas mencatat semua proses tambah, ubah, dan hapus di seluruh modul, termasuk semua transaksi kas masuk/keluar, tabungan peserta, shodaqoh kas, dan shodaqoh/respons event: siapa pelakunya, kapan, aksinya, serta data sebelum dan sesudah. Log tidak dapat diubah atau dihapus dan dapat dilihat ketua KMM desa.

## 6. Kebutuhan Fungsional

### 6.1 Manajemen Akun (Ketua KMM Desa)

- CRUD akun semua role non-peserta (pembina, sekretaris, bendahara, divisi administrasi, divisi presensi, ketua kelompok).
- Menentukan role dan cakupan (desa/kelompok) tiap akun.
- Cetak/unduh QR, reset PIN, regenerasi QR, aktif/nonaktif akun.

### 6.2 Pengaturan Situs (Ketua KMM Desa)

- Mengubah **nama web** dan **logo web** (tampil di sidebar, halaman login, dan judul tab). Hanya ketua KMM desa yang dapat mengubah pengaturan ini; role lain tidak memiliki aksesnya.
- Mengunggah dan mengganti **QRIS statis** untuk pembayaran shodaqoh.

### 6.3 Manajemen Kelompok & Peserta

- CRUD data kelompok (ketua KMM desa).
- CRUD peserta dengan data: kelompok, nama, tempat dan tanggal lahir, jenis kelamin, domisili, nomor WA, nama dan nomor WA ayah, nama dan nomor WA ibu, usia (dihitung otomatis dari tanggal lahir), kategori usia (ditentukan otomatis dari usia), status aktif, foto (wajib diisi saat peserta dibuat). Foto wajib berrasio 3x4 (potret). Saat ketua KMM desa, ketua KMM kelompok, atau divisi administrasi menambahkan atau mengedit foto peserta, sistem menyediakan alat crop dengan rasio 3x4. Foto diproses ulang (ukuran standar 600x800 px, metadata dibuang) dan hanya ditampilkan kepada pengguna yang berwenang. Kategori usia dan jenjang usianya (nama, usia minimum, usia maksimum) ditentukan dan dikelola oleh ketua KMM desa; rentang tidak boleh tumpang tindih, dan peserta yang usianya belum masuk rentang mana pun ditandai belum terkategori. Daftar peserta dapat difilter berdasarkan kategori usia.
- Pengelola data peserta: ketua KMM desa dan divisi administrasi (seluruh kelompok), serta ketua KMM kelompok (kelompoknya saja).
- Generate dan cetak QR peserta (satuan dan massal); nonaktifkan dan regenerasi QR bila hilang atau bocor.
- Impor data peserta dari CSV (opsional, prioritas rendah).

### 6.4 Jadwal Event Pengajian (Ketua & Sekretaris KMM Desa)

Ketua KMM desa dan sekretaris KMM desa mengelola jadwal dengan dua jenis event. Event dibuat di tingkat desa dan ditujukan ke seluruh kelompok atau kelompok tertentu:

**A. Pengajian Rutin**

- Satu sesi presensi per jadwal. Presensi dibuka 15 menit sebelum acara dimulai sampai acara selesai; presensi yang tercatat sampai 15 menit setelah acara dimulai berstatus hadir, lebih dari itu berstatus terlambat.
- Peserta dapat **mengajukan izin** (alasan, tanggal) sebelum/pada hari pelaksanaan.
- Status kehadiran: hadir, terlambat, izin, alpa.

**B. Event Besar**

- Form konfirmasi kehadiran/izin oleh peserta.
- Shodaqoh event berupa **nominal shodaqoh (nominal minimum ditetapkan pada setiap event; peserta boleh menambah di atasnya)** dan **metode shodaqoh**: tunai (cash) atau QRIS (memakai QRIS statis dari ketua KMM desa).
- Ketua dan sekretaris KMM desa dapat menambahkan elemen tambahan pada event, misalnya tautan Google Form atau kolom isian tambahan.
- Batas waktu pengisian form (deadline) dapat diatur. Jumlah sesi presensi diatur ketua KMM desa atau sekretaris KMM desa saat membuat event besar (satu sesi atau lebih); setiap sesi memiliki nama serta waktu mulai dan selesai sendiri (diatur saat membuat event) dan direkap terpisah.
- Rekap konfirmasi dan shodaqoh per event, dapat diekspor (CSV/Excel).

### 6.5 Presensi (Divisi Presensi)

- QR peserta berfungsi ganda: kredensial login web dan kartu presensi.
- Divisi presensi hanya memilih event dan sesi, lalu masuk ke halaman scan. Kamera langsung siaga dan sistem otomatis mencocokkan QR dengan data peserta tanpa memuat ulang halaman. Berhasil: tampil notifikasi sukses. Gagal (QR tidak dikenal, peserta nonaktif atau bukan target event, sesi tidak aktif, atau sudah presensi): tampil notifikasi beserta alasannya. Kamera tetap siaga untuk scan berikutnya. Hasil pindai hanya menampilkan nama, kelompok, dan foto peserta; divisi presensi tidak memiliki menu daftar peserta atau kelompok.
- Pencegahan presensi ganda pada sesi yang sama. Pengajian rutin memiliki satu sesi; event besar dapat memiliki beberapa sesi dengan waktu masing-masing. Presensi dibuka otomatis 15 menit sebelum sesi dimulai dan berakhir saat sesi selesai (tidak dibuka manual). Scan sampai 15 menit setelah sesi dimulai dicatat hadir, lebih dari itu dicatat terlambat; di luar jendela waktu scan ditolak dengan notifikasi. Divisi presensi hanya dapat memilih sesi yang sedang berada di jendela presensi.
- Input presensi manual (fallback bila QR bermasalah) dengan pencatatan siapa yang menginput.
- Rekap presensi per event, per sesi, per kelompok, dan per peserta.

### 6.6 Perizinan

- Peserta mengajukan izin untuk pengajian rutin; status izin tampil di rekap presensi.
- Daftar izin dapat dilihat oleh ketua KMM desa, sekretaris KMM desa, divisi administrasi, divisi presensi, dan ketua KMM kelompok sesuai cakupannya.
- Izin memerlukan persetujuan ketua KMM desa atau divisi administrasi; sistem mencatat siapa yang menyetujui atau menolak, waktunya, dan alasan penolakan.

### 6.7 Notulensi Musyawarah (Sekretaris)

- CRUD notulensi: judul, tanggal, tempat, peserta rapat, agenda, hasil/keputusan, lampiran.
- Pencarian dan filter berdasarkan tanggal/judul.
- Cetak/ekspor notulensi ke PDF (prioritas menengah).

### 6.8 Keuangan (Bendahara)

**Kas KMM Desa**

- Bendahara mengelola pemasukan dan pengeluaran kas (tanggal, kategori, nominal, keterangan, bukti) dan menentukan bentuknya: cash atau saldo (non-tunai).
- Saldo berjalan ditampilkan terpisah per bentuk (cash dan saldo) beserta totalnya, dengan laporan periodik (harian/bulanan).

**Tabungan Peserta**

- Bendahara menambah (setor) atau mengurangi (tarik) tabungan setiap peserta secara manual; peserta dipilih dari menu tabungan ini, bukan dari menu daftar peserta. Saldo dihitung per peserta.
- Riwayat transaksi per peserta dan rekap seluruh peserta.

**Konfirmasi Shodaqoh**

- Dua jenis shodaqoh: shodaqoh kas KMM desa, dan shodaqoh khusus event besar dengan nominal minimum yang ditetapkan pada setiap event (peserta boleh menambah di atasnya).
- Bendahara dapat menginput shodaqoh kas secara langsung (otomatis berstatus dikonfirmasi). Shodaqoh yang diajukan peserta (tunai/QRIS) berstatus belum/sudah dikonfirmasi oleh bendahara desa.
- Shodaqoh kas yang dikonfirmasi otomatis tercatat sebagai pemasukan kas desa (tunai masuk sebagai cash, QRIS masuk sebagai saldo); shodaqoh event dicatat terpisah per event.

### 6.9 Fitur Peserta

- Melihat profil dan data pribadi, riwayat presensi, izin, tabungan, dan keikutsertaan event.
- Mengajukan izin pengajian rutin dan melihat status persetujuannya.
- Mengisi form event besar (hadir/izin, metode shodaqoh, isian tambahan) dan memberi shodaqoh untuk kas KMM desa.
- Menampilkan QR pribadi (untuk login dan presensi) dan mengelola passkey. Dari halaman profil, peserta dapat mengajukan permohonan pergantian foto (dengan alat crop rasio 3x4 yang sama); foto lama tetap berlaku sampai permohonan disetujui oleh ketua KMM desa atau divisi administrasi (pemroses dan alasan penolakan dicatat), dan peserta dapat melihat status permohonannya.

### 6.10 Mode Baca Saja (Pembina)

- Pembina melihat menu data operasional (kelompok, peserta, event, presensi, izin, respons event) sesuai cakupan (desa atau kelompok) tanpa tombol aksi tulis. Menu akun, kas desa, tabungan, shodaqoh kas, dan notulensi tidak ditampilkan untuk pembina.

### 6.11 Notifikasi WhatsApp

Aplikasi mengirim pesan WhatsApp (notifikasi, pemberitahuan, dan konfirmasi) lewat layanan gateway WhatsApp pihak ketiga yang diakses dengan HTTP API dari PHP.

- **Penyedia dapat diganti**: pengiriman lewat satu lapisan adapter sehingga penyedia bisa ditukar tanpa mengubah fitur lain. Kredensial (URL dan token API) disimpan di `.env`, bukan di database atau log.
- **Antrean**: semua pesan ditulis ke tabel `wa_outbox` dan dikirim oleh cron job (batch kecil, jeda antar pesan, maksimal 3 percobaan ulang dengan jeda bertahap). Aksi pengguna tidak menunggu proses pengiriman.
- **Penerima**: nomor WA peserta, ayah, dan ibu sesuai jenis notifikasi, serta pengguna non-peserta bila memiliki nomor. Nomor dinormalisasi ke format 62xxxxxxxxxx.
- **Pengaturan oleh ketua KMM desa**: mengaktifkan atau menonaktifkan seluruh notifikasi, mengaktifkan atau menonaktifkan per jenis notifikasi, melihat riwayat pengiriman, dan mengirim ulang pesan yang gagal.
- **Keamanan dan privasi**: pesan tidak pernah memuat PIN atau token QR; hanya dikirim ke nomor yang tersimpan di data peserta; setiap pengiriman tercatat di riwayat.
- **Jenis notifikasi**: jenis notifikasi bersifat tetap (lihat tabel di bawah); isi pesan tiap jenis diatur ketua KMM desa lewat menu Template Pesan.

**Jenis notifikasi**

| Kode | Dikirim saat | Penerima bawaan |
| --- | --- | --- |
| `izin.disetujui` | Izin pengajian rutin disetujui | Peserta |
| `izin.ditolak` | Izin ditolak (memuat alasan penolakan) | Peserta |
| `event.pengingat` | H-n sebelum event | Peserta |
| `form.pengingat_deadline` | H-n sebelum deadline form event besar, hanya untuk yang belum mengisi | Peserta |
| `shodaqoh.dikonfirmasi` | Bendahara mengonfirmasi shodaqoh (kas atau event) | Peserta |
| `foto.disetujui` | Permohonan pergantian foto disetujui | Peserta |
| `foto.ditolak` | Permohonan pergantian foto ditolak (memuat alasan) | Peserta |
| `presensi.alpa` | Sesi ditutup dan peserta tercatat alpa | Ayah dan ibu (nonaktif bawaan) |

**Menu Template Pesan (ketua KMM desa)**

- Menampilkan semua jenis notifikasi beserta penjelasan kapan dikirim. Jenis bersifat tetap karena terikat kejadian di sistem; ketua tidak menambah atau menghapus jenis.
- Untuk setiap jenis, ketua dapat menulis atau mengubah isi pesan, memilih penerima (peserta, ayah, ibu), mengaktifkan atau menonaktifkan jenis tersebut, dan untuk jenis pengingat menentukan dikirim H-berapa.
- Isi pesan memakai placeholder seperti `{nama_peserta}`, `{nama_event}`, `{tanggal_event}`, `{nominal}`, dan `{nama_web}`. Tersedia tombol untuk menyisipkan placeholder dan hanya placeholder yang sah untuk jenis tersebut yang diterima.
- Pratinjau pesan dengan data contoh, batas 1.000 karakter, dan tombol reset ke isi bawaan.
- Setiap jenis sudah terisi template bawaan sehingga langsung dapat dipakai. Pesan `presensi.alpa` ke orang tua nonaktif bawaannya dan hanya diaktifkan ketua KMM desa.
- Perubahan template hanya berlaku untuk pesan baru dan tercatat di log aktivitas.
- Penyedia layanan WhatsApp diatur terpisah (konfigurasi `.env`) dan bukan bagian dari menu ini.

## 7. Navigasi & UI/UX

### 7.1 Pengguna Non-Peserta

- Layout **sidebar** di sisi kiri, menu dikelompokkan dalam beberapa **sub menu accordion**: ketika menu induk diklik, sub menu muncul di bawahnya.
- Contoh pengelompokan:
  - **Dashboard**
  - **Data Master**: Kelompok, Peserta, Kategori Usia (ketua KMM desa), Akun
  - **Pengajian**: Jadwal Rutin, Event Besar, Presensi, Perizinan
  - **Notulensi**: Daftar Notulensi
  - **Keuangan**: Kas Desa, Tabungan Peserta, Shodaqoh
  - **Pengaturan**: Nama & Logo Web, QRIS, Notifikasi WhatsApp (ketua KMM desa: Template Pesan, Riwayat Pengiriman, Pengaturan), Log Aktivitas (ketua KMM desa), Profil, Passkey
- Menu hanya menampilkan item yang diizinkan untuk role tersebut.
- Pada layar kecil sidebar berubah menjadi drawer (hamburger).

### 7.2 Peserta

- Layout **navbar bawah** (bottom navigation) bergaya aplikasi mobile.
- Item navbar: Beranda, Event, Izin, Tabungan, Profil/QR.

### 7.3 Prinsip Umum

- Mobile-first dan responsif; dapat dipasang sebagai PWA (manifest + ikon) bila memungkinkan.
- Nama dan logo web diambil dari pengaturan dinamis.
- Tabel dengan pencarian, filter, dan paginasi sisi server.
- Semua notifikasi (sukses, gagal, peringatan, konfirmasi aksi) memakai SweetAlert2 (swal), bukan alert() bawaan browser.

### 7.4 Arahan Desain Visual

Arahan ini dihasilkan dari generator design system UI UX Pro Max (repo nextlevelbuilder/ui-ux-pro-max-skill), lalu disesuaikan untuk aplikasi yang padat data dan dipakai berbagai usia. Implementasi memakai HTML + Tailwind CSS.

- **Pola tata letak**: App Shell untuk non-peserta (sidebar, bilah filter dan pencarian, strip ringkasan status, tabel data, panel detail). Peserta memakai layout mobile dengan navbar bawah.
- **Gaya**: Accessible & Ethical (kontras tinggi, teks minimal 16px, navigasi keyboard, fokus terlihat, target sentuh minimal 44x44px, mendukung mode terang dan gelap).
- **Tipografi**: Lexend untuk judul dan Source Sans 3 untuk isi (pasangan "Corporate Trust" dari database yang sama, dipilih karena mudah dibaca di tabel dan formulir). Pasangan serif yang disarankan generator tidak dipakai karena kurang cocok untuk tampilan data.
- **Ikon**: SVG (Lucide/Heroicons), tanpa emoji sebagai ikon.
- **Interaksi**: transisi 150-300 ms pada hover dan accordion sub menu, hormati `prefers-reduced-motion`, `cursor-pointer` pada elemen yang dapat diklik.
- **Responsif**: diuji pada lebar 375, 768, 1024, dan 1440 px.

| Peran warna | Hex | Variabel CSS |
| --- | --- | --- |
| Primary | `#7C3AED` | `--color-primary` |
| Secondary | `#A78BFA` | `--color-secondary` |
| Accent / CTA | `#A16207` | `--color-accent` |
| Background | `#FAF5FF` | `--color-background` |
| Foreground | `#4C1D95` | `--color-foreground` |
| Card | `#FFFFFF` | `--color-card` |
| Muted | `#ECEEF9` | `--color-muted` |
| Border | `#DDD6FE` | `--color-border` |
| Destructive | `#DC2626` | `--color-destructive` |

Palet ini bersifat awal (ungu dengan aksen emas hangat) dan dapat diganti sesuai identitas organisasi; nama dan logo web yang diatur ketua KMM desa tetap menjadi acuan utama.

## 8. Alur Utama

### 8.1 Login

1. Pengguna membuka halaman login, memilih pindai QR atau fast-login passkey.
2. Non-peserta memasukkan PIN setelah QR valid; peserta langsung masuk setelah QR valid.
3. Sistem mengarahkan ke dashboard sesuai role (sidebar atau navbar bawah).

### 8.2 Presensi Pengajian Rutin

1. Ketua atau sekretaris KMM desa membuat jadwal pengajian rutin.
2. Peserta yang berhalangan mengajukan izin.
3. Pada hari H, divisi presensi memilih event dan sesi, lalu memindai QR peserta di halaman scan.
4. Peserta tanpa presensi dan tanpa izin otomatis berstatus alpa setelah sesi selesai (diproses otomatis oleh sistem terjadwal).

### 8.3 Event Besar

1. Ketua atau sekretaris KMM desa membuat event besar, mengatur form (hadir/izin, shodaqoh, tautan tambahan) dan deadline.
2. Peserta mengisi form: konfirmasi hadir/izin, nominal dan metode shodaqoh (nominal minimal sesuai ketetapan event, boleh lebih).
3. Jika memilih QRIS, sistem menampilkan QRIS statis milik ketua KMM desa.
4. Bendahara memverifikasi shodaqoh; rekap tersedia untuk ketua dan sekretaris KMM desa.

## 9. Model Data (Garis Besar)

| Tabel | Isi utama |
| --- | --- |
| `desa` / `kelompok` | Data desa dan kelompok (`kelompok.desa_id`) |
| `users` | Akun non-peserta: nama, role, `kelompok_id` (null = tingkat desa), PIN hash, QR token hash, status |
| `peserta` | Data peserta, `kelompok_id`, QR token hash, status aktif |
| `passkeys` | Credential WebAuthn untuk user atau peserta |
| `events` | Jadwal pengajian: jenis (rutin/besar), tanggal, lokasi, cakupan (semua kelompok atau kelompok tertentu), deadline, nominal shodaqoh minimum (event besar) |
| `event_form_fields` | Elemen tambahan event besar (tautan, kolom isian) |
| `presensi` | `event_id`, `peserta_id`, status (hadir/terlambat/izin/alpa), waktu, pencatat, metode (QR/manual) |
| `izin` | Pengajuan izin peserta: event, alasan, status (menunggu/disetujui/ditolak), pemroses, waktu proses, alasan penolakan |
| `event_responses` | Respons form event besar: kehadiran, nominal, metode shodaqoh, status konfirmasi bendahara; shodaqoh kas desa disimpan terpisah dengan struktur serupa |
| `notulensi` | Catatan musyawarah beserta lampiran |
| `kas_transaksi` | Pemasukan/pengeluaran kas desa (bentuk cash atau saldo, soft delete) |
| `tabungan_transaksi` | Setoran/penarikan tabungan per peserta |
| `settings` | Nama web, logo, path QRIS statis |
| `audit_logs` | Log aktivitas seluruh proses tambah/ubah/hapus dan transaksi keuangan (pelaku, aksi, data lama dan baru) |

Catatan: sesi presensi disimpan di tabel event\_sesi (satu sesi untuk pengajian rutin, satu atau lebih untuk event besar) dan presensi mengacu ke sesi; usia dan kategori usia peserta dihitung dari tanggal lahir dengan master tabel kategori\_usia (tidak disimpan di tabel peserta); foto peserta wajib (kolom foto\_path) dengan permohonan pergantian foto di tabel peserta\_foto\_request; gunakan foreign key, indeks pada `kelompok_id`, `event_id`, `peserta_id`, dan kolom tanggal; nominal uang disimpan sebagai `DECIMAL`/integer (rupiah), bukan float.

## 10. Arsitektur & Struktur Proyek

```
/app
  /Controllers   /Models   /Middleware   /Views   /Services
/config
/db
  /migrations    (Phinx)
  /seeds         (seeder ketua KMM desa dari .env)
/public          (index.php, assets, upload publik terbatas)
/storage         (uploads, logs - tidak publik)
/vendor
.env
phinx.php
composer.json
```

- Pola MVC sederhana dengan front controller (`public/index.php`) dan router ringan.
- Middleware: autentikasi, otorisasi per role, pembatasan cakupan (desa/kelompok), CSRF.
- `phinx.php` membaca konfigurasi database dari `.env`.
- Seluruh perubahan skema melalui migrasi Phinx; tidak ada perubahan manual di database produksi.

## 11. Kebutuhan Non-Fungsional

- **Keamanan**: HTTPS wajib, hashing PIN, token QR acak panjang, prepared statement, CSRF, rate limiting login, validasi upload.
- **Performa**: halaman utama kurang dari 2 detik pada koneksi seluler normal; paginasi sisi server. Skala awal 30-250 peserta dan 3-8 kelompok; desain data tidak membatasi jumlah untuk penggunaan jangka panjang.
- **Ketersediaan data**: backup database berkala (cron/manual dari panel hosting).
- **Kompatibilitas**: browser modern Android/iOS dan desktop; kamera dan WebAuthn memerlukan HTTPS.
- **Kemudahan pemeliharaan**: kode terstruktur, migrasi terversi, `.env` untuk konfigurasi.
- **Privasi**: data peserta hanya dapat diakses oleh role dan cakupan yang berwenang.

## 12. Keputusan & Pertanyaan Terbuka

1. **Persetujuan izin**: izin pengajian rutin disetujui atau ditolak oleh ketua KMM desa atau divisi administrasi; pemroses dan waktunya dicatat.
2. **Akses lihat**: divisi administrasi dan ketua KMM kelompok dapat melihat menu lain (rekap presensi, event, izin) sesuai cakupannya.
3. **Cakupan event**: event dibuat di tingkat desa dan dapat ditujukan ke semua kelompok atau kelompok tertentu.
4. **Data kelompok**: dikelola ketua KMM desa.
5. **Shodaqoh**: ada shodaqoh kas KMM desa dan shodaqoh event besar (nominal minimum ditetapkan per event, peserta boleh menambah di atasnya); keduanya dikonfirmasi bendahara, shodaqoh event dicatat terpisah dari kas.
6. **Kas dan tabungan**: seluruhnya dikelola bendahara desa (tidak ada bendahara kelompok).
7. **Peserta tanpa PIN**: tetap QR saja di versi 1; PIN opsional dipertimbangkan di versi berikutnya.
8. **Hosting**: SSH, Composer, dan cron job tersedia.
9. **Skala**: perkiraan 30-250 peserta dan 3-8 kelompok, tanpa pembatasan karena untuk penggunaan jangka panjang.

**Pertanyaan terbuka**: tidak ada saat ini.

## 13. Rencana Rilis

| Fase | Cakupan |
| --- | --- |
| 1. Fondasi | Struktur proyek, Phinx, seeder ketua dari `.env`, autentikasi QR + PIN, role dan middleware cakupan, layout sidebar/navbar |
| 2. Data Master | Kelompok, peserta, manajemen akun, pengaturan situs (nama, logo, QRIS), cetak QR |
| 3. Pengajian | Jadwal rutin, presensi QR, perizinan, dashboard peserta |
| 4. Event Besar | Form event, shodaqoh tunai/QRIS, rekap dan ekspor |
| 5. Sekretariat & Keuangan | Notulensi, kas desa, tabungan peserta, verifikasi shodaqoh |
| 6. Passkey & Penyempurnaan | Fast-login passkey, audit log, PWA, uji keamanan, backup, dokumentasi |

## 14. Kriteria Keberhasilan

- Seluruh role hanya dapat mengakses fitur dan data sesuai cakupan (terbukti lewat pengujian per role).
- Presensi QR tercatat tanpa duplikasi dan dapat direkap per event/kelompok/peserta.
- Peserta dapat mengajukan izin dan mengisi form event tanpa bantuan pengurus.
- Saldo kas dan tabungan konsisten dengan riwayat transaksi.
- Aplikasi berjalan stabil di shared hosting target dengan HTTPS dan passkey berfungsi.
