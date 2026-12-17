<?php

declare(strict_types=1);

/** @var string|null $qrisPath */
/** @var array<string, string> $errors */
/** @var string|null $pesanGalat */
/** @var bool $bisaUbah */
?>
<div class="mx-auto max-w-3xl space-y-6">
    <section class="card">
        <div class="flex items-start gap-4">
            <span class="icon-tile"><?= icon_svg('qr-code') ?></span>
            <div class="min-w-0 flex-1">
                <p class="eyebrow">Pengaturan</p>
                <h2 class="mt-0.5 font-heading text-xl font-bold">QRIS Kas Desa</h2>
                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                    Gambar QRIS dipakai muda-mudi saat ber-shodaqoh melalui transfer. Gambar hanya dapat diakses pengguna yang login.
                </p>
            </div>
        </div>
    </section>

    <?php if (!empty($pesanGalat)): ?>
        <div class="callout-danger" role="alert">
            <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
            <span><?= e((string) $pesanGalat) ?></span>
        </div>
    <?php endif; ?>

    <section class="card">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-start">
            <div class="flex h-56 w-56 shrink-0 items-center justify-center self-center overflow-hidden rounded-2xl border border-border bg-muted sm:self-start">
                <?php if ($qrisPath !== null && $qrisPath !== ''): ?>
                    <img src="/qris/gambar?v=<?= e(substr(sha1($qrisPath), 0, 8)) ?>" alt="Gambar QRIS saat ini" class="h-full w-full object-contain">
                <?php else: ?>
                    <span class="px-4 text-center text-sm text-[var(--color-muted-foreground)]">Belum ada gambar QRIS.</span>
                <?php endif; ?>
            </div>

            <form method="post" action="/pengaturan/qris" enctype="multipart/form-data" class="min-w-0 flex-1 space-y-3" novalidate>
                <?= csrf_field() ?>
                <div>
                    <label for="qris" class="label">Unggah gambar QRIS</label>
                    <input id="qris" name="qris" type="file" class="input" accept="image/jpeg,image/png,image/webp" <?= $bisaUbah ? 'required' : 'disabled' ?>>
                    <?php if (isset($errors['qris'])): ?>
                        <p class="mt-1 text-sm text-destructive"><?= e($errors['qris']) ?></p>
                    <?php endif; ?>
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">JPG, PNG, atau WebP maksimal 2 MB, minimal 200x200 px.</p>
                </div>
                <?php if ($bisaUbah): ?>
                    <button type="submit" class="btn-primary"><?= icon_svg('upload', 'h-4 w-4') ?>Simpan QRIS</button>
                <?php endif; ?>
            </form>
        </div>
    </section>
</div>
