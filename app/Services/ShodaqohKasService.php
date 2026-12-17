<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\KasTransaksi;
use App\Models\ShodaqohKas;
use DateTimeImmutable;
use DateTimeZone;

final class ShodaqohKasService
{
    /**
     * Peserta mengajukan shodaqoh kas (status awal: belum).
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     */
    public function ajukanPeserta(array $input, array $principal, Request $request): int
    {
        $pesertaId = (int) ($principal['id'] ?? 0);
        if ($pesertaId <= 0 || ($principal['type'] ?? '') !== 'peserta') {
            throw ValidasiException::satu('Hanya peserta yang dapat mengajukan shodaqoh ini.');
        }

        $data = $this->validasiNominalMetode($input);
        $nowStr = $this->nowStr();

        return Database::transaction(function () use ($pesertaId, $data, $nowStr, $request): int {
            $id = ShodaqohKas::create([
                'peserta_id' => $pesertaId,
                'nominal' => $data['nominal'],
                'metode' => $data['metode'],
                'status_konfirmasi' => 'belum',
                'dibuat_oleh' => null,
                'dikonfirmasi_oleh' => null,
                'dikonfirmasi_at' => null,
                'created_at' => $nowStr,
            ]);

            AuditLog::catat(
                'peserta',
                $pesertaId,
                'shodaqoh_kas',
                'create',
                'shodaqoh_kas',
                $id,
                null,
                [
                    'peserta_id' => $pesertaId,
                    'nominal' => $data['nominal'],
                    'metode' => $data['metode'],
                    'status_konfirmasi' => 'belum',
                ],
                'Pengajuan shodaqoh kas Rp ' . number_format($data['nominal'], 0, ',', '.') . ' (' . $data['metode'] . ')',
                $request->ip(),
                $request->userAgent()
            );

            return $id;
        });
    }

    /**
     * Bendahara menginput shodaqoh kas langsung atas nama peserta:
     * otomatis dikonfirmasi dan langsung membuat kas_transaksi dalam 1 transaksi DB.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     */
    public function inputLangsungBendahara(array $input, array $principal, Request $request): int
    {
        $pesertaId = (int) ($input['peserta_id'] ?? 0);
        $desaId = (int) ($principal['desa_id'] ?? 1);
        $userId = (int) $principal['id'];

        $peserta = $this->cariPesertaAktifDiDesa($pesertaId, $desaId);
        if ($peserta === null) {
            throw ValidasiException::satu('Peserta tidak ditemukan atau tidak aktif.', 'peserta_id');
        }

        $data = $this->validasiNominalMetode($input);
        $now = $this->now();
        $nowStr = $now->format('Y-m-d H:i:s');
        $tanggal = $now->format('Y-m-d');
        $bentuk = $data['metode'] === 'tunai' ? 'cash' : 'saldo';

        return Database::transaction(function () use (
            $pesertaId,
            $peserta,
            $desaId,
            $userId,
            $data,
            $bentuk,
            $tanggal,
            $nowStr,
            $request
        ): int {
            $shodaqohId = ShodaqohKas::create([
                'peserta_id' => $pesertaId,
                'nominal' => $data['nominal'],
                'metode' => $data['metode'],
                'status_konfirmasi' => 'dikonfirmasi',
                'dibuat_oleh' => $userId,
                'dikonfirmasi_oleh' => $userId,
                'dikonfirmasi_at' => $nowStr,
                'created_at' => $nowStr,
            ]);

            $kasId = KasTransaksi::create([
                'desa_id' => $desaId,
                'tanggal' => $tanggal,
                'jenis' => 'masuk',
                'bentuk' => $bentuk,
                'kategori' => 'Shodaqoh Kas',
                'nominal' => $data['nominal'],
                'keterangan' => 'Shodaqoh kas dari ' . $peserta['nama'] . ' (' . strtoupper($data['metode']) . ')',
                'bukti_path' => null,
                'sumber' => 'shodaqoh_kas',
                'shodaqoh_kas_id' => $shodaqohId,
                'created_by' => $userId,
                'now' => $nowStr,
            ]);

            AuditLog::catat(
                'user',
                $userId,
                'shodaqoh_kas',
                'create',
                'shodaqoh_kas',
                $shodaqohId,
                null,
                [
                    'peserta_id' => $pesertaId,
                    'nominal' => $data['nominal'],
                    'metode' => $data['metode'],
                    'status_konfirmasi' => 'dikonfirmasi',
                    'dibuat_oleh' => $userId,
                    'kas_transaksi_id' => $kasId,
                    'kas_bentuk' => $bentuk,
                ],
                'Input langsung shodaqoh kas atas nama ' . $peserta['nama'] . ' (Rp ' . number_format($data['nominal'], 0, ',', '.') . ')',
                $request->ip(),
                $request->userAgent()
            );

            WaQueue::antreUntukPeserta(
                'shodaqoh.dikonfirmasi',
                $pesertaId,
                [
                    'nominal' => $data['nominal'],
                    'metode' => $data['metode'],
                    'tujuan_shodaqoh' => 'kas',
                ],
                'shodaqoh_kas',
                $shodaqohId
            );

            return $shodaqohId;
        });
    }

