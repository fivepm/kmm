<?php

declare(strict_types=1);

/** @var array<string, mixed> $principal */
/** @var array<int, array{route: string, label: string, icon: string, desc: string}> $quickLinks */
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

    <section class="card" aria-labelledby="schedule-title">
        <div class="flex items-start gap-4">
            <span class="icon-tile"><?= icon_svg('calendar') ?></span>
            <div class="min-w-0 flex-1">
                <h2 id="schedule-title" class="font-heading text-base font-semibold">Kegiatan mendatang</h2>
                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                    Jadwal pengajian dan event yang ditujukan untuk Anda akan tampil di sini pada Fase 3.
                </p>
            </div>
        </div>
    </section>
</div>
