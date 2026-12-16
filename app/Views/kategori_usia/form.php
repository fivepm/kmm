<?php

declare(strict_types=1);

/** @var string $mode */
/** @var array<string, mixed> $row */
/** @var array<string, string> $errors */
/** @var string|null $pesanGalat */
$isEdit = $mode === 'edit';
$action = $isEdit ? '/kategori-usia/' . (int) $row['id'] : '/kategori-usia';
$aktif = (int) ($row['aktif'] ?? 1) === 1;
?>
<div class="mx-auto max-w-2xl space-y-6">
    <section class="card">
        <div class="flex items-start gap-4">
            <span class="icon-tile"><?= icon_svg('users') ?></span>
            <div class="min-w-0 flex-1">
                <p class="eyebrow">Data master</p>
                <h2 class="mt-0.5 font-heading text-xl font-bold"><?= $isEdit ? 'Ubah Kategori Usia' : 'Tambah Kategori Usia' ?></h2>
                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                    Kosongkan usia maksimum untuk kategori terbuka, misalnya “Dewasa 30 tahun ke atas”.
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
            <label for="nama" class="label">Nama kategori</label>
            <input id="nama" name="nama" type="text" class="input" maxlength="50" required
                   value="<?= e((string) ($row['nama'] ?? '')) ?>"
                   aria-describedby="<?= isset($errors['nama']) ? 'nama-error' : 'nama-hint' ?>">
            <?php if (isset($errors['nama'])): ?>
                <p id="nama-error" class="mt-1 text-sm text-destructive"><?= e($errors['nama']) ?></p>
            <?php else: ?>
                <p id="nama-hint" class="mt-1 text-sm text-[var(--color-muted-foreground)]">Contoh: Anak, Remaja, Dewasa.</p>
            <?php endif; ?>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="usia_min" class="label">Usia minimum (tahun)</label>
                <input id="usia_min" name="usia_min" type="number" inputmode="numeric" min="0" max="150" class="input" required
                       value="<?= e((string) ($row['usia_min'] ?? '')) ?>"
                       aria-describedby="<?= isset($errors['usia_min']) ? 'usia-min-error' : '' ?>">
                <?php if (isset($errors['usia_min'])): ?>
                    <p id="usia-min-error" class="mt-1 text-sm text-destructive"><?= e($errors['usia_min']) ?></p>
                <?php endif; ?>
            </div>
            <div>
                <label for="usia_max" class="label">Usia maksimum (opsional)</label>
                <input id="usia_max" name="usia_max" type="number" inputmode="numeric" min="0" max="150" class="input"
                       value="<?= e((string) ($row['usia_max'] ?? '')) ?>"
                       aria-describedby="<?= isset($errors['usia_max']) ? 'usia-max-error' : 'usia-max-hint' ?>">
                <?php if (isset($errors['usia_max'])): ?>
                    <p id="usia-max-error" class="mt-1 text-sm text-destructive"><?= e($errors['usia_max']) ?></p>
                <?php else: ?>
                    <p id="usia-max-hint" class="mt-1 text-sm text-[var(--color-muted-foreground)]">Kosongkan bila tidak ada batas atas.</p>
                <?php endif; ?>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="urutan" class="label">Urutan tampil</label>
                <input id="urutan" name="urutan" type="number" inputmode="numeric" min="0" max="999" class="input"
                       value="<?= e((string) ($row['urutan'] ?? 0)) ?>">
                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Angka kecil tampil lebih dulu.</p>
            </div>
            <div>
                <label for="aktif" class="label">Status</label>
                <select id="aktif" name="aktif" class="input">
                    <option value="1" <?= $aktif ? 'selected' : '' ?>>Aktif</option>
                    <option value="0" <?= $aktif ? '' : 'selected' ?>>Nonaktif</option>
                </select>
            </div>
        </div>

        <div class="flex flex-col-reverse gap-3 pt-1 sm:flex-row sm:justify-end">
            <a href="/kategori-usia" class="btn-secondary justify-center">Batal</a>
            <button type="submit" class="btn-primary justify-center">
                <?= icon_svg('check', 'h-4 w-4') ?>
                <?= $isEdit ? 'Simpan Perubahan' : 'Tambah Kategori' ?>
            </button>
        </div>
    </form>
</div>