    /**
     * Bendahara mengonfirmasi atau menolak pengajuan shodaqoh kas peserta.
     * Konfirmasi bersifat atomik dan idempoten: jika sudah dikonfirmasi, tidak membuat
     * transaksi kas kedua.
     *
     * @param array<string, mixed> $principal
     * @return string Status hasil ('dikonfirmasi'|'ditolak'|'sudah_dikonfirmasi')
     */
    public function prosesKonfirmasi(int $id, string $aksi, array $principal, Request $request): string
    {
        if (!in_array($aksi, ['dikonfirmasi', 'ditolak'], true)) {
            throw ValidasiException::satu('Aksi konfirmasi tidak valid.');
        }

        $userId = (int) $principal['id'];
        $desaId = (int) ($principal['desa_id'] ?? 1);
        $now = $this->now();
        $nowStr = $now->format('Y-m-d H:i:s');
        $tanggal = $now->format('Y-m-d');

        return Database::transaction(function () use ($id, $aksi, $userId, $desaId, $nowStr, $tanggal, $request): string {
            $row = ShodaqohKas::findById($id, true);
            if ($row === null || (int) $row['desa_id'] !== $desaId) {
                throw ValidasiException::satu('Data shodaqoh kas tidak ditemukan.');
            }

            $statusLama = (string) $row['status_konfirmasi'];

            if ($statusLama === 'dikonfirmasi') {
                if ($aksi === 'ditolak') {
                    throw ValidasiException::satu('Shodaqoh kas yang sudah dikonfirmasi tidak dapat ditolak.');
                }
                // Idempoten: sudah dikonfirmasi sebelumnya, jangan buat kas_transaksi kedua.
                return 'sudah_dikonfirmasi';
            }

            if ($statusLama === 'ditolak') {
                throw ValidasiException::satu('Pengajuan shodaqoh kas ini sudah ditolak.');
            }

            $stmt = Database::pdo()->prepare(
                'UPDATE shodaqoh_kas
                 SET status_konfirmasi = ?, dikonfirmasi_oleh = ?, dikonfirmasi_at = ?
                 WHERE id = ? AND status_konfirmasi = ?'
            );
            $stmt->execute([$aksi, $userId, $nowStr, $id, 'belum']);

            $kasId = null;
            $bentuk = null;
            if ($aksi === 'dikonfirmasi') {
                $bentuk = ((string) $row['metode'] === 'tunai') ? 'cash' : 'saldo';

                $cek = Database::pdo()->prepare('SELECT id FROM kas_transaksi WHERE shodaqoh_kas_id = ? LIMIT 1');
                $cek->execute([$id]);
                $existingKas = $cek->fetchColumn();

                if ($existingKas === false) {
                    $kasId = KasTransaksi::create([
                        'desa_id' => $desaId,
                        'tanggal' => $tanggal,
                        'jenis' => 'masuk',
                        'bentuk' => $bentuk,
                        'kategori' => 'Shodaqoh Kas',
                        'nominal' => (int) $row['nominal'],
                        'keterangan' => 'Shodaqoh kas dari ' . $row['peserta_nama'] . ' (' . strtoupper((string) $row['metode']) . ')',
                        'bukti_path' => null,
                        'sumber' => 'shodaqoh_kas',
                        'shodaqoh_kas_id' => $id,
                        'created_by' => $userId,
                        'now' => $nowStr,
                    ]);
                }
            }

            AuditLog::catat(
                'user',
                $userId,
                'shodaqoh_kas',
                $aksi === 'dikonfirmasi' ? 'shodaqoh.konfirmasi' : 'shodaqoh.tolak',
                'shodaqoh_kas',
                $id,
                ['status_konfirmasi' => $statusLama],
                [
                    'status_konfirmasi' => $aksi,
                    'nominal' => (int) $row['nominal'],
                    'metode' => $row['metode'],
                    'kas_transaksi_id' => $kasId,
                    'kas_bentuk' => $bentuk,
                ],
                ucfirst($aksi === 'dikonfirmasi' ? 'Konfirmasi' : 'Tolak') . ' shodaqoh kas #' . $id . ' (' . $row['peserta_nama'] . ')',
                $request->ip(),
                $request->userAgent()
            );

            if ($aksi === 'dikonfirmasi') {
                WaQueue::antreUntukPeserta(
                    'shodaqoh.dikonfirmasi',
                    (int) $row['peserta_id'],
                    [
                        'nominal' => (int) $row['nominal'],
                        'metode' => (string) $row['metode'],
                        'tujuan_shodaqoh' => 'kas',
                    ],
                    'shodaqoh_kas',
                    $id
                );
            }

            return $aksi;
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array{nominal: int, metode: string}
     */
    private function validasiNominalMetode(array $input): array
    {
        $errors = [];

        $nominalRaw = preg_replace('/[^\d]/', '', (string) ($input['nominal'] ?? '')) ?? '';
        $nominal = $nominalRaw !== '' ? (int) $nominalRaw : 0;
        if ($nominal <= 0) {
            $errors['nominal'] = 'Nominal shodaqoh harus lebih dari 0 rupiah.';
        }

        $metode = (string) ($input['metode'] ?? '');
        if (!in_array($metode, ['tunai', 'qris'], true)) {
            $errors['metode'] = 'Metode shodaqoh harus tunai atau qris.';
        }

        if ($errors !== []) {
            throw new ValidasiException($errors);
        }

        return [
            'nominal' => $nominal,
            'metode' => $metode,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function cariPesertaAktifDiDesa(int $pesertaId, int $desaId): ?array
    {
        if ($pesertaId <= 0) {
            return null;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT p.id, p.nama, k.nama AS kelompok_nama
             FROM peserta p
             JOIN kelompok k ON k.id = p.kelompok_id
             WHERE p.id = ? AND k.desa_id = ? AND p.aktif = 1
             LIMIT 1'
        );
        $stmt->execute([$pesertaId, $desaId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
    }

    private function nowStr(): string
    {
        return $this->now()->format('Y-m-d H:i:s');
    }
}
