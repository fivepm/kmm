<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\Setting;
use App\Models\TabunganPengajuan;
use App\Models\TabunganTransaksi;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

final class TabunganPengajuanService
{
    /**
     * Peserta mengajukan setoran atau penarikan tabungan.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     * @param array<string, mixed>|null $buktiFile
     */
    public function ajukan(array $input, array $principal, Request $request, ?array $buktiFile = null): int
    {
        $pesertaId = Scope::for($principal)->ownPesertaId() ?? 0;
        $desaId = (int) ($principal['desa_id'] ?? 1);
        $peserta = $pesertaId > 0 ? TabunganTransaksi::infoPesertaMinimal($pesertaId, $desaId) : null;
        if ($peserta === null || (int) $peserta['aktif'] !== 1) {
            throw ValidasiException::satu('Akun peserta tidak aktif atau tidak ditemukan.');
        }

        $data = $this->validasiPengajuan($input);
        $buktiPath = null;

        if ($data['jenis'] === 'setor' && $data['metode'] === 'qris') {
            if (!self::isQrisTersedia()) {
                throw ValidasiException::satu(
                    'Metode QRIS belum tersedia karena gambar QRIS belum diunggah.',
                    'metode'
                );
            }

            if ($buktiFile === null || (int) ($buktiFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                throw ValidasiException::satu(
                    'Bukti transfer wajib dilampirkan untuk setoran metode QRIS.',
                    'bukti'
                );
            }

            $upload = UploadBerkas::simpan(
                $buktiFile,
                'tabungan',
                UploadBerkas::MIME_BUKTI_KAS,
                UploadBerkas::MAKS_BYTE,
                'bukti',
                'Bukti transfer hanya boleh JPG, PNG, WebP, atau PDF.'
            );
            $buktiPath = $upload['path'];
        }

        $nowStr = $this->nowStr();

        try {
            return Database::transaction(function () use ($pesertaId, $peserta, $data, $buktiPath, $nowStr, $request): int {
                // Kunci baris peserta terlebih dahulu agar pengecekan satu pengajuan menunggu & saldo atomik.
                TabunganTransaksi::saldoPeserta($pesertaId, true);

                if (TabunganPengajuan::hasMenungguByJenis($pesertaId, $data['jenis'])) {
                    $label = $data['jenis'] === 'setor' ? 'setoran' : 'penarikan';
                    throw ValidasiException::satu(
                        'Anda masih memiliki pengajuan ' . $label . ' yang menunggu diproses.',
                        'jenis'
                    );
                }

                if ($data['jenis'] === 'tarik') {
                    $saldoTersedia = TabunganPengajuan::saldoTersedia($pesertaId, false);
                    if ($data['nominal'] > $saldoTersedia) {
                        throw ValidasiException::satu(
                            'Nominal penarikan melebihi saldo tersedia (Rp ' . number_format(max(0, $saldoTersedia), 0, ',', '.') . ').',
                            'nominal'
                        );
                    }
                }

                $id = TabunganPengajuan::create([
                    'peserta_id' => $pesertaId,
                    'jenis' => $data['jenis'],
                    'nominal' => $data['nominal'],
                    'metode' => $data['metode'],
                    'bukti_path' => $buktiPath,
                    'catatan' => $data['catatan'],
                    'now' => $nowStr,
                ]);

                AuditLog::catat(
                    'peserta',
                    $pesertaId,
                    'tabungan_pengajuan',
                    'create',
                    'tabungan_pengajuan',
                    $id,
                    null,
                    [
                        'peserta_id' => $pesertaId,
                        'jenis' => $data['jenis'],
                        'nominal' => $data['nominal'],
                        'metode' => $data['metode'],
                        'bukti_path' => $buktiPath,
                        'catatan' => $data['catatan'],
                        'status' => 'menunggu',
                    ],
                    'Ajukan ' . $data['jenis'] . ' tabungan ' . $peserta['nama'] . ' Rp ' . number_format($data['nominal'], 0, ',', '.'),
                    $request->ip(),
                    $request->userAgent()
                );

                return $id;
            });
        } catch (Throwable $e) {
            if ($buktiPath !== null) {
                UploadBerkas::hapus($buktiPath);
            }
            throw $e;
        }
    }

    /**
     * Peserta membatalkan pengajuan miliknya yang masih berstatus 'menunggu'.
     *
     * @param array<string, mixed> $principal
     */
    public function batalkan(int $id, array $principal, Request $request): void
    {
        $pesertaId = Scope::for($principal)->ownPesertaId() ?? 0;
        $nowStr = $this->nowStr();

        Database::transaction(function () use ($id, $pesertaId, $nowStr, $request): void {
            $row = TabunganPengajuan::findById($id, true);
            if ($row === null || (int) $row['peserta_id'] !== $pesertaId) {
                throw ValidasiException::satu('Pengajuan tabungan tidak ditemukan.');
            }

            if ((string) $row['status'] !== 'menunggu') {
                throw ValidasiException::satu('Hanya pengajuan berstatus menunggu yang dapat dibatalkan.');
            }

            TabunganPengajuan::markDibatalkan($id, $pesertaId, $nowStr);

            AuditLog::catat(
                'peserta',
                $pesertaId,
                'tabungan_pengajuan',
                'cancel',
                'tabungan_pengajuan',
                $id,
                ['status' => 'menunggu'],
                ['status' => 'dibatalkan'],
                'Peserta membatalkan pengajuan tabungan #' . $id,
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /**
     * Bendahara menyetujui pengajuan dalam SATU transaksi DB secara atomik dan idempoten.
     *
     * @param array<string, mixed> $principal
     */
    public function setujui(int $id, array $principal, Request $request): int
    {
        $desaId = (int) ($principal['desa_id'] ?? 1);
        $userId = (int) $principal['id'];
        $nowStr = $this->nowStr();
        $today = substr($nowStr, 0, 10);

        return Database::transaction(function () use ($id, $desaId, $userId, $nowStr, $today, $request): int {
            $row = TabunganPengajuan::findById($id, true);
            if ($row === null || (int) $row['desa_id'] !== $desaId) {
                throw ValidasiException::satu('Pengajuan tabungan tidak ditemukan.');
            }

            if ((string) $row['status'] !== 'menunggu' || $row['tabungan_transaksi_id'] !== null) {
                throw ValidasiException::satu('Pengajuan ini sudah diproses sebelumnya.');
            }

            $pesertaId = (int) $row['peserta_id'];
            $saldoTersedia = TabunganPengajuan::saldoTersedia($pesertaId, true, $id);
            $jenis = (string) $row['jenis'];
            $nominal = (int) $row['nominal'];

            if ($jenis === 'tarik' && $nominal > $saldoTersedia) {
                throw ValidasiException::satu(
                    'Penarikan tidak dapat disetujui karena saldo tidak mencukupi (tersedia Rp ' . number_format(max(0, $saldoTersedia), 0, ',', '.') . ').'
                );
            }

            $catatan = trim((string) ($row['catatan'] ?? ''));
            if ($catatan !== '') {
                $keterangan = mb_substr($catatan, 0, 255);
            } elseif ($jenis === 'setor') {
                $metodeTag = !empty($row['metode']) ? ' [' . strtoupper((string) $row['metode']) . ']' : '';
                $keterangan = 'Setoran via pengajuan #' . $id . $metodeTag;
            } else {
                $keterangan = 'Penarikan via pengajuan #' . $id;
            }

            $transaksiId = TabunganTransaksi::create([
                'peserta_id' => $pesertaId,
                'tanggal' => $today,
                'jenis' => $jenis,
                'nominal' => $nominal,
                'keterangan' => $keterangan,
                'created_by' => $userId,
                'now' => $nowStr,
            ]);

            TabunganPengajuan::markDisetujui($id, $userId, $transaksiId, $nowStr);

            AuditLog::catat(
                'user',
                $userId,
                'tabungan_pengajuan',
                'approve',
                'tabungan_pengajuan',
                $id,
                [
                    'status' => 'menunggu',
                    'tabungan_transaksi_id' => null,
                ],
                [
                    'status' => 'disetujui',
                    'tabungan_transaksi_id' => $transaksiId,
                    'peserta_id' => $pesertaId,
                    'jenis' => $jenis,
                    'nominal' => $nominal,
                ],
                'Setujui pengajuan ' . $jenis . ' tabungan #' . $id . ' (' . $row['peserta_nama'] . ') Rp ' . number_format($nominal, 0, ',', '.'),
                $request->ip(),
                $request->userAgent()
            );

            return $transaksiId;
        });
    }

    /**
     * Bendahara menolak pengajuan dengan alasan wajib.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     */
    public function tolak(int $id, array $input, array $principal, Request $request): void
    {
        $desaId = (int) ($principal['desa_id'] ?? 1);
        $userId = (int) $principal['id'];
        $alasan = trim((string) ($input['alasan_penolakan'] ?? ''));
        if ($alasan === '') {
            throw ValidasiException::satu('Alasan penolakan wajib diisi.', 'alasan_penolakan');
        }
        if (mb_strlen($alasan) > 255) {
            throw ValidasiException::satu('Alasan penolakan maksimal 255 karakter.', 'alasan_penolakan');
        }

        $nowStr = $this->nowStr();

        Database::transaction(function () use ($id, $desaId, $userId, $alasan, $nowStr, $request): void {
            $row = TabunganPengajuan::findById($id, true);
            if ($row === null || (int) $row['desa_id'] !== $desaId) {
                throw ValidasiException::satu('Pengajuan tabungan tidak ditemukan.');
            }

            if ((string) $row['status'] !== 'menunggu') {
                throw ValidasiException::satu('Pengajuan ini sudah diproses sebelumnya.');
            }

            TabunganPengajuan::markDitolak($id, $userId, $alasan, $nowStr);

            AuditLog::catat(
                'user',
                $userId,
                'tabungan_pengajuan',
                'reject',
                'tabungan_pengajuan',
                $id,
                [
                    'status' => 'menunggu',
                    'alasan_penolakan' => null,
                ],
                [
                    'status' => 'ditolak',
                    'alasan_penolakan' => $alasan,
                ],
                'Tolak pengajuan tabungan #' . $id . ' (' . $row['peserta_nama'] . ')',
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    public static function isQrisTersedia(): bool
    {
        return UploadGambar::pathAman(Setting::get('qris_path')) !== null;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{jenis: string, nominal: int, metode: ?string, catatan: ?string}
     */
    private function validasiPengajuan(array $input): array
    {
        $errors = [];

        $jenis = (string) ($input['jenis'] ?? '');
        if (!in_array($jenis, ['setor', 'tarik'], true)) {
            $errors['jenis'] = 'Jenis pengajuan tidak valid.';
        }

        $nominalInput = trim((string) ($input['nominal'] ?? ''));
        $nominal = 0;
        if ($nominalInput !== '' && preg_match('/^\d+$/', $nominalInput) === 1) {
            $nominal = (int) $nominalInput;
        } elseif ($nominalInput !== '' && !str_starts_with($nominalInput, '-')) {
            // Izinkan pemisah ribuan titik/koma dari input teks, tapi tolak angka negatif.
            $digits = preg_replace('/[.,\s]/', '', $nominalInput) ?? '';
            if ($digits !== '' && preg_match('/^\d+$/', $digits) === 1) {
                $nominal = (int) $digits;
            }
        }
        if ($nominal <= 0) {
            $errors['nominal'] = 'Nominal harus berupa bilangan bulat lebih dari 0 rupiah.';
        }

        $metode = null;
        if ($jenis === 'setor') {
            $metode = (string) ($input['metode'] ?? '');
            if (!in_array($metode, ['tunai', 'qris'], true)) {
                $errors['metode'] = 'Metode setoran harus tunai atau QRIS.';
            }
        }

        $catatan = trim((string) ($input['catatan'] ?? ''));
        if (mb_strlen($catatan) > 255) {
            $errors['catatan'] = 'Catatan maksimal 255 karakter.';
        }

        if ($errors !== []) {
            throw new ValidasiException($errors);
        }

        return [
            'jenis' => $jenis,
            'nominal' => $nominal,
            'metode' => $metode,
            'catatan' => $catatan !== '' ? $catatan : null,
        ];
    }

    private function nowStr(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');
    }
}
