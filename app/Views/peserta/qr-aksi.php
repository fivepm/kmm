<?php

declare(strict_types=1);

/** @var array<string, mixed> $row */
/** @var bool $bisaRegenerasi */
?>
<div class="mx-auto max-w-2xl space-y-6">
    <nav class="text-sm text-[var(--color-muted-foreground)]" aria-label="Remah roti">
        <a href="/peserta" class="hover:text-primary">Muda-Mudi</a>
        <span aria-hidden="true"> / </span>
        <a href="/muda-mudi/<?= e((string) $row['id']) ?>" class="hover:text-primary"><?= e((string) $row['nama']) ?></a>
        <span aria-hidden="true"> / </span>
        <span class="font-semibold text-foreground">QR</span>
    </nav>

    <section class="card">
        <div class="flex items-start gap-4">
            <span class="icon-tile"><?= icon_svg('qr-code') ?></span>
            <div class="min-w-0 flex-1">
                <p class="eyebrow">QR pribadi</p>
                <h2 class="mt-0.5 font-heading text-xl font-bold"><?= e((string) $row['nama']) ?></h2>
                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]"><?= e((string) ($row['kelompok_nama'] ?? '')) ?></p>
            </div>
        </div>

        <div class="callout mt-5">
            <?= icon_svg('lock', 'mt-0.5 h-5 w-5 shrink-0') ?>
            <span>
                Sistem hanya menyimpan hash QR, sehingga QR yang sudah dibuat tidak dapat ditampilkan lagi.
                Gunakan tombol di bawah untuk membuat QR baru bila muda-mudi kehilangan QR atau QR lama bocor.
            </span>
        </div>

        <dl class="mt-5 divide-y divide-border text-sm">
            <div class="flex items-center justify-between gap-4 py-3">
                <dt class="text-[var(--color-muted-foreground)]">Versi QR saat ini</dt>
                <dd class="font-semibold"><?= e((string) ($row['qr_version'] ?? 1)) ?></dd>
            </div>
            <div class="flex items-center justify-between gap-4 py-3">
                <dt class="text-[var(--color-muted-foreground)]">Status muda-mudi</dt>
                <dd class="font-semibold"><?= (int) ($row['aktif'] ?? 0) === 1 ? 'Aktif' : 'Nonaktif' ?></dd>
            </div>
        </dl>

        <?php if ($bisaRegenerasi): ?>
            <form method="post" action="/muda-mudi/<?= e((string) $row['id']) ?>/qr" class="mt-5 border-t border-border pt-5"
                  data-confirm="1"
                  data-confirm-title="Buat QR baru?"
                  data-confirm-text="QR lama langsung tidak berlaku. Pastikan Anda siap mencetak QR baru saat ini juga."
                  data-confirm-button="Ya, buat QR baru">
                <?= csrf_field() ?>
                <button type="submit" class="btn-primary">
                    <?= icon_svg('refresh', 'h-4 w-4') ?>
                    Regenerasi &amp; Tampilkan QR
                </button>
            </form>
        <?php endif; ?>


    </section>
</div>
