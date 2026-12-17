# Adapter Gateway WhatsApp

Dokumen ini merangkum cara kerja lapisan pengiriman WhatsApp di `app/Services/Wa/`.

## Arsitektur

1. **`WaGateway`** (`app/Services/Wa/WaGateway.php`): antarmuka tunggal dengan metode `name(): string` dan `send(string $nomor, string $pesan): WaSendResult`.
2. **`WaSendResult`** (`app/Services/Wa/WaSendResult.php`): objek hasil pengiriman (`sukses`, `providerMessageId`, `error`, `retryable`, `configError`, `httpStatus`, `retryAfterSeconds`).
3. **`WaGatewayFactory`** (`app/Services/Wa/WaGatewayFactory.php`): memilih adapter dari variabel lingkungan `WA_PROVIDER` (`log` atau `syncraft`; bawaan `log`).

Controller dan service aplikasi **tidak pernah** memanggil `WaGateway` secara langsung. Pengiriman dilakukan lewat tabel `wa_outbox` dan skrip cron `bin/wa-kirim.php`.

## Adapter `log`

`LogWaGateway` menulis catatan ringkas pengiriman ke `storage/logs/wa.log` (tanpa kredensial dan tanpa isi pesan penuh) dan mengembalikan status sukses palsu dengan ID `log-...`. Dipakai untuk pengembangan dan pengujian otomatis.

## Adapter `syncraft`

`SyncraftGateway` mengirim permintaan `POST {WA_API_URL}/send/text` dengan:
- Header `X-API-Key: {WA_API_TOKEN}`, `Content-Type: application/json`, `Accept: application/json`.
- Payload JSON `{"phone_number":"62xxxxxxxxxx","message":"..."}` (nomor dinormalisasi lewat `NomorWa::normalisasi()`).
- Timeout koneksi 5 detik, total timeout 15 detik, verifikasi TLS aktif (`CURLOPT_SSL_VERIFYPEER` & `CURLOPT_SSL_VERIFYHOST`), serta `CURLOPT_FOLLOWLOCATION = false`.

Pemetaan status HTTP:
- **200**: Sukses. Jika respons JSON memuat ID pesan (`message_id`, `messageId`, `id`, atau di bawah `data`), nilainya disimpan ke `provider_message_id`; jika tidak ada, disimpan `null`.
- **400**: Galat permanen (`retryable = false`). Pesan ditandai `gagal` tanpa diulang, potongan respons (maks 200 karakter, tanpa data sensitif) disimpan di `error`.
- **401 / 403 / 404**: Galat konfigurasi (`configError = true`). Batch cron berhenti seketika, pesan tetap berstatus `antri` tanpa menambah `percobaan`, dan peringatan ditampilkan di menu Pengaturan Notifikasi WhatsApp.
- **429 / 5xx / timeout / jaringan**: Galat sementara (`retryable = true`). Diulang hingga 3 kali; header `Retry-After` pada `429` dihormati.

## Memilih dan Menguji Adapter

Atur di `.env`:
```ini
WA_PROVIDER=syncraft
WA_API_URL=https://api.getsyncraft.com/v1
WA_API_TOKEN=isi_api_key_syncraft
WA_BATCH=10
WA_JEDA_MIN=3
WA_JEDA_MAX=6
```

Uji pengiriman satu pesan dari CLI (meminta konfirmasi ketik `ya`):
```bash
php bin/wa-tes.php 081234567890 "Uji koneksi WhatsApp KMM"
```

## Menambah Adapter Baru

1. Buat kelas baru di `app/Services/Wa/` yang mengimplementasikan `WaGateway`.
2. Petakan hasil HTTP/jaringan ke `WaSendResult::ok()`, `temporaryFailure()`, `permanentFailure()`, atau `configurationFailure()`.
3. Daftarkan nama provider baru pada `WaGatewayFactory::make()`.
4. Jangan menyimpan token atau kredensial di database maupun log.
