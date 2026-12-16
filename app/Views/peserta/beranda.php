<?php

declare(strict_types=1);

/** @var array<string, mixed> $principal */
/** @var array<int, array{route: string, label: string, icon: string, desc: string}> $quickLinks */
/** @var array<int, array<string, mixed>> $eventMendatang */
$nama = (string) ($principal['nama'] ?? '');
$kelompok = (string) ($principal['kelompok_nama'] ?? '-');
?>
<div class="space-y-6">
    <section class="brand-surface relative overflow-hidden rounded-2xl p-6 shadow-sm">
        <div class="brand-pattern pointer-events-none absolute inset-0 opacity-50" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -right-10 -top-10 h-40 w-40 rounded-full bg-white/10 blur-2xl" aria-hidden="true"></div>
        <div class="relative flex items-start justify-between gap-4">
            <div class="min-w-0">
                <p class="text-sm text-white/75">Assalamu'alaikum,</p>
                <h1 class="mt-1 break-words font-heading text-2xl font-bold text-white"><?= e($nama) ?></h1>
                <div class="mt-3 flex flex-wrap gap-2">
                    <span class="brand-chip"><?= icon_svg('user', 'h-3.5 w-3.5') ?>Peserta</span>
                    <span class="brand-chip"><?= icon_svg('users', 'h-3.5 w-3.5') ?><?= e($kelompok) ?></span>
                </div>
            </div>
            <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-white/15 font-heading text-lg font-bold text-white ring-1 ring-white/25" aria-hidden="true"><?= e(inisial($nama)) ?></span>
        </div>
    </section>

    <section aria-labelledby="quick-links-title">
        <p class="eyebrow">Menu cepat</p>
        <h2 id="quick-links-title" class="mt-1 font-heading text-xl font-bold">Apa yang ingin Anda lakukan?</h2>
        <div class="mt-4 grid gap-3 sm:grid-cols-2">
            <?php foreach ($quickLinks as $link): ?>
                <a href="<?= e($link['route']) ?>" class="card-interactive group flex items-center gap-3">
                    <span class="icon-tile"><?= icon_svg($link['icon']) ?></span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-heading text-base font-semibold"><?= e($link['label']) ?></span>
                        <span class="mt-0.5 block text-sm text-[var(--color-muted-foreground)]"><?= e($link['desc']) ?></span>
                    </span>
                    <?= icon_svg('chevron-right', 'h-5 w-5 shrink-0 text-[var(--color-muted-foreground)] transition-transform duration-200 group-hover:translate-x-0.5') ?>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="card" aria-labelledby="qr-card-title">
        <div class="flex items-start gap-4">
            <span class="icon-tile"><?= icon_svg('qr-code') ?></span>
            <div class="min-w-0 flex-1">
                <h2 id="qr-card-title" class="font-heading text-base font-semibold">Kartu QR Pribadi</h2>
                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                    QR pribadi dipakai untuk masuk dan presensi. Jangan bagikan QR Anda kepada orang lain.
                </p>
                <a href="/profil" class="btn-secondary mt-4"><?= icon_svg('qr-code') ?>Buka Profil/QR</a>
            </div>
        </div>
    </section>

    <section class="card space-y-3" aria-labelledby="schedule-title">
        <div class="flex items-center justify-between">
            <h2 id="schedule-title" class="font-heading text-base font-semibold">Kegiatan mendatang</h2>
            <a href="/event" class="text-sm font-semibold text-primary hover:underline">Lihat semua</a>
        </div>
        <?php if (empty($eventMendatang)): ?>
            <p class="text-sm text-[var(--color-muted-foreground)]">
                Belum ada jadwal pengajian mendatang yang dibuka untuk kelompok Anda.
            </p>
        <?php else: ?>
            <div class="divide-y divide-border">
                <?php foreach ($eventMendatang as $ev): ?>
                    <div class="flex items-start justify-between gap-3 py-2.5 text-sm">
                        <div>
                            <p class="font-semibold"><?= e((string) $ev['judul']) ?></p>
                            <p class="text-xs text-[var(--color-muted-foreground)]">
                                <?= e(date('d M Y H:i', strtotime((string) $ev['mulai_at']))) ?> WIB
                                <?php if (!empty($ev['lokasi'])): ?>
                                    · <?= e((string) $ev['lokasi']) ?>
                                <?php endif; ?>
                            </p>
                        </div>
                        <?php if (!empty($ev['presensi_status'])): ?>
                            <span class="badge-info uppercase"><?= e((string) $ev['presensi_status']) ?></span>
                        <?php elseif (!empty($ev['izin_status'])): ?>
                            <span class="badge-warning uppercase">Izin: <?= e((string) $ev['izin_status']) ?></span>
                        <?php else: ?>
                            <a href="/izin" class="btn-secondary px-2.5 py-1 text-xs">Izin</a>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
