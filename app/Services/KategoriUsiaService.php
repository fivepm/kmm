<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\KategoriUsia;

final class KategoriUsiaService
{
    public const USIA_MAKS = 150;

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     */
    public function buat(array $input, array $principal, Request $request): int
    {
        $data = $this->validasi($input);

        return Database::transaction(function () use ($data, $principal, $request): int {
            $id = KategoriUsia::buat($data);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'kategori_usia',
                'create',
                'kategori_usia',
                $id,
                null,
                $data,
                'Tambah kategori usia ' . $data['nama'],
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
        $lama = KategoriUsia::findById($id);
        if ($lama === null) {
            throw ValidasiException::satu('Kategori usia tidak ditemukan.');
        }

        $data = $this->validasi($input, $id);

        Database::transaction(function () use ($id, $data, $lama, $principal, $request): void {
            KategoriUsia::ubah($id, $data);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'kategori_usia',
                'update',
                'kategori_usia',
                $id,
                [
                    'nama' => $lama['nama'],
                    'usia_min' => (int) $lama['usia_min'],
                    'usia_max' => $lama['usia_max'] !== null ? (int) $lama['usia_max'] : null,
                    'urutan' => (int) $lama['urutan'],
                    'aktif' => (int) $lama['aktif'],
                ],
                $data,
                'Ubah kategori usia ' . $data['nama'],
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /**
     * @param array<string, mixed> $principal
     */
    public function aturAktif(int $id, bool $aktif, array $principal, Request $request): void
    {
        $lama = KategoriUsia::findById($id);
        if ($lama === null) {
            throw ValidasiException::satu('Kategori usia tidak ditemukan.');
        }

        $data = [
            'nama' => (string) $lama['nama'],
            'usia_min' => (int) $lama['usia_min'],
            'usia_max' => $lama['usia_max'] !== null ? (int) $lama['usia_max'] : null,
            'urutan' => (int) $lama['urutan'],
            'aktif' => $aktif ? 1 : 0,
        ];

        if ($aktif) {
            $this->pastikanTidakTumpangTindih($data, $id);
        }

        Database::transaction(function () use ($id, $data, $lama, $aktif, $principal, $request): void {
            KategoriUsia::ubah($id, $data);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'kategori_usia',
                'update',
                'kategori_usia',
                $id,
                ['aktif' => (int) $lama['aktif']],
                ['aktif' => $aktif ? 1 : 0],
                $aktif ? 'Aktifkan kategori usia ' . $lama['nama'] : 'Nonaktifkan kategori usia ' . $lama['nama'],
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /**
     * Celah rentang pada kategori aktif (0 sampai USIA_MAKS).
     *
     * @return array<int, array{dari: int, sampai: int}>
     */
    public function celah(): array
    {
        $rentang = KategoriUsia::rentangAktif();

        if ($rentang === []) {
            return [['dari' => 0, 'sampai' => self::USIA_MAKS]];
        }

        usort($rentang, static fn (array $a, array $b): int => $a['usia_min'] <=> $b['usia_min']);

        $celah = [];
        $posisi = 0;

        foreach ($rentang as $item) {
            if ($item['usia_min'] > $posisi) {
                $celah[] = ['dari' => $posisi, 'sampai' => min(self::USIA_MAKS, $item['usia_min'] - 1)];
            }

            $batas = $item['usia_max'] ?? self::USIA_MAKS;
            $posisi = max($posisi, min(self::USIA_MAKS, $batas) + 1);

            if ($posisi > self::USIA_MAKS) {
                break;
            }
        }

        if ($posisi <= self::USIA_MAKS) {
            $celah[] = ['dari' => $posisi, 'sampai' => self::USIA_MAKS];
        }

        return $celah;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{nama: string, usia_min: int, usia_max: int|null, urutan: int, aktif: int}
     */
    private function validasi(array $input, ?int $kecualiId = null): array
    {
        $errors = [];

        $nama = trim((string) ($input['nama'] ?? ''));
        if ($nama === '') {
            $errors['nama'] = 'Nama kategori wajib diisi.';
        } elseif (mb_strlen($nama) > 50) {
            $errors['nama'] = 'Nama kategori maksimal 50 karakter.';
        } elseif (KategoriUsia::namaDipakai($nama, $kecualiId)) {
            $errors['nama'] = 'Nama kategori sudah dipakai.';
        }

        $usiaMinRaw = trim((string) ($input['usia_min'] ?? ''));
        $usiaMin = null;
        if ($usiaMinRaw === '' || !ctype_digit($usiaMinRaw)) {
            $errors['usia_min'] = 'Usia minimum wajib berupa angka.';
        } elseif ((int) $usiaMinRaw > self::USIA_MAKS) {
            $errors['usia_min'] = 'Usia minimum maksimal ' . self::USIA_MAKS . ' tahun.';
        } else {
            $usiaMin = (int) $usiaMinRaw;
        }

        $usiaMaxRaw = trim((string) ($input['usia_max'] ?? ''));
        $usiaMax = null;
        if ($usiaMaxRaw !== '') {
            if (!ctype_digit($usiaMaxRaw)) {
                $errors['usia_max'] = 'Usia maksimum harus angka atau dikosongkan.';
            } elseif ((int) $usiaMaxRaw > self::USIA_MAKS) {
                $errors['usia_max'] = 'Usia maksimum maksimal ' . self::USIA_MAKS . ' tahun.';
            } else {
                $usiaMax = (int) $usiaMaxRaw;
            }
        }

        if ($usiaMin !== null && $usiaMax !== null && $usiaMin > $usiaMax) {
            $errors['usia_max'] = 'Usia maksimum tidak boleh lebih kecil dari usia minimum.';
        }

        $urutanRaw = trim((string) ($input['urutan'] ?? '0'));
        $urutan = ctype_digit($urutanRaw) ? (int) $urutanRaw : 0;

        if ($errors !== []) {
            throw new ValidasiException($errors);
        }

        $data = [
            'nama' => $nama,
            'usia_min' => (int) $usiaMin,
            'usia_max' => $usiaMax,
            'urutan' => $urutan,
            'aktif' => array_key_exists('aktif', $input)
                ? ((string) $input['aktif'] !== '0' ? 1 : 0)
                : 1,
        ];

        if ($data['aktif'] === 1) {
            $this->pastikanTidakTumpangTindih($data, $kecualiId);
        }

        return $data;
    }

    /**
     * @param array{usia_min: int, usia_max: int|null} $data
     */
    private function pastikanTidakTumpangTindih(array $data, ?int $kecualiId): void
    {
        $baruMin = $data['usia_min'];
        $baruMax = $data['usia_max'] ?? self::USIA_MAKS;

        foreach (KategoriUsia::rentangAktif($kecualiId) as $lain) {
            $lainMin = $lain['usia_min'];
            $lainMax = $lain['usia_max'] ?? self::USIA_MAKS;

            if (max($baruMin, $lainMin) <= min($baruMax, $lainMax)) {
                $rentangLain = $lainMin . '–' . ($lain['usia_max'] ?? 'ke atas');
                throw ValidasiException::satu(
                    'Rentang usia tumpang tindih dengan kategori "' . $lain['nama'] . '" (' . $rentangLain . ' tahun).',
                    'usia_min'
                );
            }
        }
    }
}
