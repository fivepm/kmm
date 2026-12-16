<?php

declare(strict_types=1);

/**
 * @var string $mode
 * @var array<string, mixed> $item
 * @var list<array<string, mixed>> $daftarHadir
 * @var list<array<string, mixed>> $lampiran
 * @var array<string, string> $errors
 */

$isEdit = $mode === 'edit';
$action = $isEdit ? '/notulensi/' . (int) ($item['id'] ?? 0) . '/edit' : '/notulensi/tambah';
?>
<div class="mx-auto max-w-4xl space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="font-display text-2xl font-bold text-text"><?= e($isEdit ? 'Ubah Notulensi Musyawarah' : 'Tambah Notulensi Musyawarah') ?></h1>
            <p class="mt-1 text-sm text-muted">Lengkapi agenda, hasil musyawarah, daftar hadir peserta, dan lampiran dokumen.</p>
        </div>
        <a href="/notulensi" class="btn-secondary">Kembali</a>
    </div>

    <form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" class="space-y-6">
        <?= csrf_field() ?>

        <div class="card space-y-4 p-6">
            <div>
                <label class="label-field" for="judul">Judul Musyawarah *</label>
                <input id="judul" type="text" maxlength="150" name="judul" value="<?= e((string) ($item['judul'] ?? '')) ?>" required class="input-field">
                <?php if (!empty($errors['judul'])): ?>
                    <p class="mt-1 text-xs text-rose-600"><?= e($errors['judul']) ?></p>
                <?php endif; ?>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label-field" for="tanggal">Tanggal *</label>
                    <input id="tanggal" type="date" name="tanggal" value="<?= e((string) ($item['tanggal'] ?? date('Y-m-d'))) ?>" required class="input-field">
                    <?php if (!empty($errors['tanggal'])): ?>
                        <p class="mt-1 text-xs text-rose-600"><?= e($errors['tanggal']) ?></p>
                    <?php endif; ?>
                </div>
                <div>
                    <label class="label-field" for="tempat">Tempat</label>
                    <input id="tempat" type="text" maxlength="150" name="tempat" value="<?= e((string) ($item['tempat'] ?? '')) ?>" placeholder="Misal: Masjid Baitul Makmur" class="input-field">
                </div>
            </div>

            <div>
                <label class="label-field" for="peserta_rapat">Ringkasan Peserta Rapat</label>
                <input id="peserta_rapat" type="text" name="peserta_rapat" value="<?= e((string) ($item['peserta_rapat'] ?? '')) ?>" placeholder="Misal: Pengurus KMM Desa dan Ketua Kelompok" class="input-field">
            </div>

            <div>
                <label class="label-field" for="agenda">Agenda Musyawarah</label>
                <textarea id="agenda" name="agenda" rows="3" class="input-field"><?= e((string) ($item['agenda'] ?? '')) ?></textarea>
            </div>

            <div>
                <label class="label-field" for="hasil">Hasil / Keputusan Musyawarah</label>
                <textarea id="hasil" name="hasil" rows="5" class="input-field"><?= e((string) ($item['hasil'] ?? '')) ?></textarea>
            </div>
        </div>

        <div class="card space-y-3 p-6">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="font-display text-lg font-semibold text-text">Daftar Hadir Peserta Musyawarah</h2>
                    <p class="text-xs text-muted">Daftar ini akan otomatis masuk ke dalam file ekspor PDF notulensi.</p>
                </div>
                <button type="button" id="btn-tambah-hadir" class="btn-secondary py-1.5 px-3 text-xs">+ Tambah Baris</button>
            </div>

            <div id="hadir-container" class="space-y-2">
                <?php if ($daftarHadir === []): ?>
                    <div class="hadir-row grid gap-2 sm:grid-cols-12 items-center">
                        <input type="text" name="hadir_nama[]" placeholder="Nama peserta" class="input-field sm:col-span-4">
                        <input type="text" name="hadir_jabatan[]" placeholder="Jabatan / Unsur" class="input-field sm:col-span-3">
                        <select name="hadir_status[]" class="input-field sm:col-span-2">
                            <option value="hadir">Hadir</option>
                            <option value="izin">Izin</option>
                            <option value="tidak_hadir">Tidak Hadir</option>
                        </select>
                        <input type="text" name="hadir_keterangan[]" placeholder="Keterangan" class="input-field sm:col-span-2">
                        <button type="button" class="btn-hapus-hadir text-xs text-rose-600 hover:underline sm:col-span-1">Hapus</button>
                    </div>
                <?php else: ?>
                    <?php foreach ($daftarHadir as $h): ?>
                        <div class="hadir-row grid gap-2 sm:grid-cols-12 items-center">
                            <input type="text" name="hadir_nama[]" value="<?= e((string) ($h['nama'] ?? '')) ?>" placeholder="Nama peserta" class="input-field sm:col-span-4">
                            <input type="text" name="hadir_jabatan[]" value="<?= e((string) ($h['jabatan'] ?? '')) ?>" placeholder="Jabatan / Unsur" class="input-field sm:col-span-3">
                            <select name="hadir_status[]" class="input-field sm:col-span-2">
                                <option value="hadir" <?= ($h['status'] ?? 'hadir') === 'hadir' ? 'selected' : '' ?>>Hadir</option>
                                <option value="izin" <?= ($h['status'] ?? '') === 'izin' ? 'selected' : '' ?>>Izin</option>
                                <option value="tidak_hadir" <?= ($h['status'] ?? '') === 'tidak_hadir' ? 'selected' : '' ?>>Tidak Hadir</option>
                            </select>
                            <input type="text" name="hadir_keterangan[]" value="<?= e((string) ($h['keterangan'] ?? '')) ?>" placeholder="Keterangan" class="input-field sm:col-span-2">
                            <button type="button" class="btn-hapus-hadir text-xs text-rose-600 hover:underline sm:col-span-1">Hapus</button>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="card space-y-3 p-6">
            <h2 class="font-display text-lg font-semibold text-text">Lampiran Dokumen</h2>
            <p class="text-xs text-muted">Mendukung JPG, PNG, WebP, PDF, DOC/DOCX, XLS/XLSX, PPT/PPTX, dan TXT (maksimal 5 MB per berkas).</p>
            <input type="file" name="lampiran[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt" class="input-field">
            <?php if (!empty($errors['lampiran'])): ?>
                <p class="mt-1 text-xs text-rose-600"><?= e($errors['lampiran']) ?></p>
            <?php endif; ?>

            <?php if ($isEdit && $lampiran !== []): ?>
                <div class="mt-3 space-y-2 border-t border-border pt-3">
                    <p class="text-xs font-semibold text-muted">Lampiran Tersimpan:</p>
                    <?php foreach ($lampiran as $lamp): ?>
                        <div class="flex items-center justify-between rounded-lg border border-border px-3 py-2 text-sm">
                            <a href="/notulensi/<?= (int) $item['id'] ?>/lampiran/<?= (int) $lamp['id'] ?>" target="_blank" class="text-primary hover:underline">
                                <?= e((string) $lamp['nama_asli']) ?>
                            </a>
                            <button type="submit" form="hapus-lampiran-<?= (int) $lamp['id'] ?>" class="text-xs text-rose-600 hover:underline">Hapus</button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="flex justify-end gap-2">
            <a href="/notulensi" class="btn-secondary">Batal</a>
            <button type="submit" class="btn-primary"><?= e($isEdit ? 'Simpan Perubahan' : 'Simpan Notulensi') ?></button>
        </div>
    </form>

    <?php if ($isEdit && $lampiran !== []): ?>
        <?php foreach ($lampiran as $lamp): ?>
            <form id="hapus-lampiran-<?= (int) $lamp['id'] ?>" method="post" action="/notulensi/<?= (int) $item['id'] ?>/lampiran/<?= (int) $lamp['id'] ?>/hapus" data-confirm data-confirm-title="Hapus lampiran?" data-confirm-text="<?= e((string) $lamp['nama_asli']) ?>" data-confirm-button="Ya, hapus">
                <?= csrf_field() ?>
            </form>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var container = document.getElementById('hadir-container');
    var btnAdd = document.getElementById('btn-tambah-hadir');
    if (!container || !btnAdd) return;

    function bindRemove(row) {
        var btn = row.querySelector('.btn-hapus-hadir');
        if (btn) {
            btn.addEventListener('click', function () {
                if (container.querySelectorAll('.hadir-row').length > 1) {
                    row.remove();
                } else {
                    row.querySelectorAll('input').forEach(function (inp) { inp.value = ''; });
                }
            });
        }
    }

    container.querySelectorAll('.hadir-row').forEach(bindRemove);

    btnAdd.addEventListener('click', function () {
        var row = document.createElement('div');
        row.className = 'hadir-row grid gap-2 sm:grid-cols-12 items-center';
        row.innerHTML =
            '<input type="text" name="hadir_nama[]" placeholder="Nama peserta" class="input-field sm:col-span-4">' +
            '<input type="text" name="hadir_jabatan[]" placeholder="Jabatan / Unsur" class="input-field sm:col-span-3">' +
            '<select name="hadir_status[]" class="input-field sm:col-span-2">' +
                '<option value="hadir">Hadir</option>' +
                '<option value="izin">Izin</option>' +
                '<option value="tidak_hadir">Tidak Hadir</option>' +
            '</select>' +
            '<input type="text" name="hadir_keterangan[]" placeholder="Keterangan" class="input-field sm:col-span-2">' +
            '<button type="button" class="btn-hapus-hadir text-xs text-rose-600 hover:underline sm:col-span-1">Hapus</button>';
        container.appendChild(row);
        bindRemove(row);
    });
});
</script>
