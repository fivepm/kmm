<?php

declare(strict_types=1);

/** @var string $mode */
/** @var array<string, mixed> $row */
/** @var array<string, string> $errors */
/** @var string|null $pesanGalat */
/** @var array<int, array{id: int, nama: string}> $kelompokOpsi */
$isEdit = $mode === 'edit';
$action = $isEdit ? '/peserta/' . (int) $row['id'] : '/peserta';
$field = static function (string $nama) use ($row): string {
    return e((string) ($row[$nama] ?? ''));
};
$galat = static function (string $nama) use ($errors): string {
    return isset($errors[$nama]) ? '<p class="mt-1 text-sm text-destructive">' . e($errors[$nama]) . '</p>' : '';
};
?>
<div class="space-y-6">
    <section class="card">
        <div class="flex items-start gap-4">
            <span class="icon-tile"><?= icon_svg('user') ?></span>
            <div class="min-w-0 flex-1">
                <p class="eyebrow">Data master</p>
                <h2 class="mt-0.5 font-heading text-xl font-bold"><?= $isEdit ? 'Ubah Data Peserta' : 'Tambah Peserta' ?></h2>
                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                    Foto wajib berrasio 3:4 (potret). Data muda-mudi bersifat pribadi dan hanya tampil untuk pengurus berwenang.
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

    <form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]" novalidate data-muda-mudi-form>
        <?= csrf_field() ?>

        <div class="space-y-6">
            <section class="card space-y-5">
                <h3 class="font-heading text-base font-semibold">Identitas muda-mudi</h3>

                <div>
                    <label for="kelompok_id" class="label">Kelompok</label>
                    <select id="kelompok_id" name="kelompok_id" class="input" required>
                        <option value="">Pilih kelompok</option>
                        <?php foreach ($kelompokOpsi as $opsi): ?>
                            <option value="<?= e((string) $opsi['id']) ?>" <?= (string) ($row['kelompok_id'] ?? '') === (string) $opsi['id'] ? 'selected' : '' ?>>
                                <?= e($opsi['nama']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= $galat('kelompok_id') ?>
                </div>

                <div>
                    <label for="nama" class="label">Nama lengkap</label>
                    <input id="nama" name="nama" type="text" class="input" maxlength="100" required value="<?= $field('nama') ?>">
                    <?= $galat('nama') ?>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="tempat_lahir" class="label">Tempat lahir</label>
                        <input id="tempat_lahir" name="tempat_lahir" type="text" class="input" maxlength="100" required value="<?= $field('tempat_lahir') ?>">
                        <?= $galat('tempat_lahir') ?>
                    </div>
                    <div>
                        <label for="tanggal_lahir" class="label">Tanggal lahir</label>
                        <input id="tanggal_lahir" name="tanggal_lahir" type="date" class="input" required value="<?= $field('tanggal_lahir') ?>">
                        <?= $galat('tanggal_lahir') ?>
                    </div>
                </div>

                <div>
                    <span class="label">Jenis kelamin</span>
                    <div class="flex flex-wrap gap-4">
                        <label class="flex min-h-touch items-center gap-2">
                            <input type="radio" name="jenis_kelamin" value="L" class="h-4 w-4" <?= ($row['jenis_kelamin'] ?? '') === 'L' ? 'checked' : '' ?> required>
                            <span>Laki-laki</span>
                        </label>
                        <label class="flex min-h-touch items-center gap-2">
                            <input type="radio" name="jenis_kelamin" value="P" class="h-4 w-4" <?= ($row['jenis_kelamin'] ?? '') === 'P' ? 'checked' : '' ?>>
                            <span>Perempuan</span>
                        </label>
                    </div>
                    <?= $galat('jenis_kelamin') ?>
                </div>

                <div>
                    <label for="domisili" class="label">Domisili</label>
                    <input id="domisili" name="domisili" type="text" class="input" maxlength="255" required value="<?= $field('domisili') ?>">
                    <?= $galat('domisili') ?>
                </div>
            </section>

            <section class="card space-y-5">
                <div>
                    <h3 class="font-heading text-base font-semibold">Kontak</h3>
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Semua kolom kontak boleh dikosongkan, misalnya untuk muda-mudi yatim/piatu.</p>
                </div>

                <div>
                    <label for="no_wa" class="label">Nomor WhatsApp muda-mudi</label>
                    <input id="no_wa" name="no_wa" type="tel" inputmode="tel" class="input" placeholder="08xxxxxxxxxx" value="<?= $field('no_wa') ?>">
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Disimpan dalam format 62xxxxxxxxxx.</p>
                    <?= $galat('no_wa') ?>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="nama_ayah" class="label">Nama ayah</label>
                        <input id="nama_ayah" name="nama_ayah" type="text" class="input" maxlength="100" value="<?= $field('nama_ayah') ?>">
                        <?= $galat('nama_ayah') ?>
                    </div>
                    <div>
                        <label for="no_wa_ayah" class="label">WhatsApp ayah</label>
                        <input id="no_wa_ayah" name="no_wa_ayah" type="tel" inputmode="tel" class="input" placeholder="08xxxxxxxxxx" value="<?= $field('no_wa_ayah') ?>">
                        <?= $galat('no_wa_ayah') ?>
                    </div>
                    <div>
                        <label for="nama_ibu" class="label">Nama ibu</label>
                        <input id="nama_ibu" name="nama_ibu" type="text" class="input" maxlength="100" value="<?= $field('nama_ibu') ?>">
                        <?= $galat('nama_ibu') ?>
                    </div>
                    <div>
                        <label for="no_wa_ibu" class="label">WhatsApp ibu</label>
                        <input id="no_wa_ibu" name="no_wa_ibu" type="tel" inputmode="tel" class="input" placeholder="08xxxxxxxxxx" value="<?= $field('no_wa_ibu') ?>">
                        <?= $galat('no_wa_ibu') ?>
                    </div>
                </div>
            </section>
        </div>

        <aside class="space-y-4">
            <section class="card space-y-3">
                <h3 class="font-heading text-base font-semibold">Foto muda-mudi <span class="badge">3:4</span></h3>
                <p class="text-sm text-[var(--color-muted-foreground)]">JPG, PNG, atau WebP maksimal 2 MB. Sumber minimal 300x400 px.</p>

                <?php if ($isEdit && !empty($row['foto_path'])): ?>
                    <img src="/muda-mudi/<?= e((string) $row['id']) ?>/foto" alt="Foto saat ini" class="mx-auto h-48 w-36 rounded-xl border border-border object-cover">
                    <p class="text-center text-sm text-[var(--color-muted-foreground)]">Foto saat ini. Pilih berkas baru untuk mengganti.</p>
                <?php endif; ?>

                <div data-crop-widget>
                    <label for="foto" class="label"><?= $isEdit ? 'Ganti foto' : 'Unggah foto' ?><?= $isEdit ? ' (opsional)' : '' ?></label>
                    <input id="foto" name="foto" type="file" class="input" accept="image/jpeg,image/png,image/webp"
                           data-crop-input <?= $isEdit ? '' : 'required' ?>>
                    <?= $galat('foto') ?>
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Setelah memilih berkas, atur posisi foto pada kotak 3:4 lalu simpan.</p>

                    <div class="mt-3 hidden" data-crop-area>
                        <div class="overflow-hidden rounded-xl border border-border bg-muted">
                            <img data-crop-image alt="Pratinjau foto muda-mudi" class="max-w-full">
                        </div>
                        <button type="button" class="btn-ghost mt-2 w-full" data-crop-reset>Pilih berkas lain</button>
                    </div>
                </div>

                <p class="text-xs text-[var(--color-muted-foreground)]">Server memeriksa ulang rasio dan ukuran foto sebelum menyimpan.</p>
            </section>

            <div class="flex flex-col gap-3">
                <button type="submit" class="btn-primary justify-center">
                    <?= icon_svg('check', 'h-4 w-4') ?>
                    <?= $isEdit ? 'Simpan Perubahan' : 'Tambah Peserta' ?>
                </button>
                <a href="<?= $isEdit ? '/peserta/' . e((string) $row['id']) : '/peserta' ?>" class="btn-secondary justify-center">Batal</a>
            </div>
        </aside>
    </form>
</div>

<link rel="stylesheet" href="<?= e(asset('vendor/cropperjs/cropper.min.css')) ?>">
<script src="<?= e(asset('vendor/cropperjs/cropper.min.js')) ?>"></script>
<script src="<?= e(asset('js/crop.js')) ?>"></script>
