<?php

declare(strict_types=1);

/** @var array<int, array<string, mixed>> $perangkatList */
/** @var string|null $currentSelector */
/** @var bool $isReadOnlyPembina */
/** @var string $csrfToken */
?>
<div class="space-y-6">
    <section class="card">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="flex items-start gap-4">
                <span class="icon-tile"><?= icon_svg('shield') ?></span>
                <div>
                    <p class="eyebrow">Keamanan Akun</p>
                    <h2 class="mt-0.5 font-heading text-2xl font-bold">Perangkat Saya</h2>
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                        Daftar perangkat yang menyimpan sesi masuk otomatis agar Anda tidak perlu memindai QR ulang saat membuka aplikasi.
                    </p>
                </div>
            </div>
            <a href="/profil" class="btn-secondary self-start">
                <?= icon_svg('arrow-right', 'h-4 w-4 rotate-180') ?>
                Kembali ke Profil
            </a>
        </div>
    </section>

    <?php if ($isReadOnlyPembina): ?>
        <div class="callout callout-warning">
            <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
            <span>Akun pembina hanya dapat mencabut perangkat saat ini melalui tombol Keluar.</span>
        </div>
    <?php endif; ?>

    <section class="card space-y-4" aria-labelledby="perangkat-list-title">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <h2 id="perangkat-list-title" class="font-heading text-lg font-semibold">Perangkat Aktif</h2>
                <span class="badge"><?= count($perangkatList) ?> perangkat</span>
            </div>

            <?php if (!$isReadOnlyPembina && $perangkatList !== []): ?>
                <form method="post" action="/perangkat/cabut-semua" data-confirm="Keluar dari semua perangkat? Anda dan seluruh perangkat lain harus masuk ulang.">
                    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                    <button type="submit" class="btn-danger px-3 text-xs">
                        Keluar dari Semua Perangkat
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <?php if ($perangkatList === []): ?>
            <div class="callout">
                <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                <span>Tidak ada perangkat aktif yang tersimpan saat ini.</span>
            </div>
        <?php else: ?>
            <div class="divide-y divide-border">
                <?php foreach ($perangkatList as $perangkat): ?>
                    <?php
                    $isCurrent = $currentSelector !== null
                        && hash_equals((string) $perangkat['selector'], $currentSelector);
                    ?>
                    <div class="flex flex-col gap-3 py-4 first:pt-1 last:pb-1 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-semibold"><?= e((string) ($perangkat['user_agent'] ?: 'Perangkat tidak diketahui')) ?></p>
                                <?php if ($isCurrent): ?>
                                    <span class="badge-success">Perangkat ini</span>
                                <?php endif; ?>
                            </div>
                            <p class="mt-0.5 text-xs text-[var(--color-muted-foreground)]">
                                IP: <?= e((string) ($perangkat['ip_singkat'] ?: '-')) ?>
                                · Dibuat: <?= e(date('d/m/Y H:i', strtotime((string) $perangkat['created_at']))) ?>
                                · Terakhir dipakai:
                                <?= $perangkat['last_used_at'] ? e(date('d/m/Y H:i', strtotime((string) $perangkat['last_used_at']))) : 'Belum pernah' ?>
                                · Berlaku s.d. <?= e(date('d/m/Y', strtotime((string) $perangkat['absolute_expires_at']))) ?>
                            </p>
                        </div>
                        <?php if (!$isReadOnlyPembina): ?>
                            <form method="post" action="/perangkat/<?= e((string) $perangkat['id']) ?>/cabut" data-confirm="Cabut akses perangkat ini?">
                                <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                                <button type="submit" class="btn-danger px-3 text-xs">
                                    Cabut
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
