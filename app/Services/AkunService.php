<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\Kelompok;
use App\Models\User;

final class AkunService
{
    /** Role non-peserta yang boleh dikelola ketua desa. */
    public const ROLES = [
        'pembina_desa',
        'pembina_kelompok',
        'ketua_desa',
        'sekretaris_desa',
        'bendahara_desa',
        'divisi_administrasi',
        'divisi_presensi',
        'ketua_kelompok',
    ];

    private const ROLE_KELOMPOK = ['pembina_kelompok', 'ketua_kelompok'];

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     * @return array{id: int, token: string, nama: string}
     */
    public function buat(array $input, array $principal, Request $request): array
    {
        $data = $this->validasi($input);
        $data['desa_id'] = (int) ($principal['desa_id'] ?? 0);
        $token = QrToken::generate();
        $data['qr_token_hash'] = QrToken::hash($token);

        $id = Database::transaction(function () use ($data, $principal, $request): int {
            $id = User::buat($data);

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'akun',
                'create',
                'users',
                $id,
                null,
                [
                    'nama' => $data['nama'],
                    'role' => $data['role'],
                    'kelompok_id' => $data['kelompok_id'],
                    'aktif' => $data['aktif'],
                ],
                'Tambah akun ' . $data['nama'],
                $request->ip(),
                $request->userAgent()
            );

            return $id;
        });

