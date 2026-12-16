<?php

declare(strict_types=1);

/**
 * @var array<string, mixed> $peserta
 * @var int $saldo
 * @var list<array<string, mixed>> $riwayat
 * @var bool $canWrite
 */
?>
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="font-display text-2xl font-bold text-text">Riwayat Tabungan: <?= e((string) $peserta['nama']) ?></h1>
            <p class="mt-1 text-sm text-muted">Kelompok: <?= e((string) $peserta['kelompok_nama']) ?></p>
        </div>
        <a href="/tabungan" class="btn-secondary">Kembali ke Rekap</a>
    </div>

    <div class="card border-primary/30 bg-primary/5 p-5">
        <p class="text-xs font-semibold uppercase tracking-wide text-primary">Saldo Saat Ini</p>
        <p class="mt-2 font-display text-2xl font-bold text-text">Rp <?= number_format($saldo, 0, ',', '.') ?></p>
    </div>

    <?php if ($canWrite): ?>
        <div class="card p-5">
            <h2 class="font-display text-lg font-semibold text-text">Tambah Transaksi</h2>
            <form method="post" action="/tabungan" class="mt-4 grid gap-3 sm:grid-cols-5">
                <?= csrf_field() ?>
                <input type="hidden" name="peserta_id" value="<?= (int) $peserta['id'] ?>">
                <input type="hidden" name="redirect_to" value="riwayat">
                <div>
                    <label class="label-field" for="r_tanggal">Tanggal *</label>
                    <input id="r_tanggal" type="date" name="tanggal" value="<?= e(date('Y-m-d')) ?>" required class="input-field">
                </div>
                <div>
                    <label class="label-field" for="r_jenis">Jenis *</label>
                    <select id="r_jenis" name="jenis" required class="input-field">
                        <option value="setor">Setor (+)</option>
                        <option value="tarik">Tarik (-)</option>
                    </select>
                </div>
                <div>
                    <label class="label-field" for="r_nominal">Nominal (Rp) *</label>
                    <input id="r_nominal" type="number" min="1" step="1" name="nominal" required class="input-field">
                </div>
                <div>
                    <label class="label-field" for="r_keterangan">Keterangan</label>
                    <input id="r_keterangan" type="text" maxlength="255" name="keterangan" class="input-field">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="btn-primary w-full">Simpan</button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-subtle text-left text-xs font-semibold uppercase tracking-wide text-muted">
                    <tr>
                        <th class="px-4 py-3">Tanggal</th>
                        <th class="px-4 py-3">Jenis</th>
                        <th class="px-4 py-3 text-right">Nominal</th>
                        <th class="px-4 py-3">Keterangan</th>
                        <th class="px-4 py-3">Dicatat Oleh</th>
                        <?php if ($canWrite): ?>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <?php if ($riwayat === []): ?>
                        <tr>
                            <td colspan="<?= $canWrite ? 6 : 5 ?>" class="px-4 py-8 text-center text-muted">Belum ada transaksi tabungan.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($riwayat as $row): ?>
                            <tr class="hover:bg-surface-subtle/60">
                                <td class="whitespace-nowrap px-4 py-3 text-text"><?= e((string) $row['tanggal']) ?></td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <?php if ($row['jenis'] === 'setor'): ?>
                                        <span class="badge bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">Setor</span>
                                    <?php else: ?>
                                        <span class="badge bg-rose-100 text-rose-800 dark:bg-rose-900/40 dark:text-rose-300">Tarik</span>
                                    <?php endif; ?>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-semibold <?= $row['jenis'] === 'setor' ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' ?>">
                                    <?= $row['jenis'] === 'setor' ? '+' : '-' ?>Rp <?= number_format((int) $row['nominal'], 0, ',', '.') ?>
                                </td>
                                <td class="px-4 py-3 text-muted"><?= e((string) ($row['keterangan'] ?? '-')) ?></td>
                                <td class="px-4 py-3 text-muted"><?= e((string) ($row['created_by_nama'] ?? '-')) ?></td>
                                <?php if ($canWrite): ?>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <details class="inline-block text-left">
                                            <summary class="cursor-pointer text-primary hover:underline inline">Ubah</summary>
                                            <form method="post" action="/tabungan/<?= (int) $row['id'] ?>/edit" class="mt-2 flex flex-wrap items-center gap-2 rounded-lg border border-border bg-card p-2">
                                                <?= csrf_field() ?>
                                                <input type="date" name="tanggal" value="<?= e((string) $row['tanggal']) ?>" required class="input-field py-1 text-xs">
                                                <select name="jenis" class="input-field py-1 text-xs">
                                                    <option value="setor" <?= $row['jenis'] === 'setor' ? 'selected' : '' ?>>Setor</option>
                                                    <option value="tarik" <?= $row['jenis'] === 'tarik' ? 'selected' : '' ?>>Tarik</option>
                                                </select>
                                                <input type="number" min="1" name="nominal" value="<?= (int) $row['nominal'] ?>" required class="input-field w-28 py-1 text-xs">
                                                <input type="text" name="keterangan" value="<?= e((string) ($row['keterangan'] ?? '')) ?>" placeholder="Keterangan" class="input-field w-36 py-1 text-xs">
                                                <button type="submit" class="btn-primary py-1 px-2.5 text-xs">Simpan</button>
                                            </form>
                                        </details>
                                        <form method="post" action="/tabungan/<?= (int) $row['id'] ?>/hapus" class="inline ml-2" data-confirm data-confirm-title="Hapus transaksi tabungan?" data-confirm-text="Penghapusan ditolak jika menyebabkan saldo peserta menjadi negatif." data-confirm-button="Ya, hapus">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="text-rose-600 hover:underline dark:text-rose-400">Hapus</button>
                                        </form>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
