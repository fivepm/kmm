# Spesifikasi Database KMM Desa & Kelompok

Acuan untuk migrasi Phinx. Sumber kebenaran fungsional: `docs/PRD.md`.

## Konvensi

- MySQL/MariaDB, engine InnoDB, charset `utf8mb4`, collation `utf8mb4_unicode_ci`.
- Primary key: `id` `INT UNSIGNED AUTO_INCREMENT` (kecuali dinyatakan lain).
- Uang: `BIGINT UNSIGNED` dalam rupiah (tanpa desimal). Jangan pakai float.
- Waktu: `DATETIME` UTC-agnostik; set zona waktu aplikasi `Asia/Jakarta`. Semua tabel utama punya `created_at`, `updated_at` (kecuali log).
- Semua foreign key eksplisit. `ON DELETE RESTRICT` secara default; data transaksi tidak boleh terhapus berantai.
- Soft delete lewat kolom `aktif` (TINYINT(1)) untuk akun, peserta, dan kelompok. Tabel transaksi tidak dihapus, dikoreksi dengan transaksi pembalik.
- Token QR tidak pernah disimpan mentah, hanya hash SHA-256 (`CHAR(64)`).
- Urutan migrasi sesuai urutan tabel di bawah (satu file migrasi per tabel, nama `YYYYMMDDHHMMSS_create_<tabel>`).

## Tabel

### 1. desa
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| nama | VARCHAR(100) NOT NULL | |
| created_at, updated_at | DATETIME | |

Seeder membuat satu baris dari `.env` (`DESA_NAMA`).

### 2. kelompok
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| desa_id | INT UNSIGNED FK desa.id | |
| nama | VARCHAR(100) NOT NULL | |
| kode | VARCHAR(20) NOT NULL | UNIQUE |
| aktif | TINYINT(1) DEFAULT 1 | |
| created_at, updated_at | DATETIME | |

### 3. users (akun non-peserta)
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| nama | VARCHAR(100) NOT NULL | |
| role | ENUM('pembina_desa','pembina_kelompok','ketua_desa','sekretaris_desa','bendahara_desa','divisi_administrasi','divisi_presensi','ketua_kelompok') NOT NULL | |
| desa_id | INT UNSIGNED FK desa.id | |
| kelompok_id | INT UNSIGNED NULL FK kelompok.id | NULL = tingkat desa. Wajib terisi untuk `pembina_kelompok` dan `ketua_kelompok`, wajib NULL untuk role lain (validasi di aplikasi) |
| pin_hash | VARCHAR(255) NOT NULL | `password_hash()` |
| qr_token_hash | CHAR(64) NOT NULL | UNIQUE |
| qr_version | INT UNSIGNED DEFAULT 1 | naik setiap regenerasi QR |
| aktif | TINYINT(1) DEFAULT 1 | |
| failed_pin_attempts | TINYINT UNSIGNED DEFAULT 0 | |
| locked_until | DATETIME NULL | |
| last_login_at | DATETIME NULL | |
| created_at, updated_at | DATETIME | |

Indeks: `(role)`, `(kelompok_id)`.

### 4. peserta
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| kelompok_id | INT UNSIGNED FK kelompok.id | |
| nama | VARCHAR(100) NOT NULL | |
| tempat_lahir | VARCHAR(100) NOT NULL | |
| tanggal_lahir | DATE NOT NULL | |
| jenis_kelamin | ENUM('L','P') NOT NULL | L = laki-laki, P = perempuan |
| domisili | VARCHAR(255) NOT NULL | |
| no_wa | VARCHAR(20) NULL | nomor WhatsApp peserta; simpan format 62xxxxxxxxxx |
| nama_ayah | VARCHAR(100) NULL | |
| no_wa_ayah | VARCHAR(20) NULL | |
| nama_ibu | VARCHAR(100) NULL | |
| no_wa_ibu | VARCHAR(20) NULL | |
| foto_path | VARCHAR(255) NOT NULL | foto wajib berrasio 3:4 (600x800 px); path relatif di `storage/uploads/peserta/`, bukan folder publik |
| qr_token_hash | CHAR(64) NOT NULL | UNIQUE |
| qr_version | INT UNSIGNED DEFAULT 1 | |
| aktif | TINYINT(1) DEFAULT 1 | |
| created_by | INT UNSIGNED FK users.id | |
| created_at, updated_at | DATETIME | |

Indeks: `(kelompok_id, aktif)`, `(nama)`. Data peserta bersifat pribadi (termasuk kontak orang tua): batasi akses sesuai matriks hak akses dan untuk log aktivitas, simpan hanya kolom yang berubah pada `data_lama` dan `data_baru`.