        return ['id' => $id, 'token' => $token, 'nama' => (string) $data['nama']];
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     */
    public function ubah(int $id, array $input, array $principal, Request $request): void
    {
        $lama = User::findById($id);
        if ($lama === null || (string) $lama['role'] === 'peserta') {
            throw ValidasiException::satu('Akun tidak ditemukan.');
        }

        $data = $this->validasi($input);

        if ($id === (int) $principal['id'] && $data['role'] !== (string) $lama['role']) {
            throw ValidasiException::satu('Anda tidak dapat mengubah peran akun sendiri.', 'role');
        }

        if (
            (string) $lama['role'] === 'ketua_desa'
            && $data['role'] !== 'ketua_desa'
            && (int) $lama['aktif'] === 1
            && User::jumlahKetuaAktif() <= 1
        ) {
            throw ValidasiException::satu('Harus ada minimal satu Ketua KMM Desa yang aktif.', 'role');
        }

        if ($id === (int) $principal['id'] && $data['aktif'] === 0) {
            throw ValidasiException::satu('Anda tidak dapat menonaktifkan akun sendiri.', 'aktif');
        }

        if (
            (string) $lama['role'] === 'ketua_desa'
            && $data['aktif'] === 0
            && (int) $lama['aktif'] === 1
            && User::jumlahKetuaAktif() <= 1
        ) {
            throw ValidasiException::satu('Harus ada minimal satu Ketua KMM Desa yang aktif.', 'aktif');
        }

        Database::transaction(function () use ($id, $data, $lama, $principal, $request): void {
            User::ubah($id, $data);

            if ($data['aktif'] === 0) {
                PerangkatLoginService::cabutSemua(
                    'user',
                    $id,
                    'user',
                    (int) $principal['id'],
                    'Pencabutan perangkat karena penonaktifan akun ' . $data['nama'],
                    $request
                );
            }

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'akun',
                'update',
                'users',
                $id,
                [
                    'nama' => $lama['nama'],
                    'role' => $lama['role'],
                    'kelompok_id' => $lama['kelompok_id'] !== null ? (int) $lama['kelompok_id'] : null,
                    'aktif' => (int) $lama['aktif'],
                ],
                [
                    'nama' => $data['nama'],
                    'role' => $data['role'],
                    'kelompok_id' => $data['kelompok_id'],
                    'aktif' => $data['aktif'],
                ],
                'Ubah akun ' . $data['nama'],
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
        $lama = User::findById($id);
        if ($lama === null || (string) $lama['role'] === 'peserta') {
            throw ValidasiException::satu('Akun tidak ditemukan.');
        }

        if ($id === (int) $principal['id'] && !$aktif) {
            throw ValidasiException::satu('Anda tidak dapat menonaktifkan akun sendiri.');
        }

        if (
            (string) $lama['role'] === 'ketua_desa'
            && !$aktif
            && (int) $lama['aktif'] === 1
            && User::jumlahKetuaAktif() <= 1
        ) {
            throw ValidasiException::satu('Harus ada minimal satu Ketua KMM Desa yang aktif.');
        }

        Database::transaction(function () use ($id, $aktif, $lama, $principal, $request): void {
            User::aturAktif($id, $aktif ? 1 : 0);

            if (!$aktif) {
                PerangkatLoginService::cabutSemua(
                    'user',
                    $id,
                    'user',
                    (int) $principal['id'],
                    'Pencabutan perangkat karena penonaktifan akun ' . $lama['nama'],
                    $request
                );
            }

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'akun',
                'update',
                'users',
                $id,
                ['aktif' => (int) $lama['aktif']],
                ['aktif' => $aktif ? 1 : 0],
                ($aktif ? 'Aktifkan' : 'Nonaktifkan') . ' akun ' . $lama['nama'],
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /**
     * Reset PIN: PIN dikosongkan sehingga pengguna membuat PIN baru saat login.
     *
     * @param array<string, mixed> $principal
     */
    public function resetPin(int $id, array $principal, Request $request): void
    {
        $akun = User::findById($id);
        if ($akun === null || (string) $akun['role'] === 'peserta') {
            throw ValidasiException::satu('Akun tidak ditemukan.');
        }

        Database::transaction(function () use ($id, $akun, $principal, $request): void {
            User::setPinHash($id, null);
            PasskeyService::cabutSemua(
                'user',
                $id,
                'user',
                (int) $principal['id'],
                'Pencabutan passkey karena reset PIN akun ' . $akun['nama'],
                $request
            );
            PerangkatLoginService::cabutSemua(
                'user',
                $id,
                'user',
                (int) $principal['id'],
                'Pencabutan perangkat karena reset PIN akun ' . $akun['nama'],
                $request
            );

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'akun',
                'pin.reset',
                'users',
                $id,
                null,
                ['pin_direset' => true],
                'Reset PIN akun ' . $akun['nama'] . ' (pengguna membuat PIN baru saat login)',
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /**
     * @param array<string, mixed> $principal
     * @return array{id: int, nama: string, token: string}
     */
    public function regenerasiQr(int $id, array $principal, Request $request): array
    {
        $akun = User::findById($id);
        if ($akun === null || (string) $akun['role'] === 'peserta') {
            throw ValidasiException::satu('Akun tidak ditemukan.');
        }

        $token = QrToken::generate();

        Database::transaction(function () use ($id, $token, $akun, $principal, $request): void {
            User::perbaruiQr($id, QrToken::hash($token));
            PasskeyService::cabutSemua(
                'user',
                $id,
                'user',
                (int) $principal['id'],
                'Pencabutan passkey karena regenerasi QR akun ' . $akun['nama'],
                $request
            );
            PerangkatLoginService::cabutSemua(
                'user',
                $id,
                'user',
                (int) $principal['id'],
                'Pencabutan perangkat karena regenerasi QR akun ' . $akun['nama'],
                $request
            );

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'akun',
                'qr.regenerate',
                'users',
                $id,
                ['qr_version' => (int) $akun['qr_version']],
                ['qr_version' => (int) $akun['qr_version'] + 1],
                'Regenerasi QR akun ' . $akun['nama'],
                $request->ip(),
                $request->userAgent()
            );
        });

        return ['id' => $id, 'nama' => (string) $akun['nama'], 'token' => $token];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{nama: string, role: string, kelompok_id: int|null, aktif: int}
     */
    private function validasi(array $input): array
    {
        $errors = [];

        $nama = trim((string) ($input['nama'] ?? ''));
        if ($nama === '') {
            $errors['nama'] = 'Nama wajib diisi.';
        } elseif (mb_strlen($nama) > 100) {
            $errors['nama'] = 'Nama maksimal 100 karakter.';
        }

        $role = trim((string) ($input['role'] ?? ''));
        if (!in_array($role, self::ROLES, true)) {
            $errors['role'] = 'Peran wajib dipilih.';
        }

        $kelompokId = (int) ($input['kelompok_id'] ?? 0);
        $butuhKelompok = in_array($role, self::ROLE_KELOMPOK, true);
        $kelompokValid = null;

        if ($butuhKelompok) {
            $kelompok = $kelompokId > 0 ? Kelompok::findById($kelompokId) : null;
            if ($kelompok === null || (int) $kelompok['aktif'] !== 1) {
                $errors['kelompok_id'] = 'Peran ini wajib memiliki kelompok yang aktif.';
            } else {
                $kelompokValid = $kelompokId;
            }
        }

        if ($errors !== []) {
            throw new ValidasiException($errors);
        }

        // Akun baru tanpa field status langsung aktif; form ubah selalu mengirim nilai.
        $aktif = array_key_exists('aktif', $input)
            ? ((string) $input['aktif'] === '1' ? 1 : 0)
            : 1;

        return [
            'nama' => $nama,
            'role' => $role,
            'kelompok_id' => $kelompokValid,
            'aktif' => $aktif,
        ];
    }
}
