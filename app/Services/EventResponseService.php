<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\Event;
use App\Models\EventFormField;
use App\Models\EventResponse;
use App\Models\EventSesi;
use App\Models\Peserta;
use App\Models\Presensi;
use App\Models\Setting;
use DateTimeImmutable;
use DateTimeZone;
use PDOException;

final class EventResponseService
{
    public const MAKS_FILE_BYTE = 5242880; // 5 MB

    /** @var array<string, string> */
    public const FILE_MIME = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    /**
     * Simpan atau perbarui respons peserta pada event besar (termasuk pertanyaan kondisional & upload berkas).
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     */
    public function simpanRespons(
        int $eventId,
        array $input,
        array $principal,
        Request $request,
        ?DateTimeImmutable $now = null
    ): int {
        $tz = new DateTimeZone('Asia/Jakarta');
        $now = $now ?? new DateTimeImmutable('now', $tz);

        $pesertaId = (int) ($principal['id'] ?? 0);
        $peserta = $pesertaId > 0 ? Peserta::findById($pesertaId) : null;
        if ($peserta === null || (int) ($peserta['aktif'] ?? 0) !== 1) {
            throw ValidasiException::satu('Akun peserta tidak aktif atau tidak ditemukan.');
        }

        $event = Event::findBesarById($eventId);
        if ($event === null) {
            throw ValidasiException::satu('Event besar tidak ditemukan.');
        }

        if (!Event::isTargetKelompok($eventId, (string) $event['target'], (int) $peserta['kelompok_id'])) {
            throw ValidasiException::satu('Anda tidak termasuk dalam kelompok target event ini.');
        }

        if (($event['status'] ?? '') !== 'terbuka') {
            throw ValidasiException::satu('Form event besar tidak sedang terbuka.');
        }

        $deadlineStr = (string) ($event['deadline_form'] ?? '');
        if ($deadlineStr !== '') {
            $deadline = new DateTimeImmutable($deadlineStr, $tz);
            if ($now > $deadline) {
                throw ValidasiException::satu('Batas waktu pengisian form (deadline) sudah berakhir.');
            }
        }

        $errors = [];
        $kehadiran = trim((string) ($input['kehadiran'] ?? ''));
        if (!in_array($kehadiran, ['hadir', 'izin'], true)) {
            $errors['kehadiran'] = 'Pilih konfirmasi kehadiran (hadir atau izin).';
        }

        $alasanIzin = null;
        $nominalShodaqoh = 0;
        $metodeShodaqoh = null;

        if ($kehadiran === 'izin') {
            $alasan = trim((string) ($input['alasan_izin'] ?? ''));
            if ($alasan === '') {
                $errors['alasan_izin'] = 'Alasan izin wajib diisi.';
            } elseif (mb_strlen($alasan) > 255) {
                $errors['alasan_izin'] = 'Alasan izin maksimal 255 karakter.';
            } else {
                $alasanIzin = $alasan;
            }
        } elseif ($kehadiran === 'hadir') {
            $nominalMin = (int) ($event['nominal_shodaqoh_min'] ?? 0);
            $nominalRaw = trim((string) ($input['nominal_shodaqoh'] ?? ''));
            if ($nominalRaw === '' || !preg_match('/^\d+$/', $nominalRaw)) {
                $errors['nominal_shodaqoh'] = 'Nominal shodaqoh harus berupa angka bulat rupiah.';
            } else {
                $nominalShodaqoh = (int) $nominalRaw;
                if ($nominalShodaqoh < $nominalMin) {
                    $errors['nominal_shodaqoh'] = 'Nominal shodaqoh minimal Rp ' . number_format($nominalMin, 0, ',', '.');
                }
            }

            $metode = trim((string) ($input['metode_shodaqoh'] ?? ''));
            if (!in_array($metode, ['tunai', 'qris'], true)) {
                $errors['metode_shodaqoh'] = 'Pilih metode shodaqoh (tunai atau QRIS).';
            } elseif ($metode === 'qris' && UploadGambar::pathAman(Setting::get('qris_path')) === null) {
                $errors['metode_shodaqoh'] = 'Metode QRIS tidak tersedia karena QRIS belum diunggah.';
            } else {
                $metodeShodaqoh = $metode;
            }
        }

        $lama = EventResponse::findByEventPeserta($eventId, $pesertaId);
        $jawabanLama = [];
        if ($lama !== null && !empty($lama['jawaban_tambahan'])) {
            $dec = json_decode((string) $lama['jawaban_tambahan'], true);
            if (is_array($dec)) {
                $jawabanLama = $dec;
            }
        }

        $fields = EventFormField::findByEventId($eventId);
        $rawJawaban = is_array($input['jawaban'] ?? null) ? $input['jawaban'] : [];
        $jawabanFileGroup = $request->file('jawaban_file');
        $files = is_array($jawabanFileGroup) ? ['jawaban_file' => $jawabanFileGroup] : [];
        $jawabanBersih = [];

        if ($kehadiran === 'hadir') {
            if ($metodeShodaqoh === 'tunai') {
                $penerima = trim((string) ($input['nama_penerima'] ?? ''));
                if ($penerima === '') {
                    $errors['nama_penerima'] = 'Nama penerima shodaqoh tunai wajib diisi.';
                } elseif (mb_strlen($penerima) > 100) {
                    $errors['nama_penerima'] = 'Nama penerima maksimal 100 karakter.';
                } else {
                    $jawabanBersih['_nama_penerima'] = $penerima;
                }
            } elseif ($metodeShodaqoh === 'qris') {
                $buktiFile = $request->file('bukti_transfer');
                $existingBukti = isset($jawabanLama['_bukti_transfer']) && is_string($jawabanLama['_bukti_transfer'])
                    ? $jawabanLama['_bukti_transfer']
                    : '';

                if (is_array($buktiFile) && (int) ($buktiFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    try {
                        $jawabanBersih['_bukti_transfer'] = $this->simpanFileUpload($eventId, $buktiFile, 'bukti_transfer');
                    } catch (ValidasiException $e) {
                        $errors['bukti_transfer'] = $e->getMessage();
                    }
                } elseif ($existingBukti !== '' && UploadGambar::pathAman($existingBukti) !== null) {
                    $jawabanBersih['_bukti_transfer'] = $existingBukti;
                } else {
                    $errors['bukti_transfer'] = 'Bukti transfer QRIS wajib diunggah.';
                }
            }
        }

        foreach ($fields as $field) {
            $fid = (string) $field['id'];
            $bagian = (string) ($field['bagian'] ?? 'semua');
            $tipe = (string) $field['tipe'];

            if ($tipe === 'link' || !$this->bagianAktif($bagian, $kehadiran)) {
                continue;
            }

            if ($tipe === 'file') {
                $uploaded = $this->ekstrakFile($files, $fid);
                $existingPath = isset($jawabanLama[$fid]) && is_string($jawabanLama[$fid]) ? $jawabanLama[$fid] : '';

                if ($uploaded !== null && (int) ($uploaded['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    try {
                        $jawabanBersih[$fid] = $this->simpanFileUpload($eventId, $uploaded, 'jawaban.' . $fid);
                    } catch (ValidasiException $e) {
                        $errors['jawaban.' . $fid] = $e->getMessage();
                    }
                } elseif ($existingPath !== '' && UploadGambar::pathAman($existingPath) !== null) {
                    $jawabanBersih[$fid] = $existingPath;
                } elseif ((int) $field['wajib'] === 1) {
                    $errors['jawaban.' . $fid] = 'Berkas untuk "' . $field['label'] . '" wajib diunggah.';
                }
                continue;
            }

            $val = trim((string) ($rawJawaban[$fid] ?? ''));
            if ((int) $field['wajib'] === 1 && $val === '') {
                $errors['jawaban.' . $fid] = 'Kolom "' . $field['label'] . '" wajib diisi.';
                continue;
            }

            if (in_array($tipe, ['pilihan', 'radio'], true) && $val !== '') {
                $opsi = array_values(array_filter(
                    array_map('trim', preg_split('/\r\n|\r|\n/', (string) ($field['nilai'] ?? '')) ?: []),
                    static fn (string $v): bool => $v !== ''
                ));
                if (!in_array($val, $opsi, true)) {
                    $errors['jawaban.' . $fid] = 'Pilihan untuk "' . $field['label'] . '" tidak valid.';
                    continue;
                }
            }

            $jawabanBersih[$fid] = $val;
        }

        if ($errors !== []) {
            throw new ValidasiException($errors);
        }

        $payload = [
            'kehadiran' => $kehadiran,
            'alasan_izin' => $alasanIzin,
            'nominal_shodaqoh' => $nominalShodaqoh,
            'metode_shodaqoh' => $metodeShodaqoh,
            'jawaban_tambahan' => json_encode($jawabanBersih, JSON_UNESCAPED_UNICODE),
        ];

        $nowStr = $now->format('Y-m-d H:i:s');

        try {
            return Database::transaction(function () use ($eventId, $pesertaId, $lama, $payload, $kehadiran, $nowStr, $event, $request): int {
                if ($lama === null) {
                    $responseId = EventResponse::insertBaru($eventId, $pesertaId, $payload);
                    $aksi = 'create';
                } else {
                    $responseId = (int) $lama['id'];
                    EventResponse::updateMilikPeserta($responseId, $payload);
                    $aksi = 'update';
                }

                $this->sinkronIzinPresensi($eventId, $pesertaId, $kehadiran, $nowStr);

                AuditLog::catat(
                    'peserta',
                    $pesertaId,
                    'event_responses',
                    $aksi,
                    'event_responses',
                    $responseId,
                    $lama !== null ? [
                        'kehadiran' => $lama['kehadiran'],
                        'nominal_shodaqoh' => (int) $lama['nominal_shodaqoh'],
                        'metode_shodaqoh' => $lama['metode_shodaqoh'],
                    ] : null,
                    [
                        'event_id' => $eventId,
                        'kehadiran' => $payload['kehadiran'],
                        'nominal_shodaqoh' => $payload['nominal_shodaqoh'],
                        'metode_shodaqoh' => $payload['metode_shodaqoh'],
                    ],
                    'Respons event besar "' . $event['judul'] . '": ' . $kehadiran,
                    $request->ip(),
                    $request->userAgent()
                );

                return $responseId;
            });
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                throw ValidasiException::satu('Respons Anda sudah tercatat. Silakan muat ulang halaman untuk melihat atau memperbarui respons.');
            }
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $principal
     */
    public function konfirmasiShodaqoh(
        int $eventId,
        int $responseId,
        string $statusBaru,
        array $principal,
        Request $request
    ): void {
        if (!in_array($statusBaru, ['dikonfirmasi', 'ditolak'], true)) {
            throw ValidasiException::satu('Status konfirmasi shodaqoh tidak valid.');
        }

        $resp = EventResponse::findById($responseId);
        if ($resp === null || (int) $resp['event_id'] !== $eventId) {
            throw ValidasiException::satu('Respons peserta tidak ditemukan.');
        }

        if (($resp['kehadiran'] ?? '') !== 'hadir') {
            throw ValidasiException::satu('Hanya respons hadir yang memiliki shodaqoh untuk dikonfirmasi.');
        }

        $nowStr = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');
        $eventStmt = Database::pdo()->prepare('SELECT judul FROM events WHERE id = ? LIMIT 1');
        $eventStmt->execute([$eventId]);
        $eventJudul = (string) ($eventStmt->fetchColumn() ?: 'Event Besar');

        Database::transaction(function () use ($responseId, $resp, $statusBaru, $principal, $nowStr, $request, $eventJudul): void {
            EventResponse::ubahKonfirmasi($responseId, $statusBaru, (int) $principal['id'], $nowStr);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'event_responses',
                'konfirmasi_shodaqoh',
                'event_responses',
                $responseId,
                ['status_konfirmasi' => $resp['status_konfirmasi']],
                [
                    'status_konfirmasi' => $statusBaru,
                    'nominal_shodaqoh' => (int) $resp['nominal_shodaqoh'],
                    'metode_shodaqoh' => $resp['metode_shodaqoh'],
                ],
                'Konfirmasi shodaqoh event (' . $statusBaru . ') untuk ' . $resp['peserta_nama'],
                $request->ip(),
                $request->userAgent()
            );

            if ($statusBaru === 'dikonfirmasi') {
                WaQueue::antreUntukPeserta(
                    'shodaqoh.dikonfirmasi',
                    (int) $resp['peserta_id'],
                    [
                        'nominal' => (int) $resp['nominal_shodaqoh'],
                        'metode' => (string) $resp['metode_shodaqoh'],
                        'tujuan_shodaqoh' => $eventJudul,
                    ],
                    'event_responses',
                    $responseId
                );
            }
        });
    }

    private function bagianAktif(string $bagian, string $kehadiran): bool
    {
        return match ($bagian) {
            'hadir' => $kehadiran === 'hadir',
            'izin' => $kehadiran === 'izin',
            default => true,
        };
    }

    /**
     * Mengekstrak array unggahan PHP `$_FILES['jawaban_file'][$fid]`.
     *
     * @param array<string, mixed> $files
     * @return array<string, mixed>|null
     */
    private function ekstrakFile(array $files, string $fid): ?array
    {
        $group = $files['jawaban_file'] ?? null;
        if (!is_array($group)) {
            return null;
        }

        if (isset($group['name']) && is_array($group['name']) && array_key_exists($fid, $group['name'])) {
            return [
                'name' => $group['name'][$fid] ?? '',
                'type' => $group['type'][$fid] ?? '',
                'tmp_name' => $group['tmp_name'][$fid] ?? '',
                'error' => $group['error'][$fid] ?? UPLOAD_ERR_NO_FILE,
                'size' => $group['size'][$fid] ?? 0,
            ];
        }

        if (isset($group[$fid]) && is_array($group[$fid])) {
            return $group[$fid];
        }

        return null;
    }

    /**
     * @param array<string, mixed> $file
     */
    private function simpanFileUpload(int $eventId, array $file, string $fieldKey): string
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw ValidasiException::satu('Berkas gagal diunggah. Pastikan ukuran berkas maksimal 5 MB.', $fieldKey);
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        if ($tmp === '' || !is_file($tmp) || $size <= 0) {
            throw ValidasiException::satu('Berkas tidak valid atau kosong.', $fieldKey);
        }
        if ($size > self::MAKS_FILE_BYTE) {
            throw ValidasiException::satu('Ukuran berkas maksimal 5 MB.', $fieldKey);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp);
        if (!isset(self::FILE_MIME[$mime])) {
            throw ValidasiException::satu('Format berkas hanya boleh JPG, PNG, WebP, atau PDF.', $fieldKey);
        }

        $ext = self::FILE_MIME[$mime];
        $relDir = 'event_form/' . $eventId;
        $absDir = dirname(__DIR__, 2) . '/storage/uploads/' . $relDir;
        if (!is_dir($absDir)) {
            mkdir($absDir, 0755, true);
        }

        $nama = bin2hex(random_bytes(16)) . '.' . $ext;
        $dest = $absDir . '/' . $nama;

        if (!@move_uploaded_file($tmp, $dest)) {
            if (!@copy($tmp, $dest)) {
                throw ValidasiException::satu('Gagal menyimpan berkas unggahan.', $fieldKey);
            }
        }

        return $relDir . '/' . $nama;
    }

    private function sinkronIzinPresensi(int $eventId, int $pesertaId, string $kehadiran, string $nowStr): void
    {
        $pdo = Database::pdo();

        if ($kehadiran === 'izin') {
            $sesiList = EventSesi::findByEventId($eventId);
            foreach ($sesiList as $sesi) {
                $sesiId = (int) $sesi['id'];
                $existing = Presensi::findBySesiPeserta($sesiId, $pesertaId);
                if ($existing === null) {
                    Presensi::catat([
                        'event_id' => $eventId,
                        'sesi_id' => $sesiId,
                        'peserta_id' => $pesertaId,
                        'status' => 'izin',
                        'metode' => 'izin',
                        'dicatat_oleh' => null,
                        'waktu' => $nowStr,
                        'catatan' => 'Izin dari respons event besar',
                    ]);
                }
            }
            return;
        }

        $pdo->prepare(
            "DELETE FROM presensi
             WHERE event_id = ? AND peserta_id = ? AND status = 'izin' AND metode = 'izin'"
        )->execute([$eventId, $pesertaId]);
    }
}
