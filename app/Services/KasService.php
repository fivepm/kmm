<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\KasTransaksi;
use DateTimeImmutable;
use DateTimeZone;

final class KasService
{
    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $file
     * @param array<string, mixed> $principal
     */
    public function simpan(array $input, ?array $file, array $principal, Request $request): int
    {
        $data = $this->validasi($input);
        $buktiPath = null;

        if ($file !== null && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upload = UploadBerkas::simpan(
                $file,
                'kas',
                UploadBerkas::MIME_BUKTI_KAS,
                UploadBerkas::MAKS_BYTE,
                'bukti',
                'Bukti transaksi hanya boleh JPG, PNG, WebP, atau PDF.'
            );
            $buktiPath = $upload['path'];
        }

        $nowStr = $this->nowStr();
        $desaId = (int) ($principal['desa_id'] ?? 1);
        $userId = (int) $principal['id'];

        try {
            return Database::transaction(function () use ($data, $buktiPath, $desaId, $userId, $nowStr, $request): int {
                $id = KasTransaksi::create([
                    'desa_id' => $desaId,
                    'tanggal' => $data['tanggal'],
                    'jenis' => $data['jenis'],
                    'bentuk' => $data['bentuk'],
                    'kategori' => $data['kategori'],
                    'nominal' => $data['nominal'],
                    'keterangan' => $data['keterangan'],
                    'bukti_path' => $buktiPath,
                    'sumber' => 'manual',
                    'shodaqoh_kas_id' => null,
                    'created_by' => $userId,
                    'now' => $nowStr,
                ]);

                AuditLog::catat(
                    'user',
                    $userId,
                    'kas',
                    'create',
                    'kas_transaksi',
                    $id,
                    null,
                    [
                        'tanggal' => $data['tanggal'],
                        'jenis' => $data['jenis'],
                        'bentuk' => $data['bentuk'],
                        'kategori' => $data['kategori'],
                        'nominal' => $data['nominal'],
                        'keterangan' => $data['keterangan'],
                        'sumber' => 'manual',
                    ],
                    'Tambah transaksi kas ' . $data['jenis'] . ' (' . $data['bentuk'] . ') Rp ' . number_format($data['nominal'], 0, ',', '.'),
                    $request->ip(),
                    $request->userAgent()
                );

                return $id;
            });
        } catch (\Throwable $e) {
            if ($buktiPath !== null) {
                UploadBerkas::hapus($buktiPath);
            }
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $file
     * @param array<string, mixed> $principal
     */
    public function perbarui(int $id, array $input, ?array $file, array $principal, Request $request): void
    {
        $lama = KasTransaksi::findById($id);
        if ($lama === null) {
            throw ValidasiException::satu('Transaksi kas tidak ditemukan.');
        }

        $data = $this->validasi($input);
        $buktiBaru = null;
        $buktiLama = !empty($lama['bukti_path']) ? (string) $lama['bukti_path'] : null;

        if ($file !== null && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upload = UploadBerkas::simpan(
                $file,
                'kas',
                UploadBerkas::MIME_BUKTI_KAS,
                UploadBerkas::MAKS_BYTE,
                'bukti',
                'Bukti transaksi hanya boleh JPG, PNG, WebP, atau PDF.'
            );
            $buktiBaru = $upload['path'];
        }

        $buktiPathSimpan = $buktiBaru ?? $buktiLama;
        $nowStr = $this->nowStr();
        $userId = (int) $principal['id'];

        try {
            Database::transaction(function () use ($id, $lama, $data, $buktiPathSimpan, $userId, $nowStr, $request): void {
                KasTransaksi::update($id, [
                    'tanggal' => $data['tanggal'],
                    'jenis' => $data['jenis'],
                    'bentuk' => $data['bentuk'],
                    'kategori' => $data['kategori'],
                    'nominal' => $data['nominal'],
                    'keterangan' => $data['keterangan'],
                    'bukti_path' => $buktiPathSimpan,
                    'now' => $nowStr,
                ]);

                AuditLog::catat(
                    'user',
                    $userId,
                    'kas',
                    'update',
                    'kas_transaksi',
                    $id,
                    [
                        'tanggal' => $lama['tanggal'],
                        'jenis' => $lama['jenis'],
                        'bentuk' => $lama['bentuk'],
                        'kategori' => $lama['kategori'],
                        'nominal' => (int) $lama['nominal'],
                        'keterangan' => $lama['keterangan'],
                    ],
                    [
                        'tanggal' => $data['tanggal'],
                        'jenis' => $data['jenis'],
                        'bentuk' => $data['bentuk'],
                        'kategori' => $data['kategori'],
                        'nominal' => $data['nominal'],
                        'keterangan' => $data['keterangan'],
                    ],
                    'Ubah transaksi kas #' . $id,
                    $request->ip(),
                    $request->userAgent()
                );
            });
        } catch (\Throwable $e) {
            if ($buktiBaru !== null) {
                UploadBerkas::hapus($buktiBaru);
            }
            throw $e;
        }

        if ($buktiBaru !== null && $buktiLama !== null) {
            UploadBerkas::hapus($buktiLama);
        }
    }

    /**
     * Soft delete transaksi kas agar tidak dihitung ke saldo.
     *
     * @param array<string, mixed> $principal
     */
    public function hapus(int $id, array $principal, Request $request): void
    {
        $lama = KasTransaksi::findById($id);
        if ($lama === null) {
            throw ValidasiException::satu('Transaksi kas tidak ditemukan.');
        }

        $nowStr = $this->nowStr();
        $userId = (int) $principal['id'];

        Database::transaction(function () use ($id, $lama, $userId, $nowStr, $request): void {
            KasTransaksi::softDelete($id, $nowStr);

            AuditLog::catat(
                'user',
                $userId,
                'kas',
                'delete',
                'kas_transaksi',
                $id,
                [
                    'tanggal' => $lama['tanggal'],
                    'jenis' => $lama['jenis'],
                    'bentuk' => $lama['bentuk'],
                    'kategori' => $lama['kategori'],
                    'nominal' => (int) $lama['nominal'],
                    'keterangan' => $lama['keterangan'],
                ],
                ['dihapus_at' => $nowStr],
                'Hapus (soft delete) transaksi kas #' . $id,
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /**
     * @param array<string, string> $filters
     * @param array<string, mixed> $principal
     */
    public function eksporCsv(int $desaId, array $filters, array $principal, Request $request): string
    {
        $rowsData = KasTransaksi::allForExport($desaId, $filters);
        $headers = [
            'No',
            'Tanggal',
            'Jenis',
            'Bentuk',
            'Kategori',
            'Nominal (Rp)',
            'Keterangan',
            'Sumber',
            'Dicatat Oleh',
            'Waktu Catat',
        ];

        $rows = [];
        $no = 1;
        foreach ($rowsData as $row) {
            $rows[] = [
                (string) ($no++),
                (string) $row['tanggal'],
                (string) $row['jenis'],
                (string) $row['bentuk'],
                (string) $row['kategori'],
                (string) ((int) $row['nominal']),
                (string) ($row['keterangan'] ?? ''),
                (string) $row['sumber'],
                (string) ($row['created_by_nama'] ?? ''),
                (string) $row['created_at'],
            ];
        }

        $csv = CsvExport::build($headers, $rows);

        Database::transaction(function () use ($rowsData, $filters, $principal, $request): void {
            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'kas',
                'export_csv',
                'kas_transaksi',
                null,
                null,
                [
                    'jumlah_baris' => count($rowsData),
                    'filter' => $filters,
                ],
                'Ekspor CSV laporan kas desa (' . count($rowsData) . ' baris)',
                $request->ip(),
                $request->userAgent()
            );
        });

        return $csv;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{tanggal: string, jenis: string, bentuk: string, kategori: string, nominal: int, keterangan: ?string}
     */
    private function validasi(array $input): array
    {
        $errors = [];

        $tanggal = trim((string) ($input['tanggal'] ?? ''));
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $tanggal);
        if ($dt === false || $dt->format('Y-m-d') !== $tanggal) {
            $errors['tanggal'] = 'Tanggal transaksi tidak valid.';
        }

        $jenis = (string) ($input['jenis'] ?? '');
        if (!in_array($jenis, ['masuk', 'keluar'], true)) {
            $errors['jenis'] = 'Jenis transaksi harus masuk atau keluar.';
        }

        $bentuk = (string) ($input['bentuk'] ?? '');
        if (!in_array($bentuk, ['cash', 'saldo'], true)) {
            $errors['bentuk'] = 'Bentuk kas harus cash atau saldo.';
        }

        $kategori = trim((string) ($input['kategori'] ?? ''));
        if ($kategori === '' || mb_strlen($kategori) > 80) {
            $errors['kategori'] = 'Kategori wajib diisi (maksimal 80 karakter).';
        }

        $nominalRaw = preg_replace('/[^\d]/', '', (string) ($input['nominal'] ?? '')) ?? '';
        $nominal = $nominalRaw !== '' ? (int) $nominalRaw : 0;
        if ($nominal <= 0) {
            $errors['nominal'] = 'Nominal harus lebih dari 0 rupiah.';
        }

        $keterangan = trim((string) ($input['keterangan'] ?? ''));
        if (mb_strlen($keterangan) > 255) {
            $errors['keterangan'] = 'Keterangan maksimal 255 karakter.';
        }

        if ($errors !== []) {
            throw new ValidasiException($errors);
        }

        return [
            'tanggal' => $tanggal,
            'jenis' => $jenis,
            'bentuk' => $bentuk,
            'kategori' => $kategori,
            'nominal' => $nominal,
            'keterangan' => $keterangan !== '' ? $keterangan : null,
        ];
    }

    private function nowStr(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');
    }
}
