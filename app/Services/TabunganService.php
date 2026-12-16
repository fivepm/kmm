<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\TabunganTransaksi;
use DateTimeImmutable;
use DateTimeZone;

final class TabunganService
{
    /**
     * Setor atau tarik tabungan peserta secara manual.
     * Menjamin saldo tidak pernah negatif menggunakan transaksi DB + SELECT ... FOR UPDATE.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     */
    public function catat(array $input, array $principal, Request $request): int
    {
        $desaId = (int) ($principal['desa_id'] ?? 1);
        $userId = (int) $principal['id'];
        $pesertaId = (int) ($input['peserta_id'] ?? 0);

        $peserta = TabunganTransaksi::infoPesertaMinimal($pesertaId, $desaId);
        if ($peserta === null || (int) $peserta['aktif'] !== 1) {
            throw ValidasiException::satu('Peserta tidak ditemukan atau tidak aktif.', 'peserta_id');
        }

        $data = $this->validasi($input);
        $nowStr = $this->nowStr();

        return Database::transaction(function () use ($pesertaId, $peserta, $data, $userId, $nowStr, $request): int {
            $saldoSaatIni = TabunganTransaksi::saldoPeserta($pesertaId, true);
            $efek = $this->efekSaldo($data['jenis'], $data['nominal']);

            if ($saldoSaatIni + $efek < 0) {
                throw ValidasiException::satu(
                    'Saldo tabungan tidak mencukupi. Saldo saat ini Rp ' . number_format($saldoSaatIni, 0, ',', '.') . '.',
                    'nominal'
                );
            }

            $id = TabunganTransaksi::create([
                'peserta_id' => $pesertaId,
                'tanggal' => $data['tanggal'],
                'jenis' => $data['jenis'],
                'nominal' => $data['nominal'],
                'keterangan' => $data['keterangan'],
                'created_by' => $userId,
                'now' => $nowStr,
            ]);

            AuditLog::catat(
                'user',
                $userId,
                'tabungan',
                'create',
                'tabungan_transaksi',
                $id,
                null,
                [
                    'peserta_id' => $pesertaId,
                    'tanggal' => $data['tanggal'],
                    'jenis' => $data['jenis'],
                    'nominal' => $data['nominal'],
                    'keterangan' => $data['keterangan'],
                ],
                ucfirst($data['jenis']) . ' tabungan ' . $peserta['nama'] . ' Rp ' . number_format($data['nominal'], 0, ',', '.'),
                $request->ip(),
                $request->userAgent()
            );

            return $id;
        });
    }

    /**
     * Mengubah transaksi tabungan dengan validasi agar saldo akhir tetap >= 0.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     */
    public function perbarui(int $id, array $input, array $principal, Request $request): void
    {
        $desaId = (int) ($principal['desa_id'] ?? 1);
        $userId = (int) $principal['id'];
        $data = $this->validasi($input);
        $nowStr = $this->nowStr();

        Database::transaction(function () use ($id, $desaId, $userId, $data, $nowStr, $request): void {
            $lama = TabunganTransaksi::findById($id);
            if ($lama === null || (int) $lama['desa_id'] !== $desaId) {
                throw ValidasiException::satu('Transaksi tabungan tidak ditemukan.');
            }

            $pesertaId = (int) $lama['peserta_id'];
            $saldoSaatIni = TabunganTransaksi::saldoPeserta($pesertaId, true);

            $efekLama = $this->efekSaldo((string) $lama['jenis'], (int) $lama['nominal']);
            $efekBaru = $this->efekSaldo($data['jenis'], $data['nominal']);
            $saldoSetelah = $saldoSaatIni - $efekLama + $efekBaru;

            if ($saldoSetelah < 0) {
                throw ValidasiException::satu(
                    'Perubahan ditolak karena menyebabkan saldo tabungan menjadi negatif (Rp ' . number_format($saldoSetelah, 0, ',', '.') . ').',
                    'nominal'
                );
            }

            TabunganTransaksi::update($id, [
                'tanggal' => $data['tanggal'],
                'jenis' => $data['jenis'],
                'nominal' => $data['nominal'],
                'keterangan' => $data['keterangan'],
                'now' => $nowStr,
            ]);

            AuditLog::catat(
                'user',
                $userId,
                'tabungan',
                'update',
                'tabungan_transaksi',
                $id,
                [
                    'tanggal' => $lama['tanggal'],
                    'jenis' => $lama['jenis'],
                    'nominal' => (int) $lama['nominal'],
                    'keterangan' => $lama['keterangan'],
                ],
                [
                    'tanggal' => $data['tanggal'],
                    'jenis' => $data['jenis'],
                    'nominal' => $data['nominal'],
                    'keterangan' => $data['keterangan'],
                ],
                'Ubah transaksi tabungan #' . $id . ' (' . $lama['peserta_nama'] . ')',
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /**
     * Soft delete transaksi tabungan dengan pemeriksaan saldo agar tidak negatif
     * (misal menghapus setoran lama ketika penarikan sudah terjadi).
     *
     * @param array<string, mixed> $principal
     */
    public function hapus(int $id, array $principal, Request $request): void
    {
        $desaId = (int) ($principal['desa_id'] ?? 1);
        $userId = (int) $principal['id'];
        $nowStr = $this->nowStr();

        Database::transaction(function () use ($id, $desaId, $userId, $nowStr, $request): void {
            $lama = TabunganTransaksi::findById($id);
            if ($lama === null || (int) $lama['desa_id'] !== $desaId) {
                throw ValidasiException::satu('Transaksi tabungan tidak ditemukan.');
            }

            $pesertaId = (int) $lama['peserta_id'];
            $saldoSaatIni = TabunganTransaksi::saldoPeserta($pesertaId, true);
            $efekLama = $this->efekSaldo((string) $lama['jenis'], (int) $lama['nominal']);
            $saldoSetelah = $saldoSaatIni - $efekLama;

            if ($saldoSetelah < 0) {
                throw ValidasiException::satu(
                    'Transaksi tidak dapat dihapus karena saldo peserta akan menjadi negatif (Rp ' . number_format($saldoSetelah, 0, ',', '.') . ').'
                );
            }

            TabunganTransaksi::softDelete($id, $nowStr);

            AuditLog::catat(
                'user',
                $userId,
                'tabungan',
                'delete',
                'tabungan_transaksi',
                $id,
                [
                    'peserta_id' => $pesertaId,
                    'tanggal' => $lama['tanggal'],
                    'jenis' => $lama['jenis'],
                    'nominal' => (int) $lama['nominal'],
                    'keterangan' => $lama['keterangan'],
                ],
                ['dihapus_at' => $nowStr],
                'Hapus (soft delete) transaksi tabungan #' . $id . ' (' . $lama['peserta_nama'] . ')',
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    private function efekSaldo(string $jenis, int $nominal): int
    {
        return $jenis === 'setor' ? $nominal : -$nominal;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{tanggal: string, jenis: string, nominal: int, keterangan: ?string}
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
        if (!in_array($jenis, ['setor', 'tarik'], true)) {
            $errors['jenis'] = 'Jenis transaksi harus setor atau tarik.';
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
            'nominal' => $nominal,
            'keterangan' => $keterangan !== '' ? $keterangan : null,
        ];
    }

    private function nowStr(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');
    }
}
