<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\Notulensi;
use App\Models\NotulensiLampiran;
use DateTimeImmutable;
use DateTimeZone;

final class NotulensiService
{
    /**
     * @param array<string, mixed> $input
     * @param list<array<string, mixed>> $files
     * @param array<string, mixed> $principal
     */
    public function simpan(array $input, array $files, array $principal, Request $request): int
    {
        $data = $this->validasi($input);
        $hadir = $this->ekstrakDaftarHadir($input);
        $desaId = (int) ($principal['desa_id'] ?? 1);
        $userId = (int) $principal['id'];
        $nowStr = $this->nowStr();

        $uploaded = [];
        try {
            $notulensiId = Database::transaction(function () use (
                $data,
                $hadir,
                $files,
                $desaId,
                $userId,
                $nowStr,
                $request,
                &$uploaded
            ): int {
                $id = Notulensi::create([
                    'desa_id' => $desaId,
                    'judul' => $data['judul'],
                    'tanggal' => $data['tanggal'],
                    'tempat' => $data['tempat'],
                    'peserta_rapat' => $data['peserta_rapat'],
                    'agenda' => $data['agenda'],
                    'hasil' => $data['hasil'],
                    'created_by' => $userId,
                    'now' => $nowStr,
                ]);

                Notulensi::gantiDaftarHadir($id, $hadir);

                foreach ($files as $file) {
                    $saved = UploadBerkas::simpan(
                        $file,
                        'notulensi/' . $id,
                        UploadBerkas::MIME_DOKUMEN,
                        UploadBerkas::MAKS_BYTE,
                        'lampiran',
                        'Lampiran harus berupa JPG, PNG, WebP, PDF, atau dokumen Office (DOC/DOCX/XLS/XLSX/PPT/PPTX/TXT).'
                    );
                    $uploaded[] = $saved['path'];

                    NotulensiLampiran::create([
                        'notulensi_id' => $id,
                        'path' => $saved['path'],
                        'nama_asli' => $saved['nama_asli'],
                        'mime' => $saved['mime'],
                        'ukuran' => $saved['ukuran'],
                        'created_at' => $nowStr,
                    ]);
                }

                AuditLog::catat(
                    'user',
                    $userId,
                    'notulensi',
                    'create',
                    'notulensi',
                    $id,
                    null,
                    [
                        'judul' => $data['judul'],
                        'tanggal' => $data['tanggal'],
                        'tempat' => $data['tempat'],
                        'jumlah_hadir' => count($hadir),
                        'jumlah_lampiran' => count($uploaded),
                    ],
                    'Tambah notulensi: ' . $data['judul'],
                    $request->ip(),
                    $request->userAgent()
                );

                return $id;
            });

            return $notulensiId;
        } catch (\Throwable $e) {
            foreach ($uploaded as $path) {
                UploadBerkas::hapus($path);
            }
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $input
     * @param list<array<string, mixed>> $files
     * @param array<string, mixed> $principal
     */
    public function perbarui(int $id, array $input, array $files, array $principal, Request $request): void
    {
        $lama = Notulensi::findById($id);
        if ($lama === null) {
            throw ValidasiException::satu('Notulensi tidak ditemukan.');
        }

        $data = $this->validasi($input);
        $hadir = $this->ekstrakDaftarHadir($input);
        $userId = (int) $principal['id'];
        $nowStr = $this->nowStr();
        $uploaded = [];

        try {
            Database::transaction(function () use (
                $id,
                $lama,
                $data,
                $hadir,
                $files,
                $userId,
                $nowStr,
                $request,
                &$uploaded
            ): void {
                Notulensi::update($id, [
                    'judul' => $data['judul'],
                    'tanggal' => $data['tanggal'],
                    'tempat' => $data['tempat'],
                    'peserta_rapat' => $data['peserta_rapat'],
                    'agenda' => $data['agenda'],
                    'hasil' => $data['hasil'],
                    'now' => $nowStr,
                ]);

                Notulensi::gantiDaftarHadir($id, $hadir);

                foreach ($files as $file) {
                    $saved = UploadBerkas::simpan(
                        $file,
                        'notulensi/' . $id,
                        UploadBerkas::MIME_DOKUMEN,
                        UploadBerkas::MAKS_BYTE,
                        'lampiran',
                        'Lampiran harus berupa JPG, PNG, WebP, PDF, atau dokumen Office (DOC/DOCX/XLS/XLSX/PPT/PPTX/TXT).'
                    );
                    $uploaded[] = $saved['path'];

                    NotulensiLampiran::create([
                        'notulensi_id' => $id,
                        'path' => $saved['path'],
                        'nama_asli' => $saved['nama_asli'],
                        'mime' => $saved['mime'],
                        'ukuran' => $saved['ukuran'],
                        'created_at' => $nowStr,
                    ]);
                }

                AuditLog::catat(
                    'user',
                    $userId,
                    'notulensi',
                    'update',
                    'notulensi',
                    $id,
                    [
                        'judul' => $lama['judul'],
                        'tanggal' => $lama['tanggal'],
                        'tempat' => $lama['tempat'],
                    ],
                    [
                        'judul' => $data['judul'],
                        'tanggal' => $data['tanggal'],
                        'tempat' => $data['tempat'],
                        'jumlah_hadir' => count($hadir),
                        'lampiran_baru' => count($uploaded),
                    ],
                    'Ubah notulensi #' . $id . ': ' . $data['judul'],
                    $request->ip(),
                    $request->userAgent()
                );
            });
        } catch (\Throwable $e) {
            foreach ($uploaded as $path) {
                UploadBerkas::hapus($path);
            }
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $principal
     */
    public function hapusLampiran(int $notulensiId, int $lampiranId, array $principal, Request $request): void
    {
        $lampiran = NotulensiLampiran::findById($lampiranId);
        if ($lampiran === null || (int) $lampiran['notulensi_id'] !== $notulensiId) {
            throw ValidasiException::satu('Lampiran tidak ditemukan.');
        }

        $userId = (int) $principal['id'];

        Database::transaction(function () use ($notulensiId, $lampiranId, $lampiran, $userId, $request): void {
            NotulensiLampiran::delete($lampiranId);

            AuditLog::catat(
                'user',
                $userId,
                'notulensi',
                'delete_lampiran',
                'notulensi_lampiran',
                $lampiranId,
                [
                    'notulensi_id' => $notulensiId,
                    'nama_asli' => $lampiran['nama_asli'],
                    'mime' => $lampiran['mime'],
                ],
                null,
                'Hapus lampiran notulensi #' . $notulensiId . ': ' . $lampiran['nama_asli'],
                $request->ip(),
                $request->userAgent()
            );
        });

        UploadBerkas::hapus((string) $lampiran['path']);
    }

    /**
     * @param array<string, mixed> $principal
     */
    public function hapus(int $id, array $principal, Request $request): void
    {
        $lama = Notulensi::findById($id);
        if ($lama === null) {
            throw ValidasiException::satu('Notulensi tidak ditemukan.');
        }

        $lampiranList = NotulensiLampiran::findByNotulensiId($id);
        $userId = (int) $principal['id'];

        Database::transaction(function () use ($id, $lama, $userId, $request): void {
            Notulensi::delete($id);

            AuditLog::catat(
                'user',
                $userId,
                'notulensi',
                'delete',
                'notulensi',
                $id,
                [
                    'judul' => $lama['judul'],
                    'tanggal' => $lama['tanggal'],
                    'tempat' => $lama['tempat'],
                ],
                null,
                'Hapus notulensi #' . $id . ': ' . $lama['judul'],
                $request->ip(),
                $request->userAgent()
            );
        });

        foreach ($lampiranList as $lamp) {
            UploadBerkas::hapus((string) $lamp['path']);
        }
    }

    /**
     * @param array<string, mixed> $filesGlobal Entri dari $_FILES['lampiran']
     * @return list<array<string, mixed>>
     */
    public static function normalisasiMultiFiles(?array $filesGlobal): array
    {
        if ($filesGlobal === null || !isset($filesGlobal['name'])) {
            return [];
        }

        if (!is_array($filesGlobal['name'])) {
            if ((int) ($filesGlobal['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                return [];
            }
            return [$filesGlobal];
        }

        $result = [];
        foreach ($filesGlobal['name'] as $idx => $name) {
            $err = (int) ($filesGlobal['error'][$idx] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $result[] = [
                'name' => $name,
                'type' => $filesGlobal['type'][$idx] ?? '',
                'tmp_name' => $filesGlobal['tmp_name'][$idx] ?? '',
                'error' => $err,
                'size' => $filesGlobal['size'][$idx] ?? 0,
            ];
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{judul: string, tanggal: string, tempat: ?string, peserta_rapat: ?string, agenda: ?string, hasil: ?string}
     */
    private function validasi(array $input): array
    {
        $errors = [];

        $judul = trim((string) ($input['judul'] ?? ''));
        if ($judul === '' || mb_strlen($judul) > 150) {
            $errors['judul'] = 'Judul musyawarah wajib diisi (maksimal 150 karakter).';
        }

        $tanggal = trim((string) ($input['tanggal'] ?? ''));
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $tanggal);
        if ($dt === false || $dt->format('Y-m-d') !== $tanggal) {
            $errors['tanggal'] = 'Tanggal musyawarah tidak valid.';
        }

        $tempat = trim((string) ($input['tempat'] ?? ''));
        if (mb_strlen($tempat) > 150) {
            $errors['tempat'] = 'Tempat maksimal 150 karakter.';
        }

        if ($errors !== []) {
            throw new ValidasiException($errors);
        }

        $pesertaRapat = trim((string) ($input['peserta_rapat'] ?? ''));
        $agenda = trim((string) ($input['agenda'] ?? ''));
        $hasil = trim((string) ($input['hasil'] ?? ''));

        return [
            'judul' => $judul,
            'tanggal' => $tanggal,
            'tempat' => $tempat !== '' ? $tempat : null,
            'peserta_rapat' => $pesertaRapat !== '' ? $pesertaRapat : null,
            'agenda' => $agenda !== '' ? $agenda : null,
            'hasil' => $hasil !== '' ? $hasil : null,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return list<array{nama: string, jabatan: ?string, status: string, keterangan: ?string}>
     */
    private function ekstrakDaftarHadir(array $input): array
    {
        $names = $input['hadir_nama'] ?? [];
        if (!is_array($names)) {
            return [];
        }

        $jabatans = is_array($input['hadir_jabatan'] ?? null) ? $input['hadir_jabatan'] : [];
        $statuses = is_array($input['hadir_status'] ?? null) ? $input['hadir_status'] : [];
        $kets = is_array($input['hadir_keterangan'] ?? null) ? $input['hadir_keterangan'] : [];

        $rows = [];
        foreach ($names as $idx => $namaRaw) {
            $nama = trim((string) $namaRaw);
            if ($nama === '') {
                continue;
            }
            $jabatan = trim((string) ($jabatans[$idx] ?? ''));
            $status = (string) ($statuses[$idx] ?? 'hadir');
            if (!in_array($status, ['hadir', 'izin', 'tidak_hadir'], true)) {
                $status = 'hadir';
            }
            $ket = trim((string) ($kets[$idx] ?? ''));

            $rows[] = [
                'nama' => mb_substr($nama, 0, 120),
                'jabatan' => $jabatan !== '' ? mb_substr($jabatan, 0, 80) : null,
                'status' => $status,
                'keterangan' => $ket !== '' ? mb_substr($ket, 0, 255) : null,
            ];
        }

        return $rows;
    }

    private function nowStr(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');
    }
}
