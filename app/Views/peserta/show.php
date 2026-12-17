<?php

declare(strict_types=1);

/** @var array<string, mixed> $row */
/** @var bool $bisaUbah */
/** @var bool $bisaQr */
/** @var array<string, mixed>|null $permohonan */

$aktif = (int) ($row['aktif'] ?? 0) === 1;
$nomor = static fn (mixed $nilai): string => $nilai !== null && (string) $nilai !== '' ? (string) $nilai : '-';
$tanggal = static function (mixed $nilai): string {
    if ($nilai === null || (string) $nilai === '') {
        return '-';
    }
    $ts = strtotime((string) $nilai);

    return $ts !== false ? date('d-m-Y', $ts) : (string) $nilai;
};
?>
<div class="space-y-6">
    <nav class="text-sm text-[var(--color-muted-foreground)]" aria-label="Remah roti">
        <a href="/peserta" class="hover:text-primary">Muda-Mudi</a>
        <span aria-hidden="true"> / </span>
        <span class="font-semibold text-foreground"><?= e((string) $row['nama']) ?></span>
    </nav>

    <section class="card">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-start">
            <img src="/muda-mudi/<?= e((string) $row['id']) ?>/foto" alt="Foto <?= e((string) $row['nama']) ?>"
                 class="h-56 w-[168px] shrink-0 self-center rounded-xl border border-border object-cover sm:self-start"
                 width="168" height="224">

            <div class="min-w-0 flex-1">
                <p class="eyebrow">Detail muda-mudi</p>
                <h2 class="mt-0.5 break-words font-heading text-2xl font-bold"><?= e((string) $row['nama']) ?></h2>
                <div class="mt-3 flex flex-wrap gap-2">
                    <span class="badge"><?= e((string) ($row['kelompok_nama'] ?? '-')) ?></span>
                    <span class="badge"><?= e((string) ($row['usia'] ?? '-')) ?> tahun</span>
                    <span class="badge"><?= e((string) ($row['kategori_usia'] ?? 'Belum berkategori')) ?></span>
                    <span class="badge <?= $aktif ? 'text-primary' : '' ?>">
                        <span class="status-dot mr-1.5 <?= $aktif ? '' : 'bg-[var(--color-muted-foreground)]' ?>"></span>
                        <?= $aktif ? 'Aktif' : 'Nonaktif' ?>
                    </span>
                </div>

                <div class="mt-5 flex flex-wrap gap-2">
                    <?php if ($bisaUbah): ?>
                        <a href="/muda-mudi/<?= e((string) $row['id']) ?>/ubah" class="btn-primary">
                            <?= icon_svg('user-cog', 'h-4 w-4') ?>
                            Ubah Data
                        </a>
                    <?php endif; ?>
                    <?php if ($bisaQr): ?>
                        <a href="/muda-mudi/<?= e((string) $row['id']) ?>/qr" class="btn-secondary">
                            <?= icon_svg('qr-code', 'h-4 w-4') ?>
                            Kelola QR
                        </a>
                    <?php endif; ?>
                </div>

                <?php if ($permohonan !== null): ?>
                    <div class="callout-warning mt-4">
                        <?= icon_svg('camera', 'mt-0.5 h-5 w-5 shrink-0') ?>
                        <span>
                            Ada permohonan pergantian foto yang menunggu sejak <?= e($tanggal($permohonan['created_at'] ?? null)) ?>.
                            <a href="/foto" class="font-semibold text-primary hover:underline">Buka permohonan</a>.
                        </span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card">
            <h3 class="font-heading text-base font-semibold">Identitas</h3>
            <dl class="mt-4 divide-y divide-border text-sm">
                <div class="flex items-start justify-between gap-4 py-3">
                    <dt class="text-[var(--color-muted-foreground)]">Tempat, tanggal lahir</dt>
                    <dd class="text-right font-semibold"><?= e((string) ($row['tempat_lahir'] ?? '-')) ?>, <?= e($tanggal($row['tanggal_lahir'] ?? null)) ?></dd>
                </div>
                <div class="flex items-start justify-between gap-4 py-3">
                    <dt class="text-[var(--color-muted-foreground)]">Jenis kelamin</dt>
                    <dd class="text-right font-semibold"><?= ($row['jenis_kelamin'] ?? '') === 'L' ? 'Laki-laki' : 'Perempuan' ?></dd>
                </div>
                <div class="flex items-start justify-between gap-4 py-3">
                    <dt class="text-[var(--color-muted-foreground)]">Domisili</dt>
                    <dd class="text-right font-semibold"><?= e((string) ($row['domisili'] ?? '-')) ?></dd>
                </div>
                <div class="flex items-start justify-between gap-4 py-3">
                    <dt class="text-[var(--color-muted-foreground)]">WhatsApp muda-mudi</dt>
                    <dd class="text-right font-semibold"><?= e($nomor($row['no_wa'] ?? null)) ?></dd>
                </div>
            </dl>
        </section>

        <section class="card">
            <h3 class="font-heading text-base font-semibold">Data orang tua</h3>
            <dl class="mt-4 divide-y divide-border text-sm">
                <div class="flex items-start justify-between gap-4 py-3">
                    <dt class="text-[var(--color-muted-foreground)]">Nama ayah</dt>
                    <dd class="text-right font-semibold"><?= e($nomor($row['nama_ayah'] ?? null)) ?></dd>
                </div>
                <div class="flex items-start justify-between gap-4 py-3">
                    <dt class="text-[var(--color-muted-foreground)]">WhatsApp ayah</dt>
                    <dd class="text-right font-semibold"><?= e($nomor($row['no_wa_ayah'] ?? null)) ?></dd>
                </div>
                <div class="flex items-start justify-between gap-4 py-3">
                    <dt class="text-[var(--color-muted-foreground)]">Nama ibu</dt>
                    <dd class="text-right font-semibold"><?= e($nomor($row['nama_ibu'] ?? null)) ?></dd>
                </div>
                <div class="flex items-start justify-between gap-4 py-3">
                    <dt class="text-[var(--color-muted-foreground)]">WhatsApp ibu</dt>
                    <dd class="text-right font-semibold"><?= e($nomor($row['no_wa_ibu'] ?? null)) ?></dd>
                </div>
            </dl>
            <p class="mt-3 text-xs text-[var(--color-muted-foreground)]">Kontak orang tua hanya ditampilkan di halaman detail untuk pengurus berwenang.</p>
        </section>
    </div>

    <section class="card">
        <h3 class="font-heading text-base font-semibold">Catatan sistem</h3>
        <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-[var(--color-muted-foreground)]">QR versi</dt>
                <dd class="font-semibold"><?= e((string) ($row['qr_version'] ?? 1)) ?></dd>
            </div>
            <div>
                <dt class="text-[var(--color-muted-foreground)]">Dicatat oleh</dt>
                <dd class="font-semibold"><?= e((string) ($row['pencatat_nama'] ?? '-')) ?></dd>
            </div>
            <div>
                <dt class="text-[var(--color-muted-foreground)]">Dibuat</dt>
                <dd class="font-semibold"><?= e($tanggal($row['created_at'] ?? null)) ?></dd>
            </div>
            <div>
                <dt class="text-[var(--color-muted-foreground)]">Diperbarui</dt>
                <dd class="font-semibold"><?= e($tanggal($row['updated_at'] ?? null)) ?></dd>
            </div>
        </dl>

        <?php if ($bisaUbah): ?>
            <form method="post" action="/muda-mudi/<?= e((string) $row['id']) ?>/aktif" class="mt-5 border-t border-border pt-5"
                  data-confirm="1"
                  data-confirm-title="<?= $aktif ? 'Nonaktifkan peserta?' : 'Aktifkan peserta?' ?>"
                  data-confirm-text="<?= $aktif ? 'Peserta nonaktif tidak bisa login, dipresensi, atau menerima event baru. Data tetap tersimpan.' : 'Peserta akan aktif kembali dan bisa login serta dipresensi.' ?>"
                  data-confirm-button="<?= $aktif ? 'Ya, nonaktifkan' : 'Ya, aktifkan' ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="aktif" value="<?= $aktif ? '0' : '1' ?>">
                <button type="submit" class="<?= $aktif ? 'btn-danger' : 'btn-secondary' ?>">
                    <?= $aktif ? 'Nonaktifkan Peserta' : 'Aktifkan Peserta' ?>
                </button>
            </form>
        <?php endif; ?>
    </section>

    <?php
    $rekap = $rekapPresensi['ringkas'] ?? ['hadir' => 0, 'terlambat' => 0, 'izin' => 0, 'alpa' => 0, 'total' => 0];
    $riwayatPresensi = $rekapPresensi['riwayat'] ?? [];
    ?>
    <section class="card space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="font-heading text-base font-semibold">Rekap presensi</h3>
            <span class="text-xs text-[var(--color-muted-foreground)]"><?= e((string) $rekap['total']) ?> catatan</span>
        </div>
        <div class="grid grid-cols-4 gap-3 text-center text-sm">
            <div class="rounded-lg bg-muted/60 p-2.5">
                <p class="text-xs text-[var(--color-muted-foreground)]">Hadir</p>
                <p class="font-heading text-lg font-bold text-emerald-600"><?= e((string) $rekap['hadir']) ?></p>
            </div>
            <div class="rounded-lg bg-muted/60 p-2.5">
                <p class="text-xs text-[var(--color-muted-foreground)]">Terlambat</p>
                <p class="font-heading text-lg font-bold text-amber-600"><?= e((string) $rekap['terlambat']) ?></p>
            </div>
            <div class="rounded-lg bg-muted/60 p-2.5">
                <p class="text-xs text-[var(--color-muted-foreground)]">Izin</p>
                <p class="font-heading text-lg font-bold text-sky-600"><?= e((string) $rekap['izin']) ?></p>
            </div>
            <div class="rounded-lg bg-muted/60 p-2.5">
                <p class="text-xs text-[var(--color-muted-foreground)]">Alpa</p>
                <p class="font-heading text-lg font-bold text-rose-600"><?= e((string) $rekap['alpa']) ?></p>
            </div>
        </div>
        <?php if ($riwayatPresensi !== []): ?>
            <div class="divide-y divide-border text-sm">
                <?php foreach (array_slice($riwayatPresensi, 0, 10) as $pr): ?>
                    <div class="flex items-center justify-between py-2">
                        <div>
                            <p class="font-medium"><?= e((string) $pr['event_judul']) ?></p>
                            <p class="text-xs text-[var(--color-muted-foreground)]">
                                <?= e((string) $pr['sesi_nama']) ?> · <?= e(date('d M Y H:i', strtotime((string) $pr['sesi_mulai_at']))) ?>
                            </p>
                        </div>
                        <span class="badge-muted uppercase"><?= e((string) $pr['status']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
