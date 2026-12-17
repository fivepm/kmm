<?php

declare(strict_types=1);

/** @var string $mode */
/** @var array<string, mixed> $row */
/** @var array<string, string> $errors */
/** @var string|null $pesanGalat */
$isEdit = $mode === 'edit';
$action = $isEdit ? '/kelompok/' . (int) $row['id'] : '/kelompok';
$aktif = (int) ($row['aktif'] ?? 1) === 1;
?>
<div class="mx-auto max-w-2xl space-y-6">
    <section class="card">
        <div class="flex items-start gap-4">
            <span class="icon-tile"><?= icon_svg('layers') ?></span>
            <div class="min-w-0 flex-1">
                <p class="eyebrow">Data master</p>
                <h2 class="mt-0.5 font-heading text-xl font-bold"><?= $isEdit ? 'Ubah Kelompok' : 'Tambah Kelompok' ?></h2>
                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                    Kode kelompok harus unik dan dipakai sebagai identitas singkat, misalnya <span class="font-semibold">KMM-01</span>.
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

    <form method="post" action="<?= e($action) ?>" class="card space-y-5" novalidate>
        <?= csrf_field() ?>

        <div>
            <label for="nama" class="label">Nama kelompok</label>
            <input id="nama" name="nama" type="text" class="input" maxlength="100" required
                   value="<?= e((string) ($row['nama'] ?? '')) ?>"
                   aria-describedby="<?= isset($errors['nama']) ? 'nama-error' : 'nama-hint' ?>">
            <?php if (isset($errors['nama'])): ?>
                <p id="nama-error" class="mt-1 text-sm text-destructive"><?= e($errors['nama']) ?></p>
            <?php else: ?>
                <p id="nama-hint" class="mt-1 text-sm text-[var(--color-muted-foreground)]">Nama lengkap kelompok sesuai wilayah atau komunitas.</p>
            <?php endif; ?>
        </div>

        <div>
            <label for="kode" class="label">Kode kelompok</label>
            <input id="kode" name="kode" type="text" class="input uppercase" maxlength="20" required
                   value="<?= e((string) ($row['kode'] ?? '')) ?>"
                   aria-describedby="<?= isset($errors['kode']) ? 'kode-error' : 'kode-hint' ?>">
            <?php if (isset($errors['kode'])): ?>
                <p id="kode-error" class="mt-1 text-sm text-destructive"><?= e($errors['kode']) ?></p>
            <?php else: ?>
                <p id="kode-hint" class="mt-1 text-sm text-[var(--color-muted-foreground)]">Huruf, angka, dan tanda hubung (2–20 karakter).</p>
            <?php endif; ?>
        </div>

        <?php if ($isEdit): ?>
            <div>
                <label for="aktif" class="label">Status</label>
                <select id="aktif" name="aktif" class="input">
                    <option value="1" <?= $aktif ? 'selected' : '' ?>>Aktif</option>
                    <option value="0" <?= $aktif ? '' : 'selected' ?>>Nonaktif</option>
                </select>
                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                    Kelompok yang masih memiliki muda-mudi aktif tidak dapat dinonaktifkan.
                </p>
            </div>
        <?php endif; ?>

        <div class="flex flex-col-reverse gap-3 pt-1 sm:flex-row sm:justify-end">
            <a href="/kelompok" class="btn-secondary justify-center">Batal</a>
            <button type="submit" class="btn-primary justify-center">
                <?= icon_svg('check', 'h-4 w-4') ?>
                <?= $isEdit ? 'Simpan Perubahan' : 'Tambah Kelompok' ?>
            </button>
        </div>
    </form>
</div>
