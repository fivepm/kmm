<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\Kelompok;
use App\Models\Peserta;
use DateTimeImmutable;
use Throwable;

final class PesertaService
{
    private const KOLOM_AUDIT = [
        'kelompok_id', 'nama', 'tempat_lahir', 'tanggal_lahir', 'jenis_kelamin', 'domisili',
        'no_wa', 'nama_ayah', 'no_wa_ayah', 'nama_ibu', 'no_wa_ibu', 'foto_path', 'aktif',
    ];

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $fileFoto
     * @param array<string, mixed> $principal
     * @return array{id: int, token: string}
     */
    public function buat(array $input, ?array $fileFoto, array $principal, Request $request): array
    {
        $data = $this->validasi($input, $principal, null);

        if ($fileFoto === null || (int) ($fileFoto['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw ValidasiException::satu('Foto peserta wajib diunggah.', 'foto');
        }

        $token = QrToken::generate();
        $data['foto_path'] = FotoService::simpan($fileFoto, 'peserta');
        $data['qr_token_hash'] = QrToken::hash($token);
        $data['created_by'] = (int) $principal['id'];

        try {
            $id = Database::transaction(function () use ($data, $principal, $request): int {
                $id = Peserta::buat($data);

                AuditLog::catat(
                    'user',
                    (int) $principal['id'],
                    'peserta',
                    'create',
                    'peserta',
                    $id,
                    null,
                    $this->untukAudit($data),
                    'Tambah peserta ' . $data['nama'],
                    $request->ip(),
                    $request->userAgent()
                );

                return $id;
            });
        } catch (Throwable $exception) {
            FotoService::hapus($data['foto_path']);
            throw $exception;
        }

        return ['id' => $id, 'token' => $token];
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $fileFoto
     * @param array<string, mixed> $principal
     */
    public function ubah(int $id, array $input, ?array $fileFoto, array $principal, Request $request): void
    {
        $lama = Peserta::findById($id);
        if ($lama === null) {
            throw ValidasiException::satu('Peserta tidak ditemukan.');
        }

        Scope::for($principal)->assertKelompok((int) $lama['kelompok_id']);

        $data = $this->validasi($input, $principal, $id);
        $data['aktif'] = (int) $lama['aktif'];
        $data['foto_path'] = (string) $lama['foto_path'];

        $fotoBaru = null;
        if ($fileFoto !== null && (int) ($fileFoto['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $fotoBaru = FotoService::simpan($fileFoto, 'peserta');
            $data['foto_path'] = $fotoBaru;
        }

        $auditLama = [];
        $auditBaru = [];
        foreach (self::KOLOM_AUDIT as $kolom) {
            $nilaiLama = $lama[$kolom] ?? null;
            $nilaiBaru = $data[$kolom] ?? null;
            if (in_array($kolom, ['kelompok_id', 'aktif'], true)) {
                $nilaiLama = $nilaiLama !== null ? (int) $nilaiLama : null;
                $nilaiBaru = $nilaiBaru !== null ? (int) $nilaiBaru : null;
            }
            if ($nilaiLama !== $nilaiBaru) {
                $auditLama[$kolom] = $nilaiLama;
                $auditBaru[$kolom] = $nilaiBaru;
            }
        }

        try {
            Database::transaction(function () use ($id, $data, $auditLama, $auditBaru, $principal, $request): void {
                Peserta::ubah($id, $data);

                AuditLog::catat(
                    'user',
                    (int) $principal['id'],
                    'peserta',
                    'update',
                    'peserta',
                    $id,
                    $auditLama === [] ? null : $auditLama,
                    $auditBaru === [] ? null : $auditBaru,
                    'Ubah data peserta ' . $data['nama'],
                    $request->ip(),
                    $request->userAgent()
                );
            });
        } catch (Throwable $exception) {
            if ($fotoBaru !== null) {
                FotoService::hapus($fotoBaru);
            }
            throw $exception;
        }

        if ($fotoBaru !== null) {
            FotoService::hapus((string) $lama['foto_path']);
        }
    }

    /**
     * @param array<string, mixed> $principal
     */
    public function aturAktif(int $id, bool $aktif, array $principal, Request $request): void
    {
        $lama = Peserta::findById($id);
        if ($lama === null) {
            throw ValidasiException::satu('Peserta tidak ditemukan.');
        }

        Scope::for($principal)->assertKelompok((int) $lama['kelompok_id']);

        Database::transaction(function () use ($id, $aktif, $lama, $principal, $request): void {
            Peserta::aturAktif($id, $aktif ? 1 : 0);

            if (!$aktif) {
                PerangkatLoginService::cabutSemua(
                    'peserta',
                    $id,
                    'user',
                    (int) $principal['id'],
                    'Pencabutan perangkat karena penonaktifan peserta ' . $lama['nama'],
                    $request
                );
            }

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'peserta',
                'update',
                'peserta',
                $id,
                ['aktif' => (int) $lama['aktif']],
                ['aktif' => $aktif ? 1 : 0],
                ($aktif ? 'Aktifkan' : 'Nonaktifkan') . ' peserta ' . $lama['nama'],
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /**
     * @param array<string, mixed> $principal
     * @return array{id: int, nama: string, kelompok_nama: string, token: string}
     */
    public function regenerasiQr(int $id, array $principal, Request $request): array
    {
        $peserta = Peserta::findById($id);
        if ($peserta === null) {
            throw ValidasiException::satu('Peserta tidak ditemukan.');
        }

        Scope::for($principal)->assertKelompok((int) $peserta['kelompok_id']);

        $token = QrToken::generate();

        Database::transaction(function () use ($id, $token, $peserta, $principal, $request): void {
            Peserta::perbaruiQr($id, QrToken::hash($token));
            PasskeyService::cabutSemua(
                'peserta',
                $id,
                'user',
                (int) $principal['id'],
                'Pencabutan passkey karena regenerasi QR peserta ' . $peserta['nama'],
                $request
            );
            PerangkatLoginService::cabutSemua(
                'peserta',
                $id,
                'user',
                (int) $principal['id'],
                'Pencabutan perangkat karena regenerasi QR peserta ' . $peserta['nama'],
                $request
            );

            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'peserta',
                'qr.regenerate',
                'peserta',
                $id,
                ['qr_version' => (int) $peserta['qr_version']],
                ['qr_version' => (int) $peserta['qr_version'] + 1],
                'Regenerasi QR peserta ' . $peserta['nama'],
                $request->ip(),
                $request->userAgent()
            );
        });

        return [
            'id' => $id,
            'nama' => (string) $peserta['nama'],
            'kelompok_nama' => (string) $peserta['kelompok_nama'],
            'token' => $token,
        ];
    }

    /**
     * Regenerasi massal (QR lama langsung tidak berlaku).
     *
     * @param array<string, mixed> $principal
     * @return array<int, array{id: int, nama: string, kelompok_nama: string, token: string}>
     */
    public function regenerasiMassal(array $principal, Request $request): array
    {
        $scope = Scope::for($principal);
        $daftar = Peserta::idsDalamCakupan($scope->kelompokIds());
        $hasil = [];

        Database::transaction(function () use ($daftar, $principal, $request, &$hasil): void {
            foreach ($daftar as $peserta) {
                $token = QrToken::generate();
                Peserta::perbaruiQr($peserta['id'], QrToken::hash($token));
                PasskeyService::cabutSemua(
                    'peserta',
                    (int) $peserta['id'],
                    'user',
                    (int) $principal['id'],
                    'Pencabutan passkey karena regenerasi QR massal peserta ' . $peserta['nama'],
                    $request
                );
                PerangkatLoginService::cabutSemua(
                    'peserta',
                    (int) $peserta['id'],
                    'user',
                    (int) $principal['id'],
                    'Pencabutan perangkat karena regenerasi QR massal peserta ' . $peserta['nama'],
                    $request
                );

                AuditLog::catat(
                    'user',
                    (int) $principal['id'],
                    'peserta',
                    'qr.regenerate',
                    'peserta',
                    $peserta['id'],
                    null,
                    ['qr_diregenerasi_massal' => true],
                    'Regenerasi QR massal peserta ' . $peserta['nama'],
                    $request->ip(),
                    $request->userAgent()
                );

                $hasil[] = [
                    'id' => $peserta['id'],
                    'nama' => $peserta['nama'],
                    'kelompok_nama' => $peserta['kelompok_nama'],
                    'token' => $token,
                ];
            }
        });

        return $hasil;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     * @return array<string, mixed>
     */
    private function validasi(array $input, array $principal, ?int $kecualiId): array
    {
        $errors = [];

        $kelompokId = (int) ($input['kelompok_id'] ?? 0);
        $kelompok = $kelompokId > 0 ? Kelompok::findById($kelompokId) : null;
        if ($kelompok === null || (int) $kelompok['aktif'] !== 1) {
            $errors['kelompok_id'] = 'Kelompok wajib dipilih dan harus aktif.';
        } else {
            try {
                Scope::for($principal)->assertKelompok($kelompokId);
            } catch (AccessDeniedException) {
                $errors['kelompok_id'] = 'Anda tidak berhak menambah peserta di kelompok ini.';
            }
        }

        $nama = trim((string) ($input['nama'] ?? ''));
        if ($nama === '') {
            $errors['nama'] = 'Nama peserta wajib diisi.';
        } elseif (mb_strlen($nama) > 100) {
            $errors['nama'] = 'Nama peserta maksimal 100 karakter.';
        }

        $tempatLahir = trim((string) ($input['tempat_lahir'] ?? ''));
        if ($tempatLahir === '') {
            $errors['tempat_lahir'] = 'Tempat lahir wajib diisi.';
        } elseif (mb_strlen($tempatLahir) > 100) {
            $errors['tempat_lahir'] = 'Tempat lahir maksimal 100 karakter.';
        }

        $tanggalLahirRaw = trim((string) ($input['tanggal_lahir'] ?? ''));
        $tanggalLahir = null;
        if ($tanggalLahirRaw === '') {
            $errors['tanggal_lahir'] = 'Tanggal lahir wajib diisi.';
        } else {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggalLahirRaw);
            $valid = $parsed !== false && $parsed->format('Y-m-d') === $tanggalLahirRaw;
            if (!$valid) {
                $errors['tanggal_lahir'] = 'Format tanggal lahir tidak valid.';
            } elseif ($parsed > new DateTimeImmutable('today')) {
                $errors['tanggal_lahir'] = 'Tanggal lahir tidak boleh di masa depan.';
            } elseif ($parsed->diff(new DateTimeImmutable('today'))->y > 150) {
                $errors['tanggal_lahir'] = 'Tanggal lahir tidak wajar (lebih dari 150 tahun).';
            } else {
                $tanggalLahir = $parsed->format('Y-m-d');
            }
        }

        $jenisKelamin = strtoupper(trim((string) ($input['jenis_kelamin'] ?? '')));
        if (!in_array($jenisKelamin, ['L', 'P'], true)) {
            $errors['jenis_kelamin'] = 'Jenis kelamin wajib dipilih.';
        }

        $domisili = trim((string) ($input['domisili'] ?? ''));
        if ($domisili === '') {
            $errors['domisili'] = 'Domisili wajib diisi.';
        } elseif (mb_strlen($domisili) > 255) {
            $errors['domisili'] = 'Domisili maksimal 255 karakter.';
        }

        $noWa = $this->nomor($input['no_wa'] ?? null, 'Nomor WhatsApp peserta', 'no_wa', $errors);
        $noWaAyah = $this->nomor($input['no_wa_ayah'] ?? null, 'Nomor WhatsApp ayah', 'no_wa_ayah', $errors);
        $noWaIbu = $this->nomor($input['no_wa_ibu'] ?? null, 'Nomor WhatsApp ibu', 'no_wa_ibu', $errors);

        $namaAyah = $this->teksOpsional($input['nama_ayah'] ?? null, 'Nama ayah', 'nama_ayah', $errors);
        $namaIbu = $this->teksOpsional($input['nama_ibu'] ?? null, 'Nama ibu', 'nama_ibu', $errors);

        if ($errors !== []) {
            throw new ValidasiException($errors);
        }

        return [
            'kelompok_id' => $kelompokId,
            'nama' => $nama,
            'tempat_lahir' => $tempatLahir,
            'tanggal_lahir' => $tanggalLahir,
            'jenis_kelamin' => $jenisKelamin,
            'domisili' => $domisili,
            'no_wa' => $noWa,
            'nama_ayah' => $namaAyah,
            'no_wa_ayah' => $noWaAyah,
            'nama_ibu' => $namaIbu,
            'no_wa_ibu' => $noWaIbu,
        ];
    }

    /**
     * @param array<string, string> $errors
     */
    private function nomor(mixed $nilai, string $label, string $field, array &$errors): ?string
    {
        try {
            return NomorWa::normalisasi(is_string($nilai) || is_numeric($nilai) ? (string) $nilai : null, $label);
        } catch (ValidasiException $exception) {
            $errors[$field] = $exception->getMessage();
            return null;
        }
    }

    /**
     * @param array<string, string> $errors
     */
    private function teksOpsional(mixed $nilai, string $label, string $field, array &$errors): ?string
    {
        $teks = trim((string) ($nilai ?? ''));

        if ($teks === '') {
            return null;
        }

        if (mb_strlen($teks) > 100) {
            $errors[$field] = $label . ' maksimal 100 karakter.';
            return null;
        }

        return $teks;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function untukAudit(array $data): array
    {
        $hasil = [];
        foreach (self::KOLOM_AUDIT as $kolom) {
            if (array_key_exists($kolom, $data)) {
                $hasil[$kolom] = $data[$kolom];
            }
        }

        return $hasil;
    }
}