### 4a. peserta_foto_request (permohonan pergantian foto)
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| peserta_id | INT UNSIGNED FK peserta.id | |
| foto_baru_path | VARCHAR(255) NOT NULL | berrasio 3:4 (hasil alat crop); disimpan di `storage/uploads/peserta_pending/` sampai diproses |
| status | ENUM('menunggu','disetujui','ditolak') DEFAULT 'menunggu' | |
| diproses_oleh | INT UNSIGNED NULL FK users.id | hanya `ketua_desa` atau `divisi_administrasi` |
| diproses_at | DATETIME NULL | |
| alasan_penolakan | VARCHAR(255) NULL | |
| created_at, updated_at | DATETIME | |

Indeks `(peserta_id, status)`. Hanya boleh ada satu permohonan berstatus `menunggu` per peserta (cek di aplikasi). Saat disetujui, dalam satu transaksi: pindahkan file baru menjadi foto aktif, ubah `peserta.foto_path`, set status, tulis `audit_logs`; hapus file lama setelah transaksi berhasil. Saat ditolak, file pending dihapus. Foto lama tidak berubah sampai permohonan disetujui.

### 4b. kategori_usia
Master kategori usia dan jenjangnya; dikelola ketua KMM desa. Usia dan kategori usia peserta TIDAK disimpan sebagai kolom di `peserta` (akan basi seiring waktu); keduanya dihitung saat query dari `tanggal_lahir`.

| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| nama | VARCHAR(50) NOT NULL | UNIQUE; contoh "Pra-remaja", "Remaja", "Dewasa" (nama bebas ditentukan ketua) |
| usia_min | TINYINT UNSIGNED NOT NULL | batas bawah, inklusif |
| usia_max | TINYINT UNSIGNED NULL | batas atas, inklusif; NULL = tanpa batas atas |
| urutan | SMALLINT UNSIGNED DEFAULT 0 | urutan tampil |
| aktif | TINYINT(1) DEFAULT 1 | |
| created_at, updated_at | DATETIME | |

Aturan: `usia_min <= usia_max`; rentang kategori aktif tidak boleh tumpang tindih (validasi di aplikasi dalam satu transaksi). Halaman pengaturan menampilkan peringatan bila ada celah rentang. Peserta yang usianya tidak masuk rentang mana pun ditampilkan sebagai "Belum terkategori". Tidak ada seeder bawaan; ketua KMM desa mengisinya.

Pola query (usia dihitung dari hari ini):

```sql
SELECT p.*,
       TIMESTAMPDIFF(YEAR, p.tanggal_lahir, CURDATE()) AS usia,
       k.nama AS kategori_usia
FROM peserta p
LEFT JOIN kategori_usia k
  ON k.aktif = 1
 AND TIMESTAMPDIFF(YEAR, p.tanggal_lahir, CURDATE()) BETWEEN k.usia_min AND COALESCE(k.usia_max, 255);
```

Bungkus pola ini di satu method/Model (atau SQL VIEW lewat migrasi) agar semua daftar, filter, dan rekap memakai definisi yang sama.

### 5. passkeys
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| owner_type | ENUM('user','peserta') NOT NULL | |
| owner_id | INT UNSIGNED NOT NULL | id di `users` atau `peserta` (dicek di aplikasi) |
| credential_id | VARBINARY(255) NOT NULL | UNIQUE |
| public_key | BLOB NOT NULL | |
| sign_count | INT UNSIGNED DEFAULT 0 | |
| transports | VARCHAR(100) NULL | |
| nama_perangkat | VARCHAR(100) NULL | |
| created_at | DATETIME | |
| last_used_at | DATETIME NULL | |

Indeks: `(owner_type, owner_id)`.

### 6. login_attempts
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| ip | VARCHAR(45) NOT NULL | |
| identifier | CHAR(64) NULL | hash token QR yang dicoba |
| berhasil | TINYINT(1) NOT NULL | |
| created_at | DATETIME | |

Indeks: `(ip, created_at)`, `(identifier, created_at)`. Dibersihkan berkala lewat cron.

### 6a. perangkat_login
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| owner_type | ENUM('user','peserta') NOT NULL | |
| owner_id | INT UNSIGNED NOT NULL | id di `users` atau `peserta` |
| selector | CHAR(32) NOT NULL | UNIQUE; pengenal publik token |
| validator_hash | CHAR(64) NOT NULL | SHA-256 dari validator mentah |
| prev_validator_hash | CHAR(64) NULL | hash validator sebelumnya (toleransi 60 detik) |
| rotated_at | DATETIME NULL | waktu rotasi terakhir |
| user_agent | VARCHAR(255) NULL | ringkasan browser & OS |
| ip_singkat | VARCHAR(45) NULL | IP ringkas (/24 IPv4 atau /48 IPv6) |
| created_at | DATETIME NOT NULL | |
| last_used_at | DATETIME NULL | |
| expires_at | DATETIME NOT NULL | batas berlaku token saat ini |
| absolute_expires_at | DATETIME NOT NULL | batas mutlak sejak dibuat (peserta/non-peserta dari `settings`) |
| revoked_at | DATETIME NULL | waktu pencabutan |

