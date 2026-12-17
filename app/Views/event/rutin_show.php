<?php

declare(strict_types=1);

/** @var array<string, mixed> $event */
/** @var array<int, array{id: int, nama: string}> $kelompokList */
/** @var bool $terkunci */
/** @var bool $bisaUbah */
/** @var bool $bisaPresensi */

$id = (int) $event['id'];
$status = (string) ($event['status'] ?? 'draft');
?>
<div class="mx-auto max-w-3xl space-y-6">
    <section class="card">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="flex items-start gap-4">
                <span class="icon-tile"><?= icon_svg('calendar') ?></span>
                <div>
                    <p class="eyebrow">Pengajian rutin</p>
                    <h2 class="mt-0.5 font-heading text-xl font-bold"><?= e((string) $event['judul']) ?></h2>
                    <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                        <?php if ($status === 'terbuka'): ?>
                            <span class="badge-success">Terbuka</span>
                        <?php elseif ($status === 'ditutup'): ?>
                            <span class="badge-muted">Ditutup</span>
                        <?php else: ?>
                            <span class="badge-warning">Draft</span>
                        <?php endif; ?>

                        <?php if (($event['target'] ?? 'semua') === 'semua'): ?>
                            <span class="badge-info">Semua kelompok</span>
                        <?php else: ?>
                            <span class="badge-info"><?= e((string) count($kelompokList)) ?> kelompok tertentu</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="/event/rutin" class="btn-secondary">Kembali</a>
                <?php if ($bisaPresensi && $status !== 'draft'): ?>
                    <a href="/presensi/rekap?event_id=<?= e((string) $id) ?>" class="btn-secondary">Rekap Presensi</a>
                <?php endif; ?>
                <?php if ($bisaUbah && !$terkunci): ?>
                    <a href="/event/rutin/<?= e((string) $id) ?>/ubah" class="btn-secondary">Ubah</a>
                <?php endif; ?>
                <?php if ($bisaUbah && $status === 'draft'): ?>
                    <form method="post" action="/event/rutin/<?= e((string) $id) ?>/status"
                          data-confirm="1"
                          data-confirm-title="Buka jadwal pengajian?"
                          data-confirm-text="Jadwal akan tampil di muda-mudi dan dapat dipresensi."
                          data-confirm-button="Ya, buka">
                        <?= csrf_field() ?>
                        <input type="hidden" name="status" value="terbuka">
                        <button type="submit" class="btn-primary">Buka Jadwal</button>
                    </form>
                <?php elseif ($bisaUbah && $status === 'terbuka'): ?>
                    <form method="post" action="/event/rutin/<?= e((string) $id) ?>/status"
                          data-confirm="1"
                          data-confirm-title="Tutup jadwal pengajian?"
                          data-confirm-text="Jadwal yang ditutup tidak lagi menerima presensi atau izin baru."
                          data-confirm-button="Ya, tutup">
                        <?= csrf_field() ?>
                        <input type="hidden" name="status" value="ditutup">
                        <button type="submit" class="btn-danger">Tutup Jadwal</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <?php if ($terkunci && $bisaUbah): ?>
        <div class="callout">
            <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
            <span>Jadwal sudah memiliki data presensi atau izin. Pengeditan waktu dan target dikunci; Anda hanya dapat menutup status event.</span>
        </div>
    <?php endif; ?>

    <section class="card space-y-4">
        <h3 class="font-heading text-base font-semibold">Detail jadwal &amp; sesi</h3>
        <dl class="grid gap-4 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-[var(--color-muted-foreground)]">Waktu mulai</dt>
                <dd class="mt-0.5 font-semibold"><?= e(date('d M Y H:i', strtotime((string) $event['mulai_at']))) ?> WIB</dd>
            </div>
            <div>
                <dt class="text-[var(--color-muted-foreground)]">Waktu selesai</dt>
                <dd class="mt-0.5 font-semibold"><?= e(date('d M Y H:i', strtotime((string) $event['selesai_at']))) ?> WIB</dd>
            </div>
            <div>
                <dt class="text-[var(--color-muted-foreground)]">Lokasi</dt>
                <dd class="mt-0.5 font-semibold"><?= e((string) ($event['lokasi'] ?: '-')) ?></dd>
            </div>
            <div>
                <dt class="text-[var(--color-muted-foreground)]">Dibuat oleh</dt>
                <dd class="mt-0.5 font-semibold"><?= e((string) ($event['created_by_nama'] ?: '-')) ?></dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-[var(--color-muted-foreground)]">Target kelompok</dt>
                <dd class="mt-1">
                    <?php if (($event['target'] ?? 'semua') === 'semua'): ?>
                        Semua kelompok aktif
                    <?php else: ?>
                        <div class="flex flex-wrap gap-1.5">
                            <?php foreach ($kelompokList as $kel): ?>
                                <span class="badge-muted"><?= e($kel['nama']) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </dd>
            </div>
            <?php if (!empty($event['deskripsi'])): ?>
                <div class="sm:col-span-2">
                    <dt class="text-[var(--color-muted-foreground)]">Deskripsi</dt>
                    <dd class="mt-0.5 whitespace-pre-line"><?= e((string) $event['deskripsi']) ?></dd>
                </div>
            <?php endif; ?>
            <div class="sm:col-span-2 border-t border-border pt-3 text-xs text-[var(--color-muted-foreground)]">
                Sesi presensi: <strong>Sesi 1</strong> (ID #<?= e((string) ($event['sesi_id'] ?? '-')) ?>)
                <?php if (!empty($event['alpa_diproses_at'])): ?>
                    · Alpa otomatis diproses pada <?= e(date('d M Y H:i', strtotime((string) $event['alpa_diproses_at']))) ?>
                <?php endif; ?>
            </div>
        </dl>
    </section>

    <?php if ($bisaPresensi && $status !== 'draft' && isset($rekap)): ?>
        <section class="card space-y-3">
            <div class="flex items-center justify-between">
                <h3 class="font-heading text-base font-semibold">Ringkasan presensi</h3>
                <a href="/presensi/rekap?event_id=<?= e((string) $id) ?>" class="text-sm font-semibold text-primary hover:underline">Lihat detail rekap</a>
            </div>
            <div class="grid grid-cols-4 gap-3 text-center text-sm">
                <div class="rounded-lg bg-muted/60 p-2.5">
                    <p class="text-xs text-[var(--color-muted-foreground)]">Hadir</p>
                    <p class="font-heading text-lg font-bold text-emerald-600"><?= e((string) ($rekap['hadir'] ?? 0)) ?></p>
                </div>
                <div class="rounded-lg bg-muted/60 p-2.5">
                    <p class="text-xs text-[var(--color-muted-foreground)]">Terlambat</p>
                    <p class="font-heading text-lg font-bold text-amber-600"><?= e((string) ($rekap['terlambat'] ?? 0)) ?></p>
                </div>
                <div class="rounded-lg bg-muted/60 p-2.5">
                    <p class="text-xs text-[var(--color-muted-foreground)]">Izin</p>
                    <p class="font-heading text-lg font-bold text-sky-600"><?= e((string) ($rekap['izin'] ?? 0)) ?></p>
                </div>
                <div class="rounded-lg bg-muted/60 p-2.5">
                    <p class="text-xs text-[var(--color-muted-foreground)]">Alpa</p>
                    <p class="font-heading text-lg font-bold text-rose-600"><?= e((string) ($rekap['alpa'] ?? 0)) ?></p>
                </div>
            </div>
        </section>
    <?php endif; ?>
</div>
