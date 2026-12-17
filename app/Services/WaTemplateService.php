<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\Setting;
use App\Models\WaOutbox;
use App\Models\WaTemplate;
use DateTimeImmutable;
use DateTimeZone;

final class WaTemplateService
{
    public const MAX_PANJANG_ISI = 1000;

    /**
     * Memastikan 8 baris template bawaan tersedia tanpa menimpa perubahan yang sudah ada.
     */
    public function ensureDefaults(): void
    {
        $nowStr = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');
        $pdo = Database::pdo();

        $check = $pdo->prepare('SELECT id FROM wa_template WHERE jenis = ? LIMIT 1');
        $insert = $pdo->prepare(
            'INSERT INTO wa_template (jenis, nama, deskripsi, penerima, isi, aktif, hari_sebelum, updated_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?, ?)'
        );

        foreach (WaTemplateDefaults::all() as $jenis => $def) {
            $check->execute([$jenis]);
            if ($check->fetchColumn() !== false) {
                continue;
            }

            $insert->execute([
                $jenis,
                $def['nama'],
                $def['deskripsi'],
                implode(',', $def['penerima']),
                $def['isi'],
                $def['aktif'],
                $def['hari_sebelum'],
                $nowStr,
                $nowStr,
            ]);
        }
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $principal
     */
    public function update(string $jenis, array $input, array $principal, Request $request): void
    {
        $def = WaTemplateDefaults::get($jenis);
        if ($def === null) {
            throw ValidasiException::satu('Jenis template tidak dikenal.');
        }

        $lama = WaTemplate::findByJenis($jenis);
        if ($lama === null) {
            throw ValidasiException::satu('Template tidak ditemukan.');
        }

        $isi = trim((string) ($input['isi'] ?? ''));
        if ($isi === '') {
            throw ValidasiException::satu('Isi template wajib diisi.', 'isi');
        }
        if (mb_strlen($isi) > self::MAX_PANJANG_ISI) {
            throw ValidasiException::satu('Isi template maksimal 1.000 karakter.', 'isi');
        }

        $this->validasiPlaceholder($jenis, $isi);

        $penerimaRaw = $input['penerima'] ?? [];
        if (!is_array($penerimaRaw)) {
            $penerimaRaw = [$penerimaRaw];
        }
        $penerima = array_values(array_intersect(['peserta', 'ayah', 'ibu'], array_map('strval', $penerimaRaw)));
        if ($penerima === []) {
            throw ValidasiException::satu('Pilih minimal satu penerima.', 'penerima');
        }

        $aktif = ((string) ($input['aktif'] ?? '0')) === '1' ? 1 : 0;

        $hariSebelum = null;
        if (WaTemplateDefaults::isReminder($jenis)) {
            $hariRaw = trim((string) ($input['hari_sebelum'] ?? '1'));
            if (!ctype_digit($hariRaw)) {
                throw ValidasiException::satu('Nilai H-n harus berupa angka bulat 0–30.', 'hari_sebelum');
            }
            $hariSebelum = (int) $hariRaw;
            if ($hariSebelum < 0 || $hariSebelum > 30) {
                throw ValidasiException::satu('Nilai H-n harus antara 0 sampai 30 hari.', 'hari_sebelum');
            }
        }

        $actorId = (int) $principal['id'];
        $nowStr = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');

        Database::transaction(function () use ($jenis, $isi, $penerima, $aktif, $hariSebelum, $actorId, $nowStr, $lama, $request): void {
            WaTemplate::updateByJenis($jenis, $isi, $penerima, $aktif, $hariSebelum, $actorId, $nowStr);

            AuditLog::catat(
                'user',
                $actorId,
                'wa',
                'wa_template.update',
                'wa_template',
                (int) $lama['id'],
                [
                    'isi' => $lama['isi'],
                    'penerima' => $lama['penerima'],
                    'aktif' => (int) $lama['aktif'],
                    'hari_sebelum' => $lama['hari_sebelum'],
                ],
                [
                    'isi' => $isi,
                    'penerima' => implode(',', $penerima),
                    'aktif' => $aktif,
                    'hari_sebelum' => $hariSebelum,
                ],
                'Ubah template WhatsApp ' . $jenis,
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /**
     * @param array<string, mixed> $principal
     */
    public function resetDefault(string $jenis, array $principal, Request $request): void
    {
        $def = WaTemplateDefaults::get($jenis);
        if ($def === null) {
            throw ValidasiException::satu('Jenis template tidak dikenal.');
        }

        $lama = WaTemplate::findByJenis($jenis);
        if ($lama === null) {
            throw ValidasiException::satu('Template tidak ditemukan.');
        }

        $actorId = (int) $principal['id'];
        $nowStr = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');

        Database::transaction(function () use ($jenis, $def, $actorId, $nowStr, $lama, $request): void {
            WaTemplate::updateByJenis(
                $jenis,
                $def['isi'],
                $def['penerima'],
                $def['aktif'],
                $def['hari_sebelum'],
                $actorId,
                $nowStr
            );

            AuditLog::catat(
                'user',
                $actorId,
                'wa',
                'wa_template.reset',
                'wa_template',
                (int) $lama['id'],
                ['isi' => $lama['isi'], 'penerima' => $lama['penerima'], 'aktif' => (int) $lama['aktif']],
                ['isi' => $def['isi'], 'penerima' => implode(',', $def['penerima']), 'aktif' => $def['aktif']],
                'Reset template WhatsApp ' . $jenis . ' ke bawaan',
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /**
     * @param array<string, mixed> $principal
     */
    public function simpanPengaturan(bool $aktif, array $principal, Request $request): void
    {
        $actorId = (int) $principal['id'];
        $nilaiBaru = $aktif ? '1' : '0';
        $nilaiLama = Setting::get('wa_aktif', '0');

        Database::transaction(function () use ($nilaiLama, $nilaiBaru, $actorId, $request): void {
            Setting::simpan('wa_aktif', $nilaiBaru, $actorId);

            AuditLog::catat(
                'user',
                $actorId,
                'wa',
                'wa_pengaturan.update',
                'settings',
                null,
                ['wa_aktif' => $nilaiLama],
                ['wa_aktif' => $nilaiBaru],
                'Ubah status global notifikasi WhatsApp menjadi ' . ($nilaiBaru === '1' ? 'aktif' : 'nonaktif'),
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    /**
     * @param array<string, mixed> $principal
     */
    public function kirimUlang(int $outboxId, array $principal, Request $request): void
    {
        $row = WaOutbox::findById($outboxId);
        if ($row === null || (string) $row['status'] !== 'gagal') {
            throw ValidasiException::satu('Hanya pesan berstatus gagal yang dapat dikirim ulang.');
        }

        $actorId = (int) $principal['id'];
        $nowStr = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');

        Database::transaction(function () use ($outboxId, $row, $actorId, $nowStr, $request): void {
            $ok = WaOutbox::requeueFailed($outboxId, $nowStr);
            if (!$ok) {
                throw ValidasiException::satu('Pesan gagal tidak dapat dijadwalkan ulang.');
            }

            AuditLog::catat(
                'user',
                $actorId,
                'wa',
                'wa_outbox.requeue',
                'wa_outbox',
                $outboxId,
                ['status' => $row['status'], 'percobaan' => (int) $row['percobaan']],
                ['status' => 'antri', 'percobaan' => 0],
                'Jadwalkan ulang pengiriman WhatsApp #' . $outboxId,
                $request->ip(),
                $request->userAgent()
            );
        });
    }

    private function validasiPlaceholder(string $jenis, string $isi): void
    {
        $allowed = WaTemplateDefaults::placeholders($jenis);
        preg_match_all('/\{([a-zA-Z0-9_]+)\}/', $isi, $matches);
        $found = array_unique($matches[1] ?? []);

        $invalid = array_diff($found, $allowed);
        if ($invalid !== []) {
            $daftar = implode(', ', array_map(static fn (string $k): string => '{' . $k . '}', $invalid));
            throw ValidasiException::satu('Placeholder tidak sah untuk jenis ini: ' . $daftar, 'isi');
        }
    }
}