Indeks: `(owner_type, owner_id)`, `(expires_at)`, `(revoked_at)`. Dibersihkan berkala lewat cron bersama `login_attempts`.

### 7. events
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| desa_id | INT UNSIGNED FK desa.id | |
| jenis | ENUM('rutin','besar') NOT NULL | |
| judul | VARCHAR(150) NOT NULL | |
| deskripsi | TEXT NULL | |
| mulai_at | DATETIME NOT NULL | |
| selesai_at | DATETIME NULL | |
| lokasi | VARCHAR(150) NULL | |
| target | ENUM('semua','kelompok_tertentu') DEFAULT 'semua' | |
| status | ENUM('draft','terbuka','ditutup') DEFAULT 'draft' | |
| deadline_form | DATETIME NULL | hanya event besar |
| nominal_shodaqoh_min | BIGINT UNSIGNED NULL | hanya event besar; nominal minimum, peserta boleh lebih |
| created_by | INT UNSIGNED FK users.id | ketua_desa atau sekretaris_desa |
| created_at, updated_at | DATETIME | |

Indeks: `(jenis, mulai_at)`, `(status)`.

### 7a. event_sesi
Sesi presensi per event. Event `rutin` otomatis mendapat satu sesi saat dibuat. Event `besar` dapat memiliki satu sesi atau lebih; jumlahnya ditentukan ketua KMM desa atau sekretaris KMM desa saat membuat event (minimal satu).

| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| event_id | INT UNSIGNED FK events.id | |
| urutan | SMALLINT UNSIGNED NOT NULL | 1, 2, 3, ... |
| nama | VARCHAR(100) NOT NULL | contoh "Sesi 1" atau "Sesi Pagi" |
| mulai_at | DATETIME NOT NULL | waktu acara/sesi dimulai |
| selesai_at | DATETIME NOT NULL | waktu acara/sesi selesai; harus setelah `mulai_at` |
| alpa_diproses_at | DATETIME NULL | terisi saat pemrosesan alpa otomatis selesai (mencegah diproses dua kali) |
| created_at, updated_at | DATETIME | |

UNIQUE `(event_id, urutan)`.

Jendela presensi (tidak ada status buka/tutup manual; semuanya turunan dari waktu):

- **Dibuka**: 15 menit sebelum `mulai_at`.
- **Ditutup**: saat `selesai_at`.
- **Hadir**: presensi tercatat sejak jendela dibuka sampai 15 menit setelah `mulai_at`.
- **Terlambat**: presensi tercatat lebih dari 15 menit setelah `mulai_at` sampai `selesai_at`.
- Angka 15 menit disimpan di `settings`: `presensi_buka_menit` (bawaan 15) dan `presensi_toleransi_menit` (bawaan 15).
- Event `rutin`: satu sesi dibuat otomatis dengan `mulai_at` dan `selesai_at` dari event (keduanya wajib diisi untuk event rutin).
- Event `besar`: setiap sesi punya `nama`, `mulai_at`, dan `selesai_at` sendiri yang diisi pembuat event; `events.mulai_at` dan `events.selesai_at` diisi dari sesi paling awal dan paling akhir.

### 8. event_kelompok
Dipakai bila `target = 'kelompok_tertentu'`. Untuk `semua`, aplikasi menganggap seluruh kelompok aktif.

| Kolom | Tipe |
|---|---|
| event_id | INT UNSIGNED FK events.id |
| kelompok_id | INT UNSIGNED FK kelompok.id |

PK gabungan `(event_id, kelompok_id)`.

### 9. event_form_fields
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| event_id | INT UNSIGNED FK events.id | ON DELETE CASCADE |
| tipe | ENUM('link','teks','pilihan') NOT NULL | `link` untuk tautan seperti Google Form |
| label | VARCHAR(150) NOT NULL | |
| nilai | TEXT NULL | URL untuk `link`; opsi dipisah baris untuk `pilihan` |
| wajib | TINYINT(1) DEFAULT 0 | |
| urutan | SMALLINT UNSIGNED DEFAULT 0 | |

