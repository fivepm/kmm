<?php

declare(strict_types=1);

/** @var string $namaWeb */
/** @var string|null $logoPath */
/** @var int $ingatPerangkatPesertaHari */
/** @var int $ingatPerangkatUserHari */
/** @var array<string, string> $errors */
/** @var string|null $pesanGalat */
/** @var bool $bisaUbah */
?>
<div class="mx-auto max-w-3xl space-y-6">
    <section class="card">
        <div class="flex items-start gap-4">
            <span class="icon-tile"><?= icon_svg('settings') ?></span>
            <div class="min-w-0 flex-1">
                <p class="eyebrow">Pengaturan</p>
                <h2 class="mt-0.5 font-heading text-xl font-bold">Nama &amp; Logo Web</h2>
                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                    Nama dan logo tampil di halaman login, sidebar, serta navigasi bawah. Logo disajikan lewat controller berizin, bukan URL publik langsung.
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
        <h3 class="font-heading text-base font-semibold">Nama web</h3>
        <form method="post" action="/pengaturan/situs/nama" class="mt-4 space-y-4" novalidate>
            <?= csrf_field() ?>
            <div>
                <label for="nama_web" class="label">Nama web</label>
                <input id="nama_web" name="nama_web" type="text" class="input" maxlength="100" required
                       value="<?= e($namaWeb) ?>" <?= $bisaUbah ? '' : 'disabled' ?>>
                <?php if (isset($errors['nama_web'])): ?>
                    <p class="mt-1 text-sm text-destructive"><?= e($errors['nama_web']) ?></p>
                <?php endif; ?>
                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Maksimal 100 karakter.</p>
            </div>
            <?php if ($bisaUbah): ?>
                <div class="flex justify-end">
                    <button type="submit" class="btn-primary"><?= icon_svg('check', 'h-4 w-4') ?>Simpan Nama</button>
                </div>
            <?php endif; ?>
        </form>
    </section>

    <section class="card">
        <h3 class="font-heading text-base font-semibold">Logo web</h3>
        <div class="mt-4 flex flex-col gap-5 sm:flex-row sm:items-start">
            <div class="flex h-24 w-24 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-border bg-muted">
                <?php if ($logoPath !== null && $logoPath !== ''): ?>
                    <img src="/logo?v=<?= e(substr(sha1($logoPath), 0, 8)) ?>" alt="Logo saat ini" class="h-full w-full object-contain">
                <?php else: ?>
                    <span class="font-heading text-2xl font-bold text-[var(--color-muted-foreground)]" aria-hidden="true"><?= e(inisial($namaWeb, 1)) ?></span>
                <?php endif; ?>
            </div>

            <form method="post" action="/pengaturan/situs/logo" enctype="multipart/form-data" class="min-w-0 flex-1 space-y-3" novalidate>
                <?= csrf_field() ?>
                <div>
                    <label for="logo" class="label">Unggah logo baru</label>
                    <input id="logo" name="logo" type="file" class="input" accept="image/jpeg,image/png,image/webp" <?= $bisaUbah ? 'required' : 'disabled' ?>>
                    <?php if (isset($errors['logo'])): ?>
                        <p class="mt-1 text-sm text-destructive"><?= e($errors['logo']) ?></p>
                    <?php endif; ?>
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">JPG, PNG, atau WebP maksimal 2 MB. Logo diperkecil otomatis hingga maksimal 512 px.</p>
                </div>
                <?php if ($bisaUbah): ?>
                    <button type="submit" class="btn-primary"><?= icon_svg('upload', 'h-4 w-4') ?>Simpan Logo</button>
                <?php endif; ?>
            </form>
        </div>
    </section>

    <section class="card">
        <h3 class="font-heading text-base font-semibold">Masa berlaku ingat perangkat</h3>
        <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
            Mengatur batas maksimal sesi ingat perangkat (dalam hari, 1–365) sebelum pengguna diminta login ulang.
        </p>
        <form method="post" action="/pengaturan/situs/sesi" class="mt-4 space-y-4" novalidate>
            <?= csrf_field() ?>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="ingat_perangkat_peserta_hari" class="label">Peserta (hari)</label>
                    <input id="ingat_perangkat_peserta_hari" name="ingat_perangkat_peserta_hari" type="number" min="1" max="365" class="input" required
                           value="<?= e((string) $ingatPerangkatPesertaHari) ?>" <?= $bisaUbah ? '' : 'disabled' ?>>
                    <?php if (isset($errors['ingat_perangkat_peserta_hari'])): ?>
                        <p class="mt-1 text-sm text-destructive"><?= e($errors['ingat_perangkat_peserta_hari']) ?></p>
                    <?php endif; ?>
                </div>
                <div>
                    <label for="ingat_perangkat_user_hari" class="label">Pengurus / Non-peserta (hari)</label>
                    <input id="ingat_perangkat_user_hari" name="ingat_perangkat_user_hari" type="number" min="1" max="365" class="input" required
                           value="<?= e((string) $ingatPerangkatUserHari) ?>" <?= $bisaUbah ? '' : 'disabled' ?>>
                    <?php if (isset($errors['ingat_perangkat_user_hari'])): ?>
                        <p class="mt-1 text-sm text-destructive"><?= e($errors['ingat_perangkat_user_hari']) ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($bisaUbah): ?>
                <div class="flex justify-end">
                    <button type="submit" class="btn-primary"><?= icon_svg('check', 'h-4 w-4') ?>Simpan Masa Berlaku</button>
                </div>
            <?php endif; ?>
        </form>
    </section>
</div>
