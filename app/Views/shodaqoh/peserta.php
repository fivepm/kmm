<?php

declare(strict_types=1);

/**
 * @var list<array<string, mixed>> $riwayat
 * @var bool $qrisTersedia
 * @var array<string, string> $errors
 * @var array<string, mixed> $input
 */
?>
<div class="space-y-5 pb-6">
    <div class="flex items-center justify-between gap-3">
        <div>
            <h1 class="font-display text-xl font-bold text-text">Shodaqoh Kas Desa</h1>
            <p class="text-xs text-muted">Ajukan shodaqoh kas secara tunai atau QRIS dan pantau konfirmasi bendahara.</p>
        </div>
        <a href="/beranda" class="btn-secondary py-1.5 px-3 text-xs">Beranda</a>
    </div>

    <form method="post" action="/shodaqoh" class="card space-y-4 p-5">
        <?= csrf_field() ?>
        <h2 class="font-display text-base font-semibold text-text">Ajukan Shodaqoh Kas</h2>

        <div>
            <label class="label-field" for="p_nominal">Nominal (Rp) *</label>
            <input id="p_nominal" type="number" min="1" step="1" name="nominal" value="<?= e((string) ($input['nominal'] ?? '')) ?>" required placeholder="Contoh: 20000" class="input-field">
            <?php if (!empty($errors['nominal'])): ?>
                <p class="mt-1 text-xs text-rose-600"><?= e($errors['nominal']) ?></p>
            <?php endif; ?>
        </div>

        <div>
            <label class="label-field" for="p_metode">Metode Pembayaran *</label>
            <select id="p_metode" name="metode" required class="input-field">
                <option value="tunai" <?= ($input['metode'] ?? 'tunai') === 'tunai' ? 'selected' : '' ?>>Tunai (diserahkan ke bendahara)</option>
                <option value="qris" <?= ($input['metode'] ?? '') === 'qris' ? 'selected' : '' ?>>QRIS</option>
            </select>
            <?php if (!empty($errors['metode'])): ?>
                <p class="mt-1 text-xs text-rose-600"><?= e($errors['metode']) ?></p>
            <?php endif; ?>
        </div>

        <div id="qris-box" class="<?= ($input['metode'] ?? 'tunai') === 'qris' ? '' : 'hidden' ?> rounded-xl border border-border bg-surface-subtle p-4 text-center">
            <?php if ($qrisTersedia): ?>
                <p class="mb-2 text-xs font-medium text-text">Pindai QRIS berikut untuk transfer shodaqoh kas:</p>
                <img src="/qris" alt="QRIS KMM Desa" class="mx-auto max-h-60 rounded-lg border border-border bg-white p-2">
            <?php else: ?>
                <p class="text-xs text-muted">Gambar QRIS belum diatur oleh Ketua KMM Desa.</p>
            <?php endif; ?>
        </div>

        <button type="submit" class="btn-primary w-full">Kirim Pengajuan Shodaqoh</button>
    </form>

    <div class="card p-5">
        <h2 class="font-display text-base font-semibold text-text">Riwayat Pengajuan Anda</h2>
        <?php if ($riwayat === []): ?>
            <p class="mt-3 text-sm text-muted">Belum ada pengajuan shodaqoh kas.</p>
        <?php else: ?>
            <div class="mt-3 space-y-2.5">
                <?php foreach ($riwayat as $row): ?>
                    <div class="flex items-center justify-between rounded-xl border border-border p-3">
                        <div>
                            <p class="font-semibold text-text">Rp <?= number_format((int) $row['nominal'], 0, ',', '.') ?></p>
                            <p class="text-xs text-muted">
                                Metode: <span class="uppercase font-semibold"><?= e((string) $row['metode']) ?></span> &middot; <?= e((string) $row['created_at']) ?>
                            </p>
                        </div>
                        <div class="text-right">
                            <?php if ($row['status_konfirmasi'] === 'dikonfirmasi'): ?>
                                <span class="badge bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">Dikonfirmasi</span>
                            <?php elseif ($row['status_konfirmasi'] === 'ditolak'): ?>
                                <span class="badge bg-rose-100 text-rose-800 dark:bg-rose-900/40 dark:text-rose-300">Ditolak</span>
                            <?php else: ?>
                                <span class="badge bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">Menunggu</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var sel = document.getElementById('p_metode');
    var box = document.getElementById('qris-box');
    if (sel && box) {
        sel.addEventListener('change', function () {
            box.classList.toggle('hidden', sel.value !== 'qris');
        });
    }
});
</script>