### 10. presensi
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| event_id | INT UNSIGNED FK events.id | disalin dari sesi untuk mempermudah rekap |
| sesi_id | INT UNSIGNED FK event_sesi.id | |
| peserta_id | INT UNSIGNED FK peserta.id | |
| status | ENUM('hadir','terlambat','izin','alpa') NOT NULL | `hadir`/`terlambat` ditentukan dari `waktu` terhadap `event_sesi.mulai_at` |
| metode | ENUM('qr','manual','izin','otomatis') NOT NULL | `izin` = dari izin disetujui; `otomatis` = alpa setelah sesi selesai |
| dicatat_oleh | INT UNSIGNED NULL FK users.id | NULL untuk metode otomatis |
| waktu | DATETIME NOT NULL | |
| catatan | VARCHAR(255) NULL | |

UNIQUE `(sesi_id, peserta_id)` mencegah presensi ganda per sesi. Indeks: `(event_id)`, `(peserta_id)`.

### 11. izin
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| event_id | INT UNSIGNED FK events.id | hanya event `rutin` |
| peserta_id | INT UNSIGNED FK peserta.id | |
| alasan | VARCHAR(255) NOT NULL | |
| status | ENUM('menunggu','disetujui','ditolak') DEFAULT 'menunggu' | |
| diproses_oleh | INT UNSIGNED NULL FK users.id | hanya `ketua_desa` atau `divisi_administrasi` |
| diproses_at | DATETIME NULL | |
| alasan_penolakan | VARCHAR(255) NULL | |
| created_at, updated_at | DATETIME | |

UNIQUE `(event_id, peserta_id)`. Saat disetujui, aplikasi membuat/ubah baris `presensi` dengan status `izin`, metode `izin`, dalam satu transaksi.

### 12. event_responses (form event besar)
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| event_id | INT UNSIGNED FK events.id | |
| peserta_id | INT UNSIGNED FK peserta.id | |
| kehadiran | ENUM('hadir','izin') NOT NULL | |
| alasan_izin | VARCHAR(255) NULL | wajib bila `izin` |
| nominal_shodaqoh | BIGINT UNSIGNED DEFAULT 0 | harus >= `events.nominal_shodaqoh_min` bila hadir; boleh lebih |
| metode_shodaqoh | ENUM('tunai','qris') NULL | |
| jawaban_tambahan | JSON NULL | jawaban `event_form_fields` (MariaDB: LONGTEXT) |
| status_konfirmasi | ENUM('belum','dikonfirmasi','ditolak') DEFAULT 'belum' | oleh bendahara |
| dikonfirmasi_oleh | INT UNSIGNED NULL FK users.id | |
| dikonfirmasi_at | DATETIME NULL | |
| created_at, updated_at | DATETIME | |

UNIQUE `(event_id, peserta_id)`. Shodaqoh event dicatat terpisah dari kas.

### 13. shodaqoh_kas
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| peserta_id | INT UNSIGNED FK peserta.id | |
| nominal | BIGINT UNSIGNED NOT NULL | > 0 |
| metode | ENUM('tunai','qris') NOT NULL | |
| status_konfirmasi | ENUM('belum','dikonfirmasi','ditolak') DEFAULT 'belum' | |
| dibuat_oleh | INT UNSIGNED NULL FK users.id | terisi bila bendahara menginput langsung; NULL bila diajukan peserta |
| dikonfirmasi_oleh | INT UNSIGNED NULL FK users.id | |
| dikonfirmasi_at | DATETIME NULL | |
| created_at | DATETIME | |

Bila diinput bendahara, baris langsung `dikonfirmasi` (oleh bendahara yang sama). Saat dikonfirmasi, aplikasi membuat satu baris `kas_transaksi` (sumber `shodaqoh_kas`) dalam transaksi database yang sama.

### 14. kas_transaksi
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| desa_id | INT UNSIGNED FK desa.id | |
| tanggal | DATE NOT NULL | |
| jenis | ENUM('masuk','keluar') NOT NULL | |
| bentuk | ENUM('cash','saldo') NOT NULL | ditentukan bendahara; `cash` = uang tunai, `saldo` = non-tunai (rekening/e-wallet/QRIS) |
| kategori | VARCHAR(80) NOT NULL | |
| nominal | BIGINT UNSIGNED NOT NULL | > 0 |
| keterangan | VARCHAR(255) NULL | |
| bukti_path | VARCHAR(255) NULL | |
| sumber | ENUM('manual','shodaqoh_kas') DEFAULT 'manual' | |
| shodaqoh_kas_id | INT UNSIGNED NULL UNIQUE FK shodaqoh_kas.id | |
| created_by | INT UNSIGNED FK users.id | bendahara_desa |
| created_at, updated_at | DATETIME | |
| dihapus_at | DATETIME NULL | soft delete; baris yang dihapus tidak dihitung ke saldo |

