<?php

declare(strict_types=1);

/** @var string $mode */
/** @var array<string, mixed> $row */
/** @var array<int, array{id: int, nama: string}> $kelompokOpsi */
/** @var array<string, string> $errors */
/** @var string|null $pesanGalat */

$isEdit = $mode === 'edit';
$action = $isEdit ? '/event/rutin/' . (int) $row['id'] : '/event/rutin';
$formatInputDt = static function (?string $val): string {
    $val = trim((string) $val);
    if ($val === '') {
        return '';
    }
    $ts = strtotime($val);

    return $ts === false ? $val : date('Y-m-d\TH:i', $ts);
};
$selectedKelompok = array_map('intval', (array) ($row['kelompok_ids'] ?? []));
$target = (string) ($row['target'] ?? 'semua');
?>
<div class="mx-auto max-w-2xl space-y-6">
    <section class="card">
        <div class="flex items-start gap-4">
            <span class="icon-tile"><?= icon_svg('calendar') ?></span>
            <div>
                <p class="eyebrow">Pengajian rutin</p>
                <h2 class="mt-0.5 font-heading text-xl font-bold"><?= $isEdit ? 'Ubah Jadwal Pengajian Rutin' : 'Tambah Jadwal Pengajian Rutin' ?></h2>
                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                    Jadwal baru disimpan sebagai <strong>draft</strong> terlebih dahulu. Buka jadwal dari halaman detail/daftar agar tampil di muda-mudi.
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
            <label for="judul" class="label">Judul pengajian</label>
            <input id="judul" name="judul" type="text" class="input" maxlength="150" required
                   value="<?= e((string) ($row['judul'] ?? '')) ?>">
            <?php if (isset($errors['judul'])): ?>
                <p class="mt-1 text-sm text-destructive"><?= e($errors['judul']) ?></p>
            <?php endif; ?>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="mulai_at" class="label">Waktu mulai</label>
                <input id="mulai_at" name="mulai_at" type="datetime-local" class="input" required
                       value="<?= e($formatInputDt((string) ($row['mulai_at'] ?? ''))) ?>">
                <?php if (isset($errors['mulai_at'])): ?>
                    <p class="mt-1 text-sm text-destructive"><?= e($errors['mulai_at']) ?></p>
                <?php endif; ?>
            </div>
            <div>
                <label for="selesai_at" class="label">Waktu selesai</label>
                <input id="selesai_at" name="selesai_at" type="datetime-local" class="input" required
                       value="<?= e($formatInputDt((string) ($row['selesai_at'] ?? ''))) ?>">
                <?php if (isset($errors['selesai_at'])): ?>
                    <p class="mt-1 text-sm text-destructive"><?= e($errors['selesai_at']) ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div>
            <label for="lokasi" class="label">Lokasi (opsional)</label>
            <input id="lokasi" name="lokasi" type="text" class="input" maxlength="150"
                   value="<?= e((string) ($row['lokasi'] ?? '')) ?>">
            <?php if (isset($errors['lokasi'])): ?>
                <p class="mt-1 text-sm text-destructive"><?= e($errors['lokasi']) ?></p>
            <?php endif; ?>
        </div>

        <div>
            <label for="deskripsi" class="label">Deskripsi / keterangan (opsional)</label>
            <textarea id="deskripsi" name="deskripsi" rows="3" class="input"><?= e((string) ($row['deskripsi'] ?? '')) ?></textarea>
        </div>

        <div>
            <label for="target" class="label">Target muda-mudi</label>
            <select id="target" name="target" class="input">
                <option value="semua" <?= $target === 'semua' ? 'selected' : '' ?>>Semua kelompok aktif</option>
                <option value="kelompok_tertentu" <?= $target === 'kelompok_tertentu' ? 'selected' : '' ?>>Kelompok tertentu</option>
            </select>
            <?php if (isset($errors['target'])): ?>
                <p class="mt-1 text-sm text-destructive"><?= e($errors['target']) ?></p>
            <?php endif; ?>
        </div>

        <div id="kelompok-target-box" class="<?= $target === 'kelompok_tertentu' ? '' : 'hidden' ?> space-y-2 rounded-xl border border-border p-4">
            <p class="text-sm font-semibold">Pilih kelompok target</p>
            <div class="grid gap-2 sm:grid-cols-2">
                <?php foreach ($kelompokOpsi as $kel): ?>
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="kelompok_ids[]" value="<?= e((string) $kel['id']) ?>"
                               class="h-4 w-4 rounded border-border"
                               <?= in_array((int) $kel['id'], $selectedKelompok, true) ? 'checked' : '' ?>>
                        <span><?= e($kel['nama']) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <?php if (isset($errors['kelompok_ids'])): ?>
                <p class="mt-1 text-sm text-destructive"><?= e($errors['kelompok_ids']) ?></p>
            <?php endif; ?>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-3 pt-2">
            <a href="/event/rutin" class="btn-secondary">Batal</a>
            <button type="submit" class="btn-primary"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Draft' ?></button>
        </div>
    </form>
</div>
<script>
document.getElementById('target')?.addEventListener('change', function (e) {
    var box = document.getElementById('kelompok-target-box');
    if (box) {
        box.classList.toggle('hidden', e.target.value !== 'kelompok_tertentu');
    }
});
</script>
