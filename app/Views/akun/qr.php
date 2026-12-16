<?php

declare(strict_types=1);

use App\Services\QrCode;

/** @var array<int, array{nama: string, keterangan?: string, token: string}> $kartu */
/** @var string $judul */
/** @var string $pesan */
?>
<div class="space-y-6">
    <section class="card">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-4">
                <span class="icon-tile"><?= icon_svg('qr-code') ?></span>
                <div>
                    <p class="eyebrow">QR akun</p>
                    <h2 class="mt-0.5 font-heading text-xl font-bold"><?= e($judul) ?></h2>
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]"><?= e($pesan) ?></p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn-primary" data-print>
                    <?= icon_svg('upload', 'h-4 w-4') ?>
                    Cetak
                </button>
                <a href="/akun" class="btn-secondary">Kembali ke Daftar Akun</a>
            </div>
        </div>

        <div class="callout-warning mt-4">
            <?= icon_svg('lock', 'mt-0.5 h-5 w-5 shrink-0') ?>
            <span>QR hanya ditampilkan sekali. Setelah halaman ditutup, QR tidak dapat dilihat lagi. Bila hilang, buat QR baru dari daftar akun.</span>
        </div>
    </section>

    <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="Kartu QR akun">
        <?php foreach ($kartu as $item): ?>
            <article class="rounded-xl border border-border bg-card p-4 text-center shadow-sm">
                <p class="font-heading text-base font-bold"><?= e($item['nama']) ?></p>
                <p class="text-sm text-[var(--color-muted-foreground)]"><?= e((string) ($item['keterangan'] ?? '')) ?></p>
                <img src="<?= e(QrCode::dataUri($item['token'], 320)) ?>" alt="QR <?= e($item['nama']) ?>"
                     class="mx-auto my-3 h-48 w-48" width="192" height="192">
                <p class="text-xs text-[var(--color-muted-foreground)]">Pindai QR lalu buat/masukkan PIN 6 digit. Jangan bagikan QR ini.</p>
            </article>
        <?php endforeach; ?>
    </section>
</div>

<style>
    @media print {
        body { background: #fff; }
        header, nav, aside, [data-print], .callout-warning, .btn-primary, .btn-secondary, .eyebrow { display: none !important; }
        main { padding: 0 !important; max-width: none !important; }
        section.card { border: none; box-shadow: none; padding: 0; }
        section[aria-label="Kartu QR akun"] { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
        article { break-inside: avoid; page-break-inside: avoid; }
    }
</style>
<script>
    document.querySelectorAll('[data-print]').forEach(function (button) {
        button.addEventListener('click', function () {
            window.print();
        });
    });
</script>