Saldo dihitung dari transaksi yang belum dihapus (`SUM` masuk dikurangi keluar), bukan disimpan sebagai kolom, dan dilaporkan terpisah per `bentuk` (cash, saldo) beserta totalnya. Shodaqoh kas yang dikonfirmasi otomatis berbentuk `cash` bila metodenya `tunai` dan `saldo` bila `qris`. Bendahara dapat mengubah atau menghapus (soft delete) transaksi; setiap perubahan tercatat di `audit_logs` dengan data lama dan baru.

### 15. tabungan_transaksi
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| peserta_id | INT UNSIGNED FK peserta.id | |
| tanggal | DATE NOT NULL | |
| jenis | ENUM('setor','tarik') NOT NULL | |
| nominal | BIGINT UNSIGNED NOT NULL | > 0 |
| keterangan | VARCHAR(255) NULL | |
| created_by | INT UNSIGNED FK users.id | bendahara_desa; setoran dan penarikan manual per peserta |
| created_at, updated_at | DATETIME | |
| dihapus_at | DATETIME NULL | soft delete; tidak dihitung ke saldo | |

Indeks `(peserta_id, tanggal)`. Penarikan tidak boleh melebihi saldo; cek saldo dengan `SELECT ... FOR UPDATE` di dalam transaksi.

### 15a. tabungan_pengajuan (pengajuan setoran/penarikan oleh peserta)
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| peserta_id | INT UNSIGNED FK peserta.id | |
| jenis | ENUM('setor','tarik') NOT NULL | |
| nominal | BIGINT UNSIGNED NOT NULL | > 0 |
| metode | ENUM('tunai','qris') NULL | hanya untuk `setor` |
| catatan | VARCHAR(255) NULL | catatan peserta |
| status | ENUM('menunggu','disetujui','ditolak','dibatalkan') DEFAULT 'menunggu' | |
| diproses_oleh | INT UNSIGNED NULL FK users.id | hanya `bendahara_desa` |
| diproses_at | DATETIME NULL | |
| alasan_penolakan | VARCHAR(255) NULL | wajib bila `ditolak` |
| tabungan_transaksi_id | BIGINT UNSIGNED NULL UNIQUE FK tabungan_transaksi.id | terisi saat disetujui |
| created_at, updated_at | DATETIME | |

Indeks `(peserta_id, status)`, `(status, jenis, created_at)`.

Aturan:

- Maksimal satu pengajuan `menunggu` per `peserta_id` dan `jenis` (cek di aplikasi, dalam transaksi dengan penguncian baris peserta).
- Penarikan: `nominal` tidak boleh melebihi saldo tersedia = saldo tabungan (transaksi belum dihapus) dikurangi jumlah pengajuan `tarik` lain yang masih `menunggu`. Pemeriksaan diulang saat disetujui.
- Persetujuan dalam satu transaksi database: kunci baris pengajuan dan peserta (`SELECT ... FOR UPDATE`), pastikan status masih `menunggu` (idempoten untuk klik ganda atau dua proses bersamaan), buat satu `tabungan_transaksi` (`setor` atau `tarik`) dengan `created_by` = bendahara, isi `tabungan_transaksi_id`, ubah status, dan tulis `audit_logs`.
- Penolakan wajib `alasan_penolakan`. Peserta dapat mengubah status menjadi `dibatalkan` hanya untuk pengajuan miliknya yang masih `menunggu`.
- Saldo tidak berubah selama pengajuan `menunggu`. Tabungan peserta terpisah dari `kas_transaksi`.
- Semua tindakan (ajukan, batal, setujui, tolak) tercatat di `audit_logs`.

### 16. notulensi
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| desa_id | INT UNSIGNED FK desa.id | |
| judul | VARCHAR(150) NOT NULL | |
| tanggal | DATE NOT NULL | |
| tempat | VARCHAR(150) NULL | |
| peserta_rapat | TEXT NULL | |
| agenda | TEXT NULL | |
| hasil | MEDIUMTEXT NULL | hasil/keputusan |
| created_by | INT UNSIGNED FK users.id | sekretaris_desa |
| created_at, updated_at | DATETIME | |

Indeks `(tanggal)`; FULLTEXT `(judul)` opsional.

### 17. notulensi_lampiran
| Kolom | Tipe |
|---|---|
| id | INT UNSIGNED PK |
| notulensi_id | INT UNSIGNED FK notulensi.id (ON DELETE CASCADE) |
| path | VARCHAR(255) NOT NULL |
| nama_asli | VARCHAR(255) NOT NULL |
| mime | VARCHAR(100) NOT NULL |
| ukuran | INT UNSIGNED NOT NULL |
| created_at | DATETIME |

