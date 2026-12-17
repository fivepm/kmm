<?php

declare(strict_types=1);

/** @var array<string, mixed>|null $peserta */
/** @var array<string, mixed>|null $permohonan */
/** @var array<int, array<string, mixed>> $riwayat */

$tanggal = static function (mixed $nilai): string {
    if ($nilai === null || (string) $nilai === '') {
        return '-';
    }
    $ts = strtotime((string) $nilai);

    return $ts !== false ? date('d-m-Y H:i', $ts) : (string) $nilai;
};
$labelStatus = static fn (string $status): string => match ($status) {
    'disetujui' => 'Disetujui',
    'ditolak' => 'Ditolak',
    default => 'Menunggu',
};
?>
<div class="space-y-6">
    <section class="card">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex min-w-0 flex-1 items-start gap-4">
                <span class="icon-tile"><?= icon_svg('camera') ?></span>
                <div class="min-w-0 flex-1">
                    <p class="eyebrow">Foto saya</p>
                    <h2 class="mt-0.5 font-heading text-xl font-bold">Foto Muda-Mudi</h2>
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                        Foto wajib berrasio 3:4. Foto lama tetap berlaku sampai pengurus menyetujui permohonan Anda.
                    </p>
                </div>
            </div>
            <a href="/beranda" class="btn-secondary shrink-0">
                <?= icon_svg('arrow-right', 'h-4 w-4 rotate-180') ?>
                Kembali
            </a>
        </div>
    </section>

    <?php if ($peserta === null): ?>
        <section class="card">
            <div class="callout-danger">
                <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                <span>Data muda-mudi tidak ditemukan. Hubungi pengurus KMM.</span>
            </div>
        </section>
    <?php else: ?>
        <section class="card">
            <div class="flex flex-col gap-5 sm:flex-row sm:items-start">
                <img src="/peserta/<?= e((string) $peserta['id']) ?>/foto" alt="Foto saat ini"
                     class="h-52 w-[156px] self-center rounded-xl border border-border object-cover sm:self-start" width="156" height="208">
                <div class="min-w-0 flex-1">
                    <h3 class="font-heading text-lg font-semibold"><?= e((string) $peserta['nama']) ?></h3>
                    <p class="text-sm text-[var(--color-muted-foreground)]"><?= e((string) ($peserta['kelompok_nama'] ?? '')) ?></p>

                    <?php if ($permohonan !== null): ?>
                        <div class="callout-warning mt-4">
                            <?= icon_svg('clock', 'mt-0.5 h-5 w-5 shrink-0') ?>
                            <span>Permohonan pergantian foto Anda sedang menunggu persetujuan pengurus (diajukan <?= e($tanggal($permohonan['created_at'] ?? null)) ?>).</span>
                        </div>
                    <?php else: ?>
                        <form method="post" action="/foto" enctype="multipart/form-data" class="mt-4 space-y-3" novalidate>
                            <?= csrf_field() ?>
                            <div data-crop-widget>
                                <label for="foto" class="label">Unggah foto baru</label>
                                <input id="foto" name="foto" type="file" class="input" accept="image/jpeg,image/png,image/webp" data-crop-input required>
                                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">JPG, PNG, atau WebP maksimal 2 MB. Sumber minimal 300x400 px.</p>

                                <div class="mt-3 hidden" data-crop-area>
                                    <div class="overflow-hidden rounded-xl border border-border bg-muted">
                                        <img data-crop-image alt="Pratinjau foto baru" class="max-w-full">
                                    </div>
                                    <button type="button" class="btn-ghost mt-2 w-full" data-crop-reset>Pilih berkas lain</button>
                                </div>
                            </div>
                            <button type="submit" class="btn-primary"><?= icon_svg('upload', 'h-4 w-4') ?>Kirim Permohonan</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <?php if ($riwayat !== []): ?>
            <section class="card">
                <h3 class="font-heading text-base font-semibold">Riwayat permohonan</h3>
                <ul class="mt-4 divide-y divide-border text-sm">
                    <?php foreach ($riwayat as $item): ?>
                        <?php $status = (string) ($item['status'] ?? 'menunggu'); ?>
                        <li class="flex flex-col gap-1 py-3 sm:flex-row sm:items-center sm:justify-between">
                            <span>
                                <span class="font-semibold"><?= e($tanggal($item['created_at'] ?? null)) ?></span>
                                <?php if ($status === 'ditolak' && !empty($item['alasan_penolakan'])): ?>
                                    <span class="block text-[var(--color-muted-foreground)]">Alasan: <?= e((string) $item['alasan_penolakan']) ?></span>
                                <?php endif; ?>
                            </span>
                            <span class="badge <?= $status === 'disetujui' ? 'text-primary' : '' ?>"><?= e($labelStatus($status)) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</div>

<link rel="stylesheet" href="<?= e(asset('vendor/cropperjs/cropper.min.css')) ?>">
<script src="<?= e(asset('vendor/cropperjs/cropper.min.js')) ?>"></script>
<script src="<?= e(asset('js/crop.js')) ?>"></script>
