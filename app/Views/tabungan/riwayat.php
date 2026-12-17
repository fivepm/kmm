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
            <h2 class="font-heading text-xl font-bold text-foreground">Riwayat Tabungan: <?= e((string) $peserta['nama']) ?></h2>
            <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Kelompok: <?= e((string) $peserta['kelompok_nama']) ?></p>
        </div>
        <a href="/tabungan" class="btn-secondary">Kembali ke Rekap</a>
    </div>

    <div class="card border-primary/30 bg-primary-soft/50 p-5">
        <p class="text-xs font-semibold text-primary">Saldo Saat Ini</p>
        <p class="mt-2 font-heading text-2xl font-bold text-foreground">Rp <?= number_format($saldo, 0, ',', '.') ?></p>
    </div>

    <?php if ($canWrite): ?>
        <div class="card p-5">
            <h2 class="font-heading text-lg font-semibold text-foreground">Tambah Transaksi</h2>
            <form method="post" action="/tabungan" class="mt-4 grid gap-3 sm:grid-cols-5">
                <?= csrf_field() ?>
                <input type="hidden" name="peserta_id" value="<?= (int) $peserta['id'] ?>">
                <input type="hidden" name="redirect_to" value="riwayat">
                <div>
                    <label class="label" for="r_tanggal">Tanggal *</label>
                    <input id="r_tanggal" type="date" name="tanggal" value="<?= e(date('Y-m-d')) ?>" required class="input">
                </div>
                <div>
                    <label class="label" for="r_jenis">Jenis *</label>
                    <select id="r_jenis" name="jenis" required class="input">
                        <option value="setor">Setor (+)</option>
                        <option value="tarik">Tarik (-)</option>
                    </select>
                </div>
                <div>
                    <label class="label" for="r_nominal">Nominal (Rp) *</label>
                    <input id="r_nominal" type="number" min="1" step="1" name="nominal" required class="input">
                </div>
                <div>
                    <label class="label" for="r_keterangan">Keterangan</label>
                    <input id="r_keterangan" type="text" maxlength="255" name="keterangan" class="input">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="btn-primary w-full">Simpan</button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <div class="card overflow-hidden p-0">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-muted text-left text-xs font-semibold text-[var(--color-muted-foreground)]">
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
                            <td colspan="<?= $canWrite ? 6 : 5 ?>" class="px-4 py-8 text-center text-[var(--color-muted-foreground)]">Belum ada transaksi tabungan.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($riwayat as $row): ?>
                            <tr class="hover:bg-muted/50">
                                <td class="whitespace-nowrap px-4 py-3 text-foreground"><?= e((string) $row['tanggal']) ?></td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <?php if ($row['jenis'] === 'setor'): ?>
                                        <span class="badge-success">Setor</span>
                                    <?php else: ?>
                                        <span class="badge-danger">Tarik</span>
                                    <?php endif; ?>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-semibold <?= $row['jenis'] === 'setor' ? 'text-primary' : 'text-destructive' ?>">
                                    <?= $row['jenis'] === 'setor' ? '+' : '-' ?>Rp <?= number_format((int) $row['nominal'], 0, ',', '.') ?>
                                </td>
                                <td class="px-4 py-3 text-[var(--color-muted-foreground)]"><?= e((string) ($row['keterangan'] ?? '-')) ?></td>
                                <td class="px-4 py-3 text-[var(--color-muted-foreground)]"><?= e((string) ($row['created_by_nama'] ?? '-')) ?></td>
                                <?php if ($canWrite): ?>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <details class="inline-block text-left">
                                            <summary class="inline-flex min-h-touch cursor-pointer items-center text-primary hover:underline">Ubah</summary>
                                            <form method="post" action="/tabungan/<?= (int) $row['id'] ?>/edit" class="mt-2 flex flex-wrap items-center gap-2 rounded-lg border border-border bg-card p-2">
                                                <?= csrf_field() ?>
                                                <input type="date" name="tanggal" value="<?= e((string) $row['tanggal']) ?>" required class="input text-xs">
                                                <select name="jenis" class="input text-xs">
                                                    <option value="setor" <?= $row['jenis'] === 'setor' ? 'selected' : '' ?>>Setor</option>
                                                    <option value="tarik" <?= $row['jenis'] === 'tarik' ? 'selected' : '' ?>>Tarik</option>
                                                </select>
                                                <input type="number" min="1" name="nominal" value="<?= (int) $row['nominal'] ?>" required class="input w-28 text-xs">
                                                <input type="text" name="keterangan" value="<?= e((string) ($row['keterangan'] ?? '')) ?>" placeholder="Keterangan" class="input w-36 text-xs">
                                                <button type="submit" class="btn-primary text-xs">Simpan</button>
                                            </form>
                                        </details>
                                        <form method="post" action="/tabungan/<?= (int) $row['id'] ?>/hapus" class="ml-2 inline" data-confirm data-confirm-title="Hapus transaksi tabungan?" data-confirm-text="Penghapusan ditolak jika menyebabkan saldo muda-mudi menjadi negatif." data-confirm-button="Ya, hapus">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="inline-flex min-h-touch items-center text-destructive hover:underline">Hapus</button>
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
