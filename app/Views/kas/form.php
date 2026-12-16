<?php

declare(strict_types=1);

/**
 * @var string $mode
 * @var array<string, mixed> $item
 * @var array<string, string> $errors
 */

$isEdit = $mode === 'edit';
$action = $isEdit ? '/kas/' . (int) ($item['id'] ?? 0) . '/edit' : '/kas/tambah';
?>
<div class="mx-auto max-w-2xl space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="font-display text-2xl font-bold text-text"><?= e($isEdit ? 'Ubah Transaksi Kas' : 'Tambah Transaksi Kas') ?></h1>
            <p class="mt-1 text-sm text-muted">Pastikan bentuk kas (cash atau saldo) sesuai dengan mutasi sebenarnya.</p>
        </div>
        <a href="/kas" class="btn-secondary">Kembali</a>
    </div>

    <form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" class="card space-y-4 p-6">
        <?= csrf_field() ?>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label-field" for="tanggal">Tanggal *</label>
                <input id="tanggal" type="date" name="tanggal" value="<?= e((string) ($item['tanggal'] ?? date('Y-m-d'))) ?>" required class="input-field">
                <?php if (!empty($errors['tanggal'])): ?>
                    <p class="mt-1 text-xs text-rose-600"><?= e($errors['tanggal']) ?></p>
                <?php endif; ?>
            </div>

            <div>
                <label class="label-field" for="jenis">Jenis Transaksi *</label>
                <select id="jenis" name="jenis" required class="input-field">
                    <option value="masuk" <?= ($item['jenis'] ?? 'masuk') === 'masuk' ? 'selected' : '' ?>>Pemasukan (Masuk)</option>
                    <option value="keluar" <?= ($item['jenis'] ?? '') === 'keluar' ? 'selected' : '' ?>>Pengeluaran (Keluar)</option>
                </select>
                <?php if (!empty($errors['jenis'])): ?>
                    <p class="mt-1 text-xs text-rose-600"><?= e($errors['jenis']) ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label-field" for="bentuk">Bentuk Kas *</label>
                <select id="bentuk" name="bentuk" required class="input-field">
                    <option value="cash" <?= ($item['bentuk'] ?? 'cash') === 'cash' ? 'selected' : '' ?>>Cash (Uang Tunai)</option>
                    <option value="saldo" <?= ($item['bentuk'] ?? '') === 'saldo' ? 'selected' : '' ?>>Saldo (Rekening / QRIS / E-Wallet)</option>
                </select>
                <?php if (!empty($errors['bentuk'])): ?>
                    <p class="mt-1 text-xs text-rose-600"><?= e($errors['bentuk']) ?></p>
                <?php endif; ?>
            </div>

            <div>
                <label class="label-field" for="nominal">Nominal (Rp) *</label>
                <input id="nominal" type="number" min="1" step="1" name="nominal" value="<?= e((string) ($item['nominal'] ?? '')) ?>" required placeholder="Contoh: 150000" class="input-field">
                <?php if (!empty($errors['nominal'])): ?>
                    <p class="mt-1 text-xs text-rose-600"><?= e($errors['nominal']) ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div>
            <label class="label-field" for="kategori">Kategori *</label>
            <input id="kategori" type="text" maxlength="80" name="kategori" value="<?= e((string) ($item['kategori'] ?? '')) ?>" required placeholder="Misal: Konsumsi, Operasional, Infaq" class="input-field">
            <?php if (!empty($errors['kategori'])): ?>
                <p class="mt-1 text-xs text-rose-600"><?= e($errors['kategori']) ?></p>
            <?php endif; ?>
        </div>

        <div>
            <label class="label-field" for="keterangan">Keterangan</label>
            <textarea id="keterangan" name="keterangan" maxlength="255" rows="2" class="input-field" placeholder="Rincian transaksi (opsional)"><?= e((string) ($item['keterangan'] ?? '')) ?></textarea>
            <?php if (!empty($errors['keterangan'])): ?>
                <p class="mt-1 text-xs text-rose-600"><?= e($errors['keterangan']) ?></p>
            <?php endif; ?>
        </div>

        <div>
            <label class="label-field" for="bukti">Bukti Transaksi (JPG, PNG, WebP, PDF maks 5 MB)</label>
            <input id="bukti" type="file" name="bukti" accept=".jpg,.jpeg,.png,.webp,.pdf" class="input-field">
            <?php if (!empty($item['bukti_path']) && $isEdit): ?>
                <p class="mt-1 text-xs text-muted">
                    Bukti saat ini tersedia: <a href="/kas/<?= (int) $item['id'] ?>/bukti" target="_blank" class="text-primary hover:underline">Lihat berkas</a> (unggah baru untuk mengganti).
                </p>
            <?php endif; ?>
            <?php if (!empty($errors['bukti'])): ?>
                <p class="mt-1 text-xs text-rose-600"><?= e($errors['bukti']) ?></p>
            <?php endif; ?>
        </div>

        <div class="flex justify-end gap-2 pt-2">
            <a href="/kas" class="btn-secondary">Batal</a>
            <button type="submit" class="btn-primary"><?= e($isEdit ? 'Simpan Perubahan' : 'Simpan Transaksi') ?></button>
        </div>
    </form>
</div>