### 18. settings
| Kolom | Tipe | Keterangan |
|---|---|---|
| kunci | VARCHAR(50) PK | `nama_web`, `logo_path`, `qris_path` |
| nilai | TEXT NULL | |
| updated_by | INT UNSIGNED NULL FK users.id | hanya ketua_desa |
| updated_at | DATETIME | |

### 19. audit_logs (log aktivitas)
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| actor_type | ENUM('user','peserta','sistem') NOT NULL | |
| actor_id | INT UNSIGNED NULL | |
| modul | VARCHAR(40) NOT NULL | contoh `kas`, `tabungan`, `shodaqoh_kas`, `event`, `peserta`, `akun`, `izin`, `presensi`, `notulensi`, `pengaturan`, `auth` |
| aksi | VARCHAR(60) NOT NULL | `create`, `update`, `delete`, atau aksi khusus seperti `login`, `izin.setujui`, `shodaqoh.konfirmasi` |
| entitas | VARCHAR(60) NULL | nama tabel |
| entitas_id | BIGINT UNSIGNED NULL | |
| data_lama | JSON NULL | kondisi sebelum (update/delete); MariaDB: LONGTEXT |
| data_baru | JSON NULL | kondisi sesudah (create/update) |
| keterangan | VARCHAR(255) NULL | ringkasan yang mudah dibaca |
| ip | VARCHAR(45) NULL | |
| user_agent | VARCHAR(255) NULL | |
| created_at | DATETIME | |

Indeks `(actor_type, actor_id)`, `(modul, aksi)`, `(entitas, entitas_id)`, `(created_at)`.

Aturan log aktivitas:

- Semua proses tambah, ubah, dan hapus di seluruh modul dicatat, termasuk semua transaksi kas masuk/keluar, tabungan peserta, shodaqoh kas, dan shodaqoh/respons event.
- Log ditulis dalam transaksi database yang sama dengan aksinya, sehingga aksi yang gagal tidak meninggalkan log palsu dan aksi yang berhasil selalu punya log.
- Log bersifat append-only: tidak ada endpoint ubah atau hapus log.
- `data_lama` dan `data_baru` tidak boleh memuat PIN, hash PIN, atau token QR.
- Log aktivitas dapat dilihat ketua KMM desa.

### 20. wa_outbox (antrean dan riwayat WhatsApp)
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| jenis | VARCHAR(60) NOT NULL | kode jenis notifikasi, contoh `izin.disetujui` |
| penerima_tipe | ENUM('peserta','ayah','ibu','user') NOT NULL | |
| penerima_id | INT UNSIGNED NOT NULL | id peserta atau user |
| tujuan | VARCHAR(20) NOT NULL | nomor format 62xxxxxxxxxx, disalin saat pesan dibuat |
| pesan | TEXT NOT NULL | tidak boleh memuat PIN atau token QR |
| entitas | VARCHAR(60) NULL | referensi sumber (nama tabel) |
| entitas_id | BIGINT UNSIGNED NULL | |
| status | ENUM('antri','diproses','terkirim','gagal','dibatalkan') DEFAULT 'antri' | |
| percobaan | TINYINT UNSIGNED DEFAULT 0 | maksimal 3 |
| jadwal_kirim | DATETIME NOT NULL | dipakai untuk jeda percobaan ulang |
| terkirim_at | DATETIME NULL | |
| provider_message_id | VARCHAR(100) NULL | |
| error | VARCHAR(255) NULL | |
| created_at, updated_at | DATETIME | |

Indeks `(status, jadwal_kirim)`, `(penerima_tipe, penerima_id)`, `(created_at)`. UNIQUE `(jenis, entitas, entitas_id, penerima_tipe, penerima_id)` mencegah pesan ganda untuk kejadian yang sama (untuk pengingat, `entitas_id` = id event dan `jenis` membedakan H-n). Pesan dibuat dalam transaksi database yang sama dengan aksi pemicunya, sehingga tidak ada pesan untuk aksi yang gagal.

Kunci `settings` tambahan: `wa_aktif` (0/1, saklar global). Status aktif per jenis ada di `wa_template.aktif`. Kredensial penyedia tidak disimpan di `settings`.

### 21. wa_template (template pesan WhatsApp)
Satu baris per jenis notifikasi. Jenis bersifat tetap (terikat kejadian di sistem), tidak dapat ditambah atau dihapus pengguna; ketua KMM desa mengatur isi, penerima, status aktif, dan jadwal pengingat.

| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| jenis | VARCHAR(60) NOT NULL | UNIQUE; kode jenis (lihat daftar di bawah) |
| nama | VARCHAR(100) NOT NULL | nama yang tampil di menu |
| deskripsi | VARCHAR(255) NOT NULL | kapan pesan ini dikirim |
| penerima | SET('peserta','ayah','ibu') NOT NULL | dapat diubah ketua; bawaan sesuai tabel di bawah |
| isi | TEXT NOT NULL | template dengan placeholder `{nama}`; maksimal 1000 karakter |
| aktif | TINYINT(1) DEFAULT 1 | `presensi.alpa` bawaannya 0 |
| hari_sebelum | TINYINT UNSIGNED NULL | hanya jenis pengingat: dikirim H-n (bawaan 1) |
| updated_by | INT UNSIGNED NULL FK users.id | |
| created_at, updated_at | DATETIME | |

Isi bawaan (untuk seeder dan tombol "reset ke default") disimpan di kode (`WaTemplateDefaults`), bukan di database.

Jenis notifikasi tetap:

| Kode jenis | Dikirim saat | Penerima bawaan | Placeholder yang boleh dipakai |
|---|---|---|---|
| `izin.disetujui` | izin pengajian rutin disetujui | peserta | `{nama_peserta}` `{nama_event}` `{tanggal_event}` `{nama_web}` |
| `izin.ditolak` | izin ditolak | peserta | `{nama_peserta}` `{nama_event}` `{tanggal_event}` `{alasan_penolakan}` `{nama_web}` |
| `event.pengingat` | H-n sebelum event | peserta | `{nama_peserta}` `{nama_event}` `{jenis_event}` `{tanggal_event}` `{lokasi}` `{nama_web}` |
| `form.pengingat_deadline` | H-n sebelum deadline form event besar, hanya untuk peserta yang belum mengisi | peserta | `{nama_peserta}` `{nama_event}` `{deadline_form}` `{nama_web}` |
| `shodaqoh.dikonfirmasi` | bendahara mengonfirmasi shodaqoh (kas atau event) | peserta | `{nama_peserta}` `{nominal}` `{metode}` `{tujuan_shodaqoh}` `{nama_web}` |
| `foto.disetujui` | permohonan ganti foto disetujui | peserta | `{nama_peserta}` `{nama_web}` |
| `foto.ditolak` | permohonan ganti foto ditolak | peserta | `{nama_peserta}` `{alasan_penolakan}` `{nama_web}` |
| `presensi.alpa` | sesi selesai dan peserta tercatat alpa | ayah, ibu (nonaktif bawaan) | `{nama_peserta}` `{nama_ayah}` `{nama_ibu}` `{nama_event}` `{tanggal_event}` `{nama_web}` |

Nilai placeholder diformat sistem: tanggal dalam bahasa Indonesia, `{nominal}` sebagai `Rp 50.000`, `{metode}` sebagai `Tunai` atau `QRIS`, `{tujuan_shodaqoh}` sebagai `Kas KMM Desa` atau nama event.

Template bawaan:

- `izin.disetujui`: "Assalamu'alaikum {nama_peserta}. Izin Anda untuk {nama_event} ({tanggal_event}) telah disetujui. Terima kasih. - {nama_web}"
- `izin.ditolak`: "Assalamu'alaikum {nama_peserta}. Izin Anda untuk {nama_event} ({tanggal_event}) belum dapat disetujui. Alasan: {alasan_penolakan}. Silakan hubungi pengurus bila ada pertanyaan. - {nama_web}"
- `event.pengingat`: "Assalamu'alaikum {nama_peserta}. Pengingat: {nama_event} akan dilaksanakan pada {tanggal_event} di {lokasi}. Semoga dapat hadir. - {nama_web}"
- `form.pengingat_deadline`: "Assalamu'alaikum {nama_peserta}. Form konfirmasi {nama_event} akan ditutup pada {deadline_form}. Mohon segera mengisinya di aplikasi. - {nama_web}"
- `shodaqoh.dikonfirmasi`: "Assalamu'alaikum {nama_peserta}. Shodaqoh Anda sebesar {nominal} melalui {metode} untuk {tujuan_shodaqoh} telah dikonfirmasi bendahara. Jazakumullahu khairan. - {nama_web}"
- `foto.disetujui`: "Assalamu'alaikum {nama_peserta}. Permohonan pergantian foto Anda telah disetujui. - {nama_web}"
- `foto.ditolak`: "Assalamu'alaikum {nama_peserta}. Permohonan pergantian foto Anda belum dapat disetujui. Alasan: {alasan_penolakan}. Silakan ajukan kembali dengan foto yang sesuai. - {nama_web}"
- `presensi.alpa`: "Assalamu'alaikum. Kami informasikan bahwa {nama_peserta} tercatat tidak hadir pada {nama_event} ({tanggal_event}). Mohon konfirmasinya kepada pengurus bila ada kendala. - {nama_web}"

