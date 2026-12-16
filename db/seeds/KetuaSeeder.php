<?php

declare(strict_types=1);

use App\Services\QrToken;
use Phinx\Seed\AbstractSeed;

final class KetuaSeeder extends AbstractSeed
{
    public function run(): void
    {
        $desaNama = $this->env('DESA_NAMA');
        $ketuaNama = $this->env('KETUA_NAMA');
        $ketuaPin = $this->env('KETUA_PIN');
        $ketuaQrToken = $this->env('KETUA_QR_TOKEN');

        if ($desaNama === null || $desaNama === '') {
            throw new RuntimeException('DESA_NAMA wajib diisi di .env.');
        }
        if ($ketuaNama === null || $ketuaNama === '') {
            throw new RuntimeException('KETUA_NAMA wajib diisi di .env.');
        }
        if ($ketuaPin === null || !preg_match('/^\d{6}$/', $ketuaPin)) {
            throw new RuntimeException('KETUA_PIN wajib diisi di .env dan harus tepat 6 digit angka.');
        }
        if ($ketuaQrToken !== null && strlen($ketuaQrToken) < 32) {
            throw new RuntimeException('KETUA_QR_TOKEN minimal 32 byte acak (mis. 64 karakter hex).');
        }

        $pdo = $this->getAdapter()->getConnection();
        $now = date('Y-m-d H:i:s');

        $ownTransaction = !$pdo->inTransaction();
        if ($ownTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $desa = $pdo->query('SELECT id, nama FROM desa ORDER BY id ASC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            if ($desa === false) {
                $stmt = $pdo->prepare('INSERT INTO desa (nama, created_at, updated_at) VALUES (?, ?, ?)');
                $stmt->execute([$desaNama, $now, $now]);
                $desaId = (int) $pdo->lastInsertId();
                $desaNamaFinal = $desaNama;
            } else {
                $desaId = (int) $desa['id'];
                $desaNamaFinal = (string) $desa['nama'];
            }

            $this->ensureSetting($pdo, 'nama_web', $desaNamaFinal, $now);
            $this->ensureSetting($pdo, 'presensi_buka_menit', '15', $now);
            $this->ensureSetting($pdo, 'presensi_toleransi_menit', '15', $now);
            $this->ensureSetting($pdo, 'wa_aktif', '0', $now);

            $existing = $pdo->query("SELECT id FROM users WHERE role = 'ketua_desa' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if ($existing !== false) {
                if ($ownTransaction) {
                    $pdo->commit();
                }
                $this->getOutput()->writeln('<comment>Akun ketua KMM desa sudah ada. Seeder dilewati (idempoten).</comment>');
                return;
            }

            $rawToken = $ketuaQrToken !== null && $ketuaQrToken !== ''
                ? $ketuaQrToken
                : QrToken::generate();
            $tokenDariEnv = $ketuaQrToken !== null && $ketuaQrToken !== '';

            $stmt = $pdo->prepare(
                'INSERT INTO users
                    (nama, role, desa_id, kelompok_id, pin_hash, qr_token_hash, qr_version, aktif,
                     failed_pin_attempts, locked_until, last_login_at, created_at, updated_at)
                 VALUES (?, ?, ?, NULL, ?, ?, 1, 1, 0, NULL, NULL, ?, ?)'
            );
            $stmt->execute([
                $ketuaNama,
                'ketua_desa',
                $desaId,
                password_hash($ketuaPin, PASSWORD_DEFAULT),
                QrToken::hash($rawToken),
                $now,
                $now,
            ]);
            $userId = (int) $pdo->lastInsertId();

            $audit = $pdo->prepare(
                'INSERT INTO audit_logs
                    (actor_type, actor_id, modul, aksi, entitas, entitas_id, data_lama, data_baru, keterangan, ip, user_agent, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $audit->execute([
                'sistem',
                null,
                'akun',
                'create',
                'users',
                $userId,
                null,
                json_encode([
                    'nama' => $ketuaNama,
                    'role' => 'ketua_desa',
                    'desa_id' => $desaId,
                    'kelompok_id' => null,
                ], JSON_UNESCAPED_UNICODE),
                'Seeder akun ketua KMM desa',
                null,
                null,
                $now,
            ]);

            if ($ownTransaction) {
                $pdo->commit();
            }

            $this->getOutput()->writeln('<info>Akun Ketua KMM Desa berhasil dibuat.</info>');
            $this->getOutput()->writeln('Token QR mentah (hanya ditampilkan sekali, simpan baik-baik):');
            $this->getOutput()->writeln($rawToken);
            if ($tokenDariEnv) {
                $this->getOutput()->writeln('Token berasal dari KETUA_QR_TOKEN di .env.');
            } else {
                $this->getOutput()->writeln('Token digenerate acak 32 byte.');
            }
            $this->getOutput()->writeln('<comment>Hapus/ganti nilai sensitif di .env setelah seeding dan ubah PIN lewat aplikasi.</comment>');
        } catch (Throwable $exception) {
            if ($ownTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function env(string $key): ?string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        if ($value === false || $value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }

    private function ensureSetting(PDO $pdo, string $key, string $value, string $now): void
    {
        $exists = $pdo->prepare('SELECT 1 FROM settings WHERE kunci = ? LIMIT 1');
        $exists->execute([$key]);

        if ($exists->fetchColumn() !== false) {
            return;
        }

        $insert = $pdo->prepare(
            'INSERT INTO settings (kunci, nilai, updated_by, updated_at) VALUES (?, ?, NULL, ?)'
        );
        $insert->execute([$key, $value, $now]);
    }
}
