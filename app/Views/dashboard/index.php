<?php

declare(strict_types=1);

/** @var array<string, mixed> $principal */
/** @var string $scopeLabel */
/** @var string $roleLabel */
/** @var bool $isPembina */
/** @var array<int, array{label: string, route: string, icon: string, description: string, phase: int}> $quickLinks */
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
<div class="space-y-6">
    <section class="brand-surface relative overflow-hidden rounded-2xl p-6 shadow-sm md:p-8">
        <div class="brand-pattern pointer-events-none absolute inset-0 opacity-50" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -right-16 -top-16 h-56 w-56 rounded-full bg-white/10 blur-3xl" aria-hidden="true"></div>
        <div class="relative flex flex-col gap-6 md:flex-row md:items-center md:justify-between">
            <div class="min-w-0">
                <p class="text-sm font-medium text-white/75"><?= e($tanggal) ?></p>
                <p class="mt-2 text-base text-white/80">Assalamu'alaikum,</p>
                <h1 class="mt-0.5 break-words font-heading text-2xl font-bold text-white md:text-3xl"><?= e($nama) ?></h1>
                <div class="mt-4 flex flex-wrap gap-2">
                    <span class="brand-chip"><?= icon_svg('user', 'h-3.5 w-3.5') ?><?= e($roleLabel) ?></span>
                    <span class="brand-chip"><?= icon_svg('layers', 'h-3.5 w-3.5') ?><?= e($scopeLabel) ?></span>
                    <?php if ($isPembina): ?>
                        <span class="brand-chip"><?= icon_svg('lock', 'h-3.5 w-3.5') ?>Mode baca saja</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="flex shrink-0 items-center gap-3 self-start md:self-auto">
                <span class="flex h-16 w-16 items-center justify-center rounded-2xl bg-white/15 font-heading text-xl font-bold text-white ring-1 ring-white/25 md:h-20 md:w-20 md:text-2xl" aria-hidden="true"><?= e(inisial($nama)) ?></span>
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

    <section class="grid gap-4 md:grid-cols-3" aria-label="Ringkasan akun">
        <div class="card flex items-center gap-4">
            <span class="icon-tile"><?= icon_svg('shield-check') ?></span>
            <div class="min-w-0">
                <p class="text-sm text-[var(--color-muted-foreground)]">Peran Anda</p>
                <p class="truncate font-heading text-base font-semibold"><?= e($roleLabel) ?></p>
            </div>
        </div>
        <div class="card flex items-center gap-4">
            <span class="icon-tile"><?= icon_svg('layers') ?></span>
            <div class="min-w-0">
                <p class="text-sm text-[var(--color-muted-foreground)]">Cakupan data</p>
                <p class="truncate font-heading text-base font-semibold"><?= e($scopeLabel) ?></p>
            </div>
        </div>
        <div class="card flex items-center gap-4">
            <span class="icon-tile"><?= icon_svg('key-round') ?></span>
            <div class="min-w-0">
                <p class="text-sm text-[var(--color-muted-foreground)]">Status sesi</p>
                <p class="flex items-center gap-2 truncate font-heading text-base font-semibold"><span class="status-dot"></span>Aktif &amp; terlindungi</p>
            </div>
        </div>
    </section>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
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
                                <?php if ($link['phase'] > 0): ?>
                                    <span class="badge mt-3">Fase <?= e((string) $link['phase']) ?></span>
                                <?php endif; ?>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <div class="space-y-6">
            <section class="card" aria-labelledby="readiness-title">
                <p class="eyebrow">Fase 1 — Fondasi</p>
                <h2 id="readiness-title" class="mt-1 font-heading text-xl font-bold">Siap digunakan</h2>
                <p class="mt-2 text-sm text-[var(--color-muted-foreground)]">Pondasi keamanan dan navigasi sudah aktif. Modul operasional menyusul pada fase berikutnya.</p>
                <ul class="mt-4 space-y-3">
                    <?php foreach ($checklist as $item): ?>
                        <li class="flex items-start gap-2.5 text-sm">
                            <span class="mt-0.5 text-primary"><?= icon_svg('check-circle', 'h-5 w-5') ?></span>
                            <span><?= e($item) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>

            <section class="card space-y-3">
                <h2 class="font-heading text-lg font-semibold">Profil &amp; Passkey</h2>
                <p class="text-sm text-[var(--color-muted-foreground)]">Periksa informasi akun Anda atau siapkan passkey untuk masuk lebih cepat.</p>
                <div class="flex flex-wrap gap-2">
                    <a href="/profil" class="btn-secondary"><?= icon_svg('user') ?>Buka Profil</a>
                    <a href="/passkey" class="btn-ghost"><?= icon_svg('fingerprint') ?>Passkey</a>
                </div>
            </section>
        </div>
    </div>
</div>