## Seeder akun ketua KMM desa

Variabel `.env` (nama final):

```
APP_ENV=production
APP_URL=https://domain-anda.id
DB_HOST=localhost
DB_NAME=
DB_USER=
DB_PASS=
DESA_NAMA=
KETUA_NAMA=
KETUA_PIN=
KETUA_QR_TOKEN=            # kosongkan agar digenerate; token mentah dicetak sekali di output seeder
WA_PROVIDER=
WA_API_URL=
WA_API_TOKEN=
WEBAUTHN_RP_ID=domain-anda.id
WEBAUTHN_RP_NAME=
WEBAUTHN_ORIGIN=https://domain-anda.id
```

Aturan seeder: idempoten (cek role `ketua_desa` sudah ada), hash PIN dengan `password_hash()`, hash token QR dengan SHA-256, buat baris `desa` bila belum ada, isi `settings` awal (`nama_web` dari `DESA_NAMA`). Tampilkan token QR mentah sekali di terminal agar bisa dicetak, lalu tidak pernah ditampilkan lagi.

## Aturan integritas yang harus ditegakkan di aplikasi

1. Satu presensi per peserta per event (UNIQUE sudah menjaga; tangani error duplikat dengan pesan yang jelas).
2. Presensi QR hanya diterima di dalam jendela presensi sesi yang dipilih (dari `mulai_at` dikurangi `presensi_buka_menit` sampai `selesai_at`); peserta harus aktif dan termasuk kelompok target event. Status `hadir` bila `waktu` <= `mulai_at` + `presensi_toleransi_menit`, selain itu `terlambat`. Waktu selalu memakai jam server (zona `Asia/Jakarta`).
3. Setelah `selesai_at` sebuah sesi lewat, cron `bin/presensi-tutup.php` (tiap 5 menit) memberi `alpa` (metode `otomatis`) kepada peserta target yang tidak punya presensi di sesi itu dan tidak berizin, lalu mengisi `alpa_diproses_at` (pemrosesan hanya sekali per sesi). Izin yang disetujui (event rutin) atau respons `izin` pada event besar berlaku untuk semua sesi event tersebut.
3a. Jumlah sesi event besar dapat diatur ketua KMM desa atau sekretaris KMM desa; jumlah sesi tidak boleh dikurangi bila sesi yang dihapus sudah memiliki presensi.
4. Persetujuan izin hanya oleh `ketua_desa` atau `divisi_administrasi`; catat `diproses_oleh` dan `diproses_at`.
5. Form event besar hanya bisa diisi/diubah peserta sebelum `deadline_form` dan selama `events.status = 'terbuka'`; nominal minimal `nominal_shodaqoh_min`.
6. Konfirmasi shodaqoh kas (termasuk input langsung oleh bendahara) dan pembuatan `kas_transaksi` dalam satu transaksi database.
7. Saldo tabungan tidak boleh negatif.
8. Setiap query data peserta/presensi/izin difilter berdasarkan cakupan role (desa = semua kelompok, kelompok = `kelompok_id` sendiri).
9. Setiap tambah, ubah, hapus, dan transaksi keuangan menulis `audit_logs` dalam transaksi database yang sama (lihat tabel 19).
10. Foto peserta wajib: pembuatan peserta ditolak tanpa foto yang valid. Foto hanya berganti lewat persetujuan `peserta_foto_request` (atau diubah langsung oleh pengelola data peserta lewat form edit, tercatat di log).
11. Usia dan kategori usia selalu dihitung dari `tanggal_lahir` dan `kategori_usia` yang aktif; jangan disimpan di tabel `peserta`. Perubahan kategori/jenjang oleh ketua KMM desa tercatat di `audit_logs`.
12. Pengiriman WhatsApp hanya lewat `wa_outbox` (tidak ada pemanggilan API gateway langsung dari controller). Pesan tidak boleh memuat PIN atau token QR.
13. Isi pesan dibuat dari `wa_template` saat pesan diantre dan disalin ke `wa_outbox.pesan`; mengubah template hanya memengaruhi pesan baru. Hanya placeholder yang terdaftar untuk jenisnya yang boleh dipakai; simpan template yang memuat placeholder lain ditolak.
14. Pengajuan tabungan hanya menjadi transaksi saat disetujui bendahara, secara atomik dan idempoten; saldo tersedia untuk penarikan memperhitungkan pengajuan penarikan yang masih menunggu (lihat tabel 15a).
