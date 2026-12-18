<?php

declare(strict_types=1);

/** @var array<string, mixed> $principal */
/** @var string $scopeLabel */
/** @var string $roleLabel */
/** @var bool $isPembina */
/** @var array<int, array{label: string, route: string, icon: string, description: string, phase: int}> $quickLinks */
/** @var array<int, array{label: string, value: int, icon: string, active: bool}> $stats */
$nama = (string) ($principal['nama'] ?? '');
$bulan = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];
$tanggal = date('j') . ' ' . ($bulan[(int) date('n')] ?? '') . ' ' . date('Y');
$checklist = [
    'Login QR + PIN dengan kunci percobaan',
    'Hak akses server per peran dan cakupan',
    'Sesi aman, CSRF, dan audit log aktivitas',
    'Sidebar desktop dan navbar bawah peserta',
];
?>
<div class="space-y-6" data-stagger>
    <section class="brand-surface relative overflow-hidden rounded-2xl p-6 md:p-8">
        <div class="relative flex flex-col gap-6 md:flex-row md:items-center md:justify-between">
            <div class="min-w-0">
                <p class="text-sm font-medium text-accent"><?= e($tanggal) ?></p>
                <p class="mt-2 text-base text-muted-foreground">Assalamu'alaikum,</p>
                <h2 class="mt-0.5 break-words font-heading text-2xl font-bold text-foreground md:text-3xl"><?= e($nama) ?></h2>
                <div class="mt-4 flex flex-wrap gap-2">
                    <span class="brand-chip"><?= icon_svg('user', 'h-3.5 w-3.5 text-accent') ?><?= e($roleLabel) ?></span>
                    <span class="brand-chip"><?= icon_svg('layers', 'h-3.5 w-3.5 text-accent') ?><?= e($scopeLabel) ?></span>
                    <?php if ($isPembina): ?>
                        <span class="brand-chip"><?= icon_svg('lock', 'h-3.5 w-3.5 text-accent') ?>Mode baca saja</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="flex shrink-0 items-center gap-3 self-start md:self-auto">
                <span class="flex h-16 w-16 items-center justify-center rounded-2xl bg-accent font-heading text-xl font-bold text-on-accent md:h-20 md:w-20 md:text-2xl" aria-hidden="true"><?= e(inisial($nama)) ?></span>
            </div>
        </div>
    </section>

    <?php if ($isPembina): ?>
        <div class="callout-warning">
            <?= icon_svg('lock', 'mt-0.5 h-5 w-5 shrink-0 text-accent') ?>
            <div>
                <p class="font-semibold">Mode baca saja</p>
                <p class="mt-0.5 text-[var(--color-muted-foreground)]">Anda dapat melihat data operasional sesuai cakupan. Semua aksi tambah, ubah, dan hapus dinonaktifkan untuk peran pembina.</p>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($stats)): ?>
        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4" data-stagger aria-label="Ringkasan statistik">
            <?php foreach ($stats as $stat): ?>
                <div class="card flex items-center gap-3.5">
                    <span class="icon-tile"><?= icon_svg($stat['icon']) ?></span>
                    <div class="min-w-0">
                        <p class="flex items-center gap-1.5 text-xs font-semibold text-[var(--color-muted-foreground)]">
                            <?php if (!empty($stat['active'])): ?>
                                <span class="status-dot-pulse" aria-hidden="true"></span>
                            <?php endif; ?>
                            <span><?= e($stat['label']) ?></span>
                        </p>
                        <p class="mt-0.5 font-heading text-2xl font-bold text-foreground" data-count-up="<?= (int) $stat['value'] ?>">
                            <?= number_format((int) $stat['value'], 0, ',', '.') ?>
                        </p>
                    </div>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]" data-reveal>
        <section class="space-y-4" aria-labelledby="quick-links-title">
            <div class="flex items-end justify-between gap-3">
                <div>
                    <p class="eyebrow">Pintasan</p>
                    <h2 id="quick-links-title" class="mt-1 font-heading text-xl font-bold">Modul untuk peran Anda</h2>
                </div>
            </div>

            <?php if ($quickLinks === []): ?>
                <div class="card text-sm text-[var(--color-muted-foreground)]">Belum ada modul yang dapat diakses.</div>
            <?php else: ?>
                <div class="grid gap-4 sm:grid-cols-2">
                    <?php foreach ($quickLinks as $link): ?>
                        <a href="<?= e($link['route']) ?>" class="card-interactive group flex items-start gap-3">
                            <span class="icon-tile"><?= icon_svg($link['icon']) ?></span>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center justify-between gap-2">
                                    <span class="font-heading text-base font-semibold"><?= e($link['label']) ?></span>
                                    <?= icon_svg('chevron-right', 'h-4 w-4 shrink-0 text-[var(--color-muted-foreground)] transition-transform duration-200 group-hover:translate-x-0.5') ?>
                                </span>
                                <span class="mt-1 block text-sm text-[var(--color-muted-foreground)]"><?= e($link['description']) ?></span>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <div class="space-y-6">
            <section class="card space-y-3">
                <h2 class="font-heading text-lg font-semibold">Profil &amp; Passkey</h2>
                <p class="text-sm text-[var(--color-muted-foreground)]">Periksa informasi akun Anda atau siapkan passkey untuk masuk lebih cepat.</p>
                <div class="flex flex-wrap gap-2">
                    <a href="/profil" class="btn-secondary btn-magnetic"><?= icon_svg('user') ?>Buka Profil</a>
                    <a href="/passkey" class="btn-ghost"><?= icon_svg('fingerprint') ?>Passkey</a>
                </div>
            </section>
        </div>
    </div>
</div>
