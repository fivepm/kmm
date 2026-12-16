<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\Event;
use App\Models\EventFormField;
use App\Models\EventSesi;
use App\Models\Kelompok;
use App\Models\Presensi;
use DateTimeImmutable;
use DateTimeZone;

final class EventBesarService
{
    /**
     * Buat event besar baru. Mengatur tanggal/jam mulai–selesai event (tanpa nominal shodaqoh di awal;
     * form dan nominal shodaqoh diatur setelah event dibuat lewat Form Builder).
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     */
    public function buat(array $input, array $principal, Request $request): int
    {
        [$data, $kelompokIds] = $this->validasiDasar($input);

        if (!empty($input['sesi']) && is_array($input['sesi'])) {
            $sesiList = $this->validasiDaftarSesi($input);
        } else {
            $sesi = $this->validasiSatuSesi([
                'nama' => 'Sesi 1',
                'mulai_at' => $input['mulai_at'] ?? '',
                'selesai_at' => $input['selesai_at'] ?? '',
            ]);
            $sesiList = [$sesi];
        }

        $data['desa_id'] = (int) ($principal['desa_id'] ?? 0);
        $data['created_by'] = (int) $principal['id'];
        $data['status'] = 'draft';
        $data['deadline_form'] = null;
        $data['nominal_shodaqoh_min'] = 0;

        if (!empty($input['deadline_form'])) {
            $dl = $this->parseDateTime((string) $input['deadline_form']);
            if ($dl !== null) {
                $data['deadline_form'] = $dl->format('Y-m-d H:i:s');
            }
        }
        if (isset($input['nominal_shodaqoh_min']) && preg_match('/^\d+$/', trim((string) $input['nominal_shodaqoh_min']))) {
            $data['nominal_shodaqoh_min'] = (int) $input['nominal_shodaqoh_min'];
        }

        return Database::transaction(function () use ($data, $kelompokIds, $sesiList, $principal, $request): int {
            $id = Event::buatBesar($data, $kelompokIds, $sesiList);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'event',
                'create',
                'events',
                $id,
                null,
                [
                    'jenis' => 'besar',
                    'judul' => $data['judul'],
                    'lokasi' => $data['lokasi'],
                    'target' => $data['target'],
                    'kelompok_ids' => $kelompokIds,
                    'jumlah_sesi' => count($sesiList),
                    'status' => 'draft',
                ],
                'Buat event besar: ' . $data['judul'],
                $request->ip(),
                $request->userAgent()
            );

            return $id;
        });
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     */
    public function ubah(int $id, array $input, array $principal, Request $request): void
    {
        $lama = Event::findBesarById($id);
        if ($lama === null) {
            throw ValidasiException::satu('Event besar tidak ditemukan.');
        }

        [$data, $kelompokIds] = $this->validasiDasar($input);

        if (Event::sudahAdaRespons($id)) {
            $targetLama = (string) ($lama['target'] ?? 'semua');
            $kelompokLama = array_map('intval', $lama['kelompok_ids'] ?? []);
            sort($kelompokLama);
            $kelompokBaru = $kelompokIds;
            sort($kelompokBaru);

            if ($targetLama !== $data['target'] || $kelompokLama !== $kelompokBaru) {
                throw ValidasiException::satu(
                    'Event sudah memiliki respons peserta; target kelompok tidak dapat diubah.'
                );
            }
        }

        Database::transaction(function () use ($id, $data, $kelompokIds, $lama, $principal, $request): void {
            Event::ubahBesar($id, $data, $kelompokIds);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'event',
                'update',
                'events',
                $id,
                [
                    'judul' => $lama['judul'],
                    'lokasi' => $lama['lokasi'],
                    'target' => $lama['target'],
                    'kelompok_ids' => $lama['kelompok_ids'] ?? [],
                ],
                [
                    'judul' => $data['judul'],
                    'lokasi' => $data['lokasi'],
                    'target' => $data['target'],
                    'kelompok_ids' => $kelompokIds,
                ],
                'Ubah event besar: ' . $data['judul'],
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /** @param array<string, mixed> $principal */
    public function ubahStatus(int $id, string $statusBaru, array $principal, Request $request): void
    {
        if (!in_array($statusBaru, ['draft', 'terbuka', 'ditutup'], true)) {
            throw ValidasiException::satu('Status event tidak valid.');
        }

        $lama = Event::findBesarById($id);
        if ($lama === null) {
            throw ValidasiException::satu('Event besar tidak ditemukan.');
        }

        $statusLama = (string) $lama['status'];
        if ($statusLama === $statusBaru) {
            return;
        }

        if ($statusBaru === 'draft' && (Event::sudahAdaPresensiAtauIzin($id) || Event::sudahAdaRespons($id))) {
            throw ValidasiException::satu('Event yang sudah memiliki presensi atau respons tidak dapat dikembalikan ke draft.');
        }

        Database::transaction(function () use ($id, $statusLama, $statusBaru, $lama, $principal, $request): void {
            Event::ubahStatus($id, $statusBaru);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'event',
                'update_status',
                'events',
                $id,
                ['status' => $statusLama],
                ['status' => $statusBaru],
                'Ubah status event besar ' . $lama['judul'] . ' menjadi ' . $statusBaru,
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /** @param array<string, mixed> $principal */
    public function hapus(int $id, array $principal, Request $request): void
    {
        $lama = Event::findBesarById($id);
        if ($lama === null) {
            throw ValidasiException::satu('Event besar tidak ditemukan.');
        }

        if (Event::sudahAdaPresensiAtauIzin($id) || Event::sudahAdaRespons($id)) {
            throw ValidasiException::satu('Event besar yang sudah memiliki presensi atau respons tidak dapat dihapus.');
        }

        Database::transaction(function () use ($id, $lama, $principal, $request): void {
            Event::hapusBesar($id);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'event',
                'delete',
                'events',
                $id,
                ['judul' => $lama['judul'], 'status' => $lama['status']],
                null,
                'Hapus event besar: ' . $lama['judul'],
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     */
    public function tambahSesi(int $eventId, array $input, array $principal, Request $request): int
    {
        $event = Event::findBesarById($eventId);
        if ($event === null) {
            throw ValidasiException::satu('Event besar tidak ditemukan.');
        }

        $sesi = $this->validasiSatuSesi($input);

        return Database::transaction(function () use ($eventId, $event, $sesi, $principal, $request): int {
            $sesiId = EventSesi::tambahSesi($eventId, $sesi['nama'], $sesi['mulai_at'], $sesi['selesai_at']);
            Event::sinkronRentangWaktuDariSesi($eventId);

            $izinPesertaStmt = Database::pdo()->prepare(
                "SELECT peserta_id FROM event_responses WHERE event_id = ? AND kehadiran = 'izin'"
            );
            $izinPesertaStmt->execute([$eventId]);
            $nowStr = date('Y-m-d H:i:s');
            foreach ($izinPesertaStmt->fetchAll(\PDO::FETCH_COLUMN) as $pid) {
                Presensi::catat([
                    'event_id' => $eventId,
                    'sesi_id' => $sesiId,
                    'peserta_id' => (int) $pid,
                    'status' => 'izin',
                    'metode' => 'izin',
                    'dicatat_oleh' => null,
                    'waktu' => $nowStr,
                    'catatan' => 'Izin dari respons event besar',
                ]);
            }

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'event',
                'add_sesi',
                'event_sesi',
                $sesiId,
                null,
                [
                    'event_id' => $eventId,
                    'nama' => $sesi['nama'],
                    'mulai_at' => $sesi['mulai_at'],
                    'selesai_at' => $sesi['selesai_at'],
                ],
                'Tambah sesi "' . $sesi['nama'] . '" pada event ' . $event['judul'],
                $request->ip(),
                $request->userAgent()
            );

            return $sesiId;
        });
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     */
    public function ubahSesi(int $eventId, int $sesiId, array $input, array $principal, Request $request): void
    {
        $event = Event::findBesarById($eventId);
        if ($event === null) {
            throw ValidasiException::satu('Event besar tidak ditemukan.');
        }

        $sesiLama = EventSesi::findById($sesiId);
        if ($sesiLama === null || (int) $sesiLama['event_id'] !== $eventId) {
            throw ValidasiException::satu('Sesi tidak ditemukan.');
        }

        $sesiBaru = $this->validasiSatuSesi($input);

        if (EventSesi::sudahAdaPresensi($sesiId)) {
            $waktuBerubah = $sesiLama['mulai_at'] !== $sesiBaru['mulai_at']
                || $sesiLama['selesai_at'] !== $sesiBaru['selesai_at'];
            if ($waktuBerubah) {
                throw ValidasiException::satu('Waktu sesi yang sudah memiliki presensi tidak dapat diubah.');
            }
        }

        Database::transaction(function () use ($eventId, $sesiId, $sesiLama, $sesiBaru, $principal, $request): void {
            EventSesi::ubahSesi($sesiId, $sesiBaru['nama'], $sesiBaru['mulai_at'], $sesiBaru['selesai_at']);
            Event::sinkronRentangWaktuDariSesi($eventId);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'event',
                'update_sesi',
                'event_sesi',
                $sesiId,
                [
                    'nama' => $sesiLama['nama'],
                    'mulai_at' => $sesiLama['mulai_at'],
                    'selesai_at' => $sesiLama['selesai_at'],
                ],
                [
                    'nama' => $sesiBaru['nama'],
                    'mulai_at' => $sesiBaru['mulai_at'],
                    'selesai_at' => $sesiBaru['selesai_at'],
                ],
                'Ubah sesi "' . $sesiBaru['nama'] . '"',
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /** @param array<string, mixed> $principal */
    public function hapusSesi(int $eventId, int $sesiId, array $principal, Request $request): void
    {
        $event = Event::findBesarById($eventId);
        if ($event === null) {
            throw ValidasiException::satu('Event besar tidak ditemukan.');
        }

        $sesi = EventSesi::findById($sesiId);
        if ($sesi === null || (int) $sesi['event_id'] !== $eventId) {
            throw ValidasiException::satu('Sesi tidak ditemukan.');
        }

        if (EventSesi::jumlahSesi($eventId) <= 1) {
            throw ValidasiException::satu('Event besar minimal harus memiliki satu sesi.');
        }

        if (EventSesi::sudahAdaPresensi($sesiId)) {
            throw ValidasiException::satu('Sesi yang sudah memiliki presensi tidak boleh dihapus.');
        }

        Database::transaction(function () use ($eventId, $sesiId, $sesi, $event, $principal, $request): void {
            EventSesi::hapusSesi($sesiId, $eventId);
            Event::sinkronRentangWaktuDariSesi($eventId);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'event',
                'delete_sesi',
                'event_sesi',
                $sesiId,
                ['nama' => $sesi['nama'], 'mulai_at' => $sesi['mulai_at'], 'selesai_at' => $sesi['selesai_at']],
                null,
                'Hapus sesi "' . $sesi['nama'] . '" dari event ' . $event['judul'],
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /**
     * Simpan pengaturan form (deadline, nominal shodaqoh min) beserta pertanyaan/bagian form Google Form-style.
     * Hanya pembuat event yang boleh mengatur, dan dikunci setelah ada respons peserta.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     */
    public function simpanFormBuilder(int $eventId, array $input, array $principal, Request $request): void
    {
        $event = Event::findBesarById($eventId);
        if ($event === null) {
            throw ValidasiException::satu('Event besar tidak ditemukan.');
        }

        if ((int) $event['created_by'] !== (int) $principal['id']) {
            throw ValidasiException::satu('Hanya pembuat event yang dapat mengatur form event.');
        }

        if (Event::sudahAdaRespons($eventId)) {
            throw ValidasiException::satu('Form event dikunci karena sudah ada respons peserta.');
        }

        $errors = [];
        $deadlineStr = null;
        $rawDeadline = trim((string) ($input['deadline_form'] ?? ''));
        if ($rawDeadline !== '') {
            $dt = $this->parseDateTime($rawDeadline);
            if ($dt === null) {
                $errors['deadline_form'] = 'Format batas waktu form (deadline) tidak valid.';
            } else {
                $deadlineStr = $dt->format('Y-m-d H:i:s');
            }
        }

        $nominalRaw = trim((string) ($input['nominal_shodaqoh_min'] ?? '0'));
        if ($nominalRaw === '' || !preg_match('/^\d+$/', $nominalRaw)) {
            $errors['nominal_shodaqoh_min'] = 'Nominal shodaqoh minimum harus berupa angka bulat rupiah (>= 0).';
        }
        $nominalMin = (int) $nominalRaw;

        $fieldsInput = is_array($input['fields'] ?? null) ? $input['fields'] : [];
        $validatedFields = $this->validasiFields($fieldsInput, $errors);

        if ($errors !== []) {
            throw new ValidasiException($errors);
        }

        $lama = EventFormField::findByEventId($eventId);

        Database::transaction(function () use ($eventId, $deadlineStr, $nominalMin, $validatedFields, $lama, $event, $principal, $request): void {
            Event::simpanPengaturanForm($eventId, $deadlineStr, $nominalMin);
            EventFormField::replaceForEvent($eventId, $validatedFields);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'event',
                'update_form_builder',
                'event_form_fields',
                $eventId,
                [
                    'deadline_form' => $event['deadline_form'],
                    'nominal_shodaqoh_min' => (int) ($event['nominal_shodaqoh_min'] ?? 0),
                    'jumlah_field_lama' => count($lama),
                ],
                [
                    'deadline_form' => $deadlineStr,
                    'nominal_shodaqoh_min' => $nominalMin,
                    'jumlah_field_baru' => count($validatedFields),
                    'fields' => $validatedFields,
                ],
                'Atur form builder event ' . $event['judul'],
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /**
     * @param array<int, array<string, mixed>> $fieldsInput
     * @param array<string, mixed> $principal
     */
    public function simpanFormFields(int $eventId, array $fieldsInput, array $principal, Request $request): void
    {
        $event = Event::findBesarById($eventId);
        if ($event === null) {
            throw ValidasiException::satu('Event besar tidak ditemukan.');
        }

        $this->simpanFormBuilder($eventId, [
            'deadline_form' => (string) ($event['deadline_form'] ?? ''),
            'nominal_shodaqoh_min' => (string) ((int) ($event['nominal_shodaqoh_min'] ?? 0)),
            'fields' => $fieldsInput,
        ], $principal, $request);
    }

    /**
     * @param array<int, mixed> $fieldsInput
     * @param array<string, string> $errors
     * @return array<int, array{bagian: string, tipe: string, label: string, deskripsi: string|null, nilai: string|null, wajib: int}>
     */
    private function validasiFields(array $fieldsInput, array &$errors): array
    {
        $validated = [];

        foreach ($fieldsInput as $idx => $item) {
            if (!is_array($item)) {
                continue;
            }
            $bagian = trim((string) ($item['bagian'] ?? 'semua'));
            $tipe = trim((string) ($item['tipe'] ?? ''));
            $label = trim((string) ($item['label'] ?? ''));
            $deskripsi = trim((string) ($item['deskripsi'] ?? ''));
            $nilai = trim((string) ($item['nilai'] ?? ''));
            $wajib = !empty($item['wajib']) ? 1 : 0;

            if ($label === '' && $nilai === '') {
                continue;
            }

            if (!in_array($bagian, ['semua', 'hadir', 'izin'], true)) {
                $errors['fields.' . $idx] = 'Bagian form tidak valid.';
                continue;
            }
            if (!in_array($tipe, ['link', 'teks', 'pilihan', 'radio', 'file'], true)) {
                $errors['fields.' . $idx] = 'Tipe pertanyaan form tidak valid.';
                continue;
            }
            if ($label === '' || mb_strlen($label) > 150) {
                $errors['fields.' . $idx] = 'Label pertanyaan wajib diisi (maksimal 150 karakter).';
                continue;
            }
            if (mb_strlen($deskripsi) > 255) {
                $errors['fields.' . $idx] = 'Deskripsi pertanyaan "' . $label . '" maksimal 255 karakter.';
                continue;
            }

            if ($tipe === 'link') {
                if ($nilai === '' || filter_var($nilai, FILTER_VALIDATE_URL) === false || !preg_match('/^https?:\/\//i', $nilai)) {
                    $errors['fields.' . $idx] = 'Elemen tautan "' . $label . '" harus berupa URL http/https yang valid.';
                    continue;
                }
            } elseif (in_array($tipe, ['pilihan', 'radio'], true)) {
                $opsi = array_values(array_filter(
                    array_map('trim', preg_split('/\r\n|\r|\n/', $nilai) ?: []),
                    static fn (string $v): bool => $v !== ''
                ));
                if ($opsi === []) {
                    $errors['fields.' . $idx] = 'Pertanyaan "' . $label . '" minimal memiliki satu opsi (satu opsi per baris).';
                    continue;
                }
                $nilai = implode("\n", $opsi);
            } else {
                $nilai = $nilai !== '' ? $nilai : null;
            }

            $validated[] = [
                'bagian' => $bagian,
                'tipe' => $tipe,
                'label' => $label,
                'deskripsi' => $deskripsi !== '' ? $deskripsi : null,
                'nilai' => $nilai,
                'wajib' => $wajib,
            ];
        }

        return $validated;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: array<string, mixed>, 1: array<int, int>}
     */
    private function validasiDasar(array $input): array
    {
        $errors = [];

        $judul = trim((string) ($input['judul'] ?? ''));
        if ($judul === '') {
            $errors['judul'] = 'Judul event wajib diisi.';
        } elseif (mb_strlen($judul) > 150) {
            $errors['judul'] = 'Judul maksimal 150 karakter.';
        }

        $lokasi = trim((string) ($input['lokasi'] ?? ''));
        if (mb_strlen($lokasi) > 150) {
            $errors['lokasi'] = 'Lokasi maksimal 150 karakter.';
        }

        $deskripsi = trim((string) ($input['deskripsi'] ?? ''));

        $target = trim((string) ($input['target'] ?? 'semua'));
        if (!in_array($target, ['semua', 'kelompok_tertentu'], true)) {
            $errors['target'] = 'Target kelompok tidak valid.';
        }

        $kelompokIds = [];
        if ($target === 'kelompok_tertentu') {
            $rawIds = $input['kelompok_ids'] ?? [];
            if (!is_array($rawIds)) {
                $rawIds = [$rawIds];
            }
            $kelompokIds = array_values(array_unique(array_filter(
                array_map('intval', $rawIds),
                static fn (int $v): bool => $v > 0
            )));
            if ($kelompokIds === []) {
                $errors['kelompok_ids'] = 'Pilih minimal satu kelompok target.';
            } else {
                foreach ($kelompokIds as $kid) {
                    if (Kelompok::findById($kid) === null) {
                        $errors['kelompok_ids'] = 'Terdapat kelompok yang tidak valid.';
                        break;
                    }
                }
            }
        }

        if ($errors !== []) {
            throw new ValidasiException($errors);
        }

        return [
            [
                'judul' => $judul,
                'deskripsi' => $deskripsi,
                'lokasi' => $lokasi,
                'target' => $target,
            ],
            $kelompokIds,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<int, array{nama: string, mulai_at: string, selesai_at: string}>
     */
    private function validasiDaftarSesi(array $input): array
    {
        $rawSesi = $input['sesi'] ?? [];
        if (!is_array($rawSesi) || $rawSesi === []) {
            throw ValidasiException::satu('Event besar minimal harus memiliki satu sesi presensi.');
        }

        $hasil = [];
        foreach ($rawSesi as $idx => $item) {
            if (!is_array($item)) {
                continue;
            }
            try {
                $hasil[] = $this->validasiSatuSesi($item);
            } catch (ValidasiException $e) {
                throw new ValidasiException(['sesi.' . $idx => $e->getMessage()]);
            }
        }

        if ($hasil === []) {
            throw ValidasiException::satu('Event besar minimal harus memiliki satu sesi presensi.');
        }

        return $hasil;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{nama: string, mulai_at: string, selesai_at: string}
     */
    private function validasiSatuSesi(array $input): array
    {
        $nama = trim((string) ($input['nama'] ?? ''));
        if ($nama === '' || mb_strlen($nama) > 100) {
            throw ValidasiException::satu('Nama sesi wajib diisi (maksimal 100 karakter).');
        }

        $mulai = $this->parseDateTime((string) ($input['mulai_at'] ?? ''));
        $selesai = $this->parseDateTime((string) ($input['selesai_at'] ?? ''));

        if ($mulai === null || $selesai === null) {
            throw ValidasiException::satu('Waktu mulai dan selesai event/sesi "' . $nama . '" harus valid.');
        }

        if ($selesai <= $mulai) {
            throw ValidasiException::satu('Waktu selesai event/sesi "' . $nama . '" harus setelah waktu mulai.');
        }

        return [
            'nama' => $nama,
            'mulai_at' => $mulai->format('Y-m-d H:i:s'),
            'selesai_at' => $selesai->format('Y-m-d H:i:s'),
        ];
    }

    private function parseDateTime(string $value): ?DateTimeImmutable
    {
        $raw = trim($value);
        if ($raw === '') {
            return null;
        }

        $tz = new DateTimeZone('Asia/Jakarta');
        foreach (['Y-m-d\TH:i', 'Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
            $dt = DateTimeImmutable::createFromFormat($format, $raw, $tz);
            if ($dt !== false) {
                return $dt;
            }
        }

        return null;
    }
}
