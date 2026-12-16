<?php

declare(strict_types=1);

/** @var array<string, mixed> $principal */
/** @var string $moduleTitle */
/** @var array<string, mixed> $module */
/** @var string $roleLabel */
/** @var string $scopeLabel */
/** @var bool $isPembina */
$isPeserta = (($principal['type'] ?? '') === 'peserta');
$home = $isPeserta ? '/beranda' : '/dashboard';
$group = (string) ($module['group'] ?? '');
$phase = (int) ($module['phase'] ?? 0);
$icon = (string) ($module['icon'] ?? 'file-text');
$description = (string) ($module['description'] ?? 'Modul ini akan tersedia pada fase berikutnya.');
$items = is_array($module['items'] ?? null) ? $module['items'] : [];
?>
<div class="space-y-6">
    <nav class="flex flex-wrap items-center gap-2 text-sm text-[var(--color-muted-foreground)]" aria-label="Breadcrumb">
        <a href="<?= e($home) ?>" class="font-medium text-primary hover:underline"><?= $isPeserta ? 'Beranda' : 'Dashboard' ?></a>
        <?php if ($group !== ''): ?>
            <span aria-hidden="true">/</span>
            <span><?= e($group) ?></span>
        <?php endif; ?>
        <span aria-hidden="true">/</span>
        <span class="font-semibold text-foreground"><?= e($moduleTitle) ?></span>
    </nav>

    <section class="brand-surface relative overflow-hidden rounded-2xl p-6 shadow-sm md:p-8">
        <div class="brand-pattern pointer-events-none absolute inset-0 opacity-50" aria-hidden="true"></div>
        <div class="relative flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
            <div class="flex items-start gap-4">
                <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-white/15 text-white ring-1 ring-white/25">
                    <?= icon_svg($icon, 'h-7 w-7') ?>
                </span>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <?php if ($group !== ''): ?>
                            <span class="brand-chip"><?= e($group) ?></span>
                        <?php endif; ?>
                        <?php if ($phase > 0): ?>
                            <span class="brand-chip">Fase <?= e((string) $phase) ?></span>
                        <?php endif; ?>
                    </div>
                    <h1 class="mt-2 font-heading text-2xl font-bold text-white md:text-3xl"><?= e($moduleTitle) ?></h1>
                    <p class="mt-2 max-w-2xl text-base text-white/80"><?= e($description) ?></p>
                </div>
            </div>
        </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
        <section class="card" aria-labelledby="plan-title">
            <p class="eyebrow">Rencana modul</p>
            <h2 id="plan-title" class="mt-1 font-heading text-xl font-bold">Yang akan tersedia</h2>
            <p class="mt-2 text-sm text-[var(--color-muted-foreground)]">
                Halaman ini masih berupa penanda fase. Fitur di bawah akan dibangun pada Fase <?= e((string) max(1, $phase)) ?>.
            </p>
            <?php if ($items !== []): ?>
                <ul class="mt-5 space-y-3">
                    <?php foreach ($items as $item): ?>
                        <li class="flex items-start gap-3 rounded-xl bg-muted px-4 py-3 text-sm">
                            <span class="mt-0.5 text-primary"><?= icon_svg('check-circle', 'h-5 w-5') ?></span>
                            <span><?= e((string) $item) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <div class="space-y-6">
            <section class="card" aria-labelledby="access-title">
                <p class="eyebrow">Kontrol akses</p>
                <h2 id="access-title" class="mt-1 font-heading text-xl font-bold">Akses Anda</h2>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex items-start justify-between gap-3 border-b border-border pb-3">
                        <dt class="text-[var(--color-muted-foreground)]">Peran</dt>
                        <dd class="text-right font-semibold"><?= e($roleLabel) ?></dd>
                    </div>
                    <div class="flex items-start justify-between gap-3 border-b border-border pb-3">
                        <dt class="text-[var(--color-muted-foreground)]">Cakupan</dt>
                        <dd class="text-right font-semibold"><?= e($scopeLabel) ?></dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-[var(--color-muted-foreground)]">Hak tulis</dt>
                        <dd class="text-right font-semibold"><?= $isPembina ? 'Tidak ada (baca saja)' : 'Sesuai matriks peran' ?></dd>
                    </div>
                </dl>
                <div class="callout mt-4">
                    <?= icon_svg('shield-check', 'mt-0.5 h-5 w-5 shrink-0') ?>
                    <span>Hak akses diperiksa di server untuk setiap permintaan, bukan hanya disembunyikan dari menu.</span>
                </div>
            </section>

            <a href="<?= e($home) ?>" class="btn-secondary w-full">
                <?= icon_svg('arrow-right', 'h-4 w-4 rotate-180') ?>
                Kembali ke <?= $isPeserta ? 'Beranda' : 'Dashboard' ?>
            </a>
        </div>
    </div>
</div>
