<?php

declare(strict_types=1);

/** @var string $mode */
/** @var bool $terkunciSebagian */
/** @var array<string, mixed> $row */
/** @var array<int, array<string, mixed>> $kelompokOpsi */
/** @var array<string, string> $errors */
/** @var string|null $pesanGalat */

$isEdit = $mode === 'edit';
$action = $isEdit ? '/event/besar/' . (int) $row['id'] : '/event/besar';
$toLocalDt = static function (?string $val): string {
    if ($val === null || trim($val) === '') {
        return '';
    }
    $ts = strtotime($val);

    return $ts !== false ? date('Y-m-d\TH:i', $ts) : $val;
};
$selectedKelompok = array_map('intval', (array) ($row['kelompok_ids'] ?? []));
?>
<div class="mx-auto max-w-3xl space-y-6">
    <section class="card">
        <div class="flex items-center justify-between gap-3">
            <div>
                <p class="eyebrow">Event Besar</p>
                <h2 class="mt-0.5 font-heading text-xl font-bold">
                    <?= $isEdit ? 'Ubah Event Besar' : 'Tambah Event Besar' ?>
                </h2>
                <p class="mt-1 text-xs text-[var(--color-muted-foreground)]">
                    Atur jadwal pelaksanaan event terlebih dahulu. Pengaturan form, shodaqoh, dan pertanyaan tambahan dibuat setelah event disimpan.
                </p>
            </div>
            <a href="<?= $isEdit ? '/event/besar/' . e((string) $row['id']) : '/event/besar' ?>" class="btn-secondary">
                Kembali
            </a>
        </div>
    </section>

    <?php if (!empty($pesanGalat)): ?>
        <div class="callout border-red-300 bg-red-50 text-red-800">
            <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
            <span><?= e($pesanGalat) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($isEdit && $terkunciSebagian): ?>
        <div class="callout border-amber-300 bg-amber-50 text-amber-900">
            <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
            <span>Event ini sudah memiliki respons peserta. Target kelompok dikunci.</span>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e($action) ?>" class="card space-y-5">
        <?= csrf_field() ?>

        <div>
            <label for="judul" class="label">Judul Event</label>
            <input id="judul" name="judul" type="text" required maxlength="150" class="input"
                   value="<?= e((string) ($row['judul'] ?? '')) ?>" placeholder="Contoh: Pengajian Akbar & Kemah Pemuda">
            <?php if (!empty($errors['judul'])): ?>
                <p class="mt-1 text-xs text-red-600"><?= e($errors['judul']) ?></p>
            <?php endif; ?>
        </div>

        <?php if (!$isEdit): ?>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="mulai_at" class="label">Dari Tanggal & Jam</label>
                    <input id="mulai_at" name="mulai_at" type="datetime-local" required class="input"
                           value="<?= e($toLocalDt((string) ($row['mulai_at'] ?? ''))) ?>">
                </div>
                <div>
                    <label for="selesai_at" class="label">Sampai Tanggal & Jam</label>
                    <input id="selesai_at" name="selesai_at" type="datetime-local" required class="input"
                           value="<?= e($toLocalDt((string) ($row['selesai_at'] ?? ''))) ?>">
                </div>
            </div>
        <?php endif; ?>

        <div>
            <label for="lokasi" class="label">Lokasi</label>
            <input id="lokasi" name="lokasi" type="text" maxlength="150" class="input"
                   value="<?= e((string) ($row['lokasi'] ?? '')) ?>" placeholder="Contoh: Masjid Agung Desa">
        </div>

        <div>
            <label for="deskripsi" class="label">Deskripsi / Keterangan</label>
            <textarea id="deskripsi" name="deskripsi" rows="3" class="input"><?= e((string) ($row['deskripsi'] ?? '')) ?></textarea>
        </div>

        <div class="space-y-3">
            <label class="label">Target Kelompok</label>
            <?php if ($isEdit && $terkunciSebagian): ?>
                <input type="hidden" name="target" value="<?= e((string) ($row['target'] ?? 'semua')) ?>">
                <?php foreach ($selectedKelompok as $sk): ?>
                    <input type="hidden" name="kelompok_ids[]" value="<?= e((string) $sk) ?>">
                <?php endforeach; ?>
                <p class="text-sm text-[var(--color-muted-foreground)]">
                    <?= ($row['target'] ?? 'semua') === 'semua' ? 'Semua kelompok aktif' : 'Kelompok tertentu (' . count($selectedKelompok) . ' kelompok)' ?> (terkunci).
                </p>
            <?php else: ?>
                <div class="flex flex-wrap gap-4">
                    <label class="inline-flex items-center gap-2 text-sm">
                        <input type="radio" name="target" value="semua" <?= ($row['target'] ?? 'semua') === 'semua' ? 'checked' : '' ?>
                               onchange="document.getElementById('kelompok-box').classList.add('hidden')">
                        <span>Semua Kelompok Aktif</span>
                    </label>
                    <label class="inline-flex items-center gap-2 text-sm">
                        <input type="radio" name="target" value="kelompok_tertentu" <?= ($row['target'] ?? '') === 'kelompok_tertentu' ? 'checked' : '' ?>
                               onchange="document.getElementById('kelompok-box').classList.remove('hidden')">
                        <span>Kelompok Tertentu</span>
                    </label>
                </div>
                <div id="kelompok-box" class="grid gap-2 rounded-lg border border-border p-3 sm:grid-cols-2 <?= ($row['target'] ?? 'semua') === 'kelompok_tertentu' ? '' : 'hidden' ?>">
                    <?php foreach ($kelompokOpsi as $k): ?>
                        <label class="inline-flex items-center gap-2 text-sm">
                            <input type="checkbox" name="kelompok_ids[]" value="<?= e((string) $k['id']) ?>"
                                   <?= in_array((int) $k['id'], $selectedKelompok, true) ? 'checked' : '' ?>>
                            <span><?= e((string) $k['nama']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <?php if (!empty($errors['kelompok_ids'])): ?>
                    <p class="text-xs text-red-600"><?= e($errors['kelompok_ids']) ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <div class="flex justify-end gap-2 border-t border-border pt-4">
            <a href="<?= $isEdit ? '/event/besar/' . e((string) $row['id']) : '/event/besar' ?>" class="btn-secondary">Batal</a>
            <button type="submit" class="btn-primary"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Event Besar' ?></button>
        </div>
    </form>
</div>
