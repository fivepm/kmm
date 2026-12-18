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
            <h2 class="font-heading text-xl font-bold text-foreground">Shodaqoh Kas Desa</h2>
            <p class="text-xs text-[var(--color-muted-foreground)]">Ajukan shodaqoh kas secara tunai atau QRIS dan pantau konfirmasi bendahara.</p>
        </div>
        <a href="/beranda" class="btn-secondary">Beranda</a>
    </div>

    <form method="post" action="/shodaqoh" class="card space-y-4 p-5">
        <?= csrf_field() ?>
        <h2 class="font-heading text-base font-semibold text-foreground">Ajukan Shodaqoh Kas</h2>

        <div>
            <label class="label" for="p_nominal">Nominal (Rp) *</label>
            <input id="p_nominal" type="number" min="1" step="1" name="nominal" value="<?= e((string) ($input['nominal'] ?? '')) ?>" required placeholder="Contoh: 20000" class="input">
            <?php if (!empty($errors['nominal'])): ?>
                <p class="mt-1 text-xs text-destructive"><?= e($errors['nominal']) ?></p>
            <?php endif; ?>
        </div>

        <div>
            <label class="label" for="p_metode">Metode Pembayaran *</label>
            <select id="p_metode" name="metode" required class="input">
                <option value="tunai" <?= ($input['metode'] ?? 'tunai') === 'tunai' ? 'selected' : '' ?>>Tunai (diserahkan ke bendahara)</option>
                <option value="qris" <?= ($input['metode'] ?? '') === 'qris' ? 'selected' : '' ?>>QRIS</option>
            </select>
            <?php if (!empty($errors['metode'])): ?>
                <p class="mt-1 text-xs text-destructive"><?= e($errors['metode']) ?></p>
            <?php endif; ?>
        </div>

        <div id="qris-box" class="<?= ($input['metode'] ?? 'tunai') === 'qris' ? '' : 'hidden' ?> rounded-xl border border-border bg-muted p-4 text-center">
            <?php if ($qrisTersedia): ?>
                <p class="mb-2 text-xs font-medium text-foreground">Pindai QRIS berikut untuk transfer shodaqoh kas:</p>
                <img src="/qris" alt="QRIS KMM Desa" class="qr-canvas mx-auto max-h-60 rounded-lg border border-border-accent p-2">
            <?php else: ?>
                <p class="text-xs text-[var(--color-muted-foreground)]">Gambar QRIS belum diatur oleh Ketua KMM Desa.</p>
            <?php endif; ?>
        </div>

        <button type="submit" class="btn-primary w-full">Kirim Pengajuan Shodaqoh</button>
    </form>

    <div class="card p-5">
        <h2 class="font-heading text-base font-semibold text-foreground">Riwayat Pengajuan Anda</h2>
        <?php if ($riwayat === []): ?>
            <p class="mt-3 text-sm text-[var(--color-muted-foreground)]">Belum ada pengajuan shodaqoh kas.</p>
        <?php else: ?>
            <div class="mt-3 space-y-2.5">
                <?php foreach ($riwayat as $row): ?>
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-border p-3">
                        <div>
                            <p class="font-semibold text-foreground">Rp <?= number_format((int) $row['nominal'], 0, ',', '.') ?></p>
                            <p class="text-xs text-[var(--color-muted-foreground)]">
                                Metode: <span class="uppercase font-semibold"><?= e((string) $row['metode']) ?></span> &middot; <?= e((string) $row['created_at']) ?>
                            </p>
                        </div>
                        <div class="text-right">
                            <?php if ($row['status_konfirmasi'] === 'dikonfirmasi'): ?>
                                <span class="badge-success">Dikonfirmasi</span>
                            <?php elseif ($row['status_konfirmasi'] === 'ditolak'): ?>
                                <span class="badge-danger">Ditolak</span>
                            <?php else: ?>
                                <span class="badge-warning">Menunggu</span>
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
