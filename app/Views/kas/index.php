<?php

declare(strict_types=1);

/**
 * @var array{cash: int, saldo: int, total: int} $saldo
 * @var array<string, int> $rekap
 * @var array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int} $daftar
 * @var array<string, string> $filters
 * @var bool $canWrite
 */

$queryBase = http_build_query($filters);
?>
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="font-heading text-xl font-bold text-foreground">Kas KMM Desa</h2>
            <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Catatan pemasukan, pengeluaran, dan saldo terpisah per bentuk (cash &amp; saldo).</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="/kas/ekspor?<?= e($queryBase) ?>" class="btn-secondary">
                Ekspor CSV
            </a>
            <?php if ($canWrite): ?>
                <a href="/kas/tambah" class="btn-primary">
                    + Tambah Transaksi
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        <div class="card p-5">
            <p class="text-xs font-semibold text-[var(--color-muted-foreground)]">Saldo Cash (Tunai)</p>
            <p class="mt-2 font-heading text-2xl font-bold text-foreground">Rp <?= number_format($saldo['cash'], 0, ',', '.') ?></p>
        </div>
        <div class="card p-5">
            <p class="text-xs font-semibold text-[var(--color-muted-foreground)]">Saldo Non-Tunai (Saldo)</p>
            <p class="mt-2 font-heading text-2xl font-bold text-primary">Rp <?= number_format($saldo['saldo'], 0, ',', '.') ?></p>
        </div>
        <div class="card border-primary/30 bg-primary-soft/50 p-5">
            <p class="text-xs font-semibold text-primary">Total Saldo Kas</p>
            <p class="mt-2 font-heading text-2xl font-bold text-foreground">Rp <?= number_format($saldo['total'], 0, ',', '.') ?></p>
        </div>
    </div>

    <div class="card p-5">
        <form method="get" action="/kas" class="grid gap-3 md:grid-cols-6">
            <div>
                <label class="label" for="periode">Periode</label>
                <select id="periode" name="periode" class="input">
                    <option value="bulanan" <?= $filters['periode'] === 'bulanan' ? 'selected' : '' ?>>Bulanan</option>
                    <option value="harian" <?= $filters['periode'] === 'harian' ? 'selected' : '' ?>>Harian</option>
                    <option value="rentang" <?= $filters['periode'] === 'rentang' ? 'selected' : '' ?>>Rentang Tanggal</option>
                    <option value="semua" <?= $filters['periode'] === 'semua' ? 'selected' : '' ?>>Semua Waktu</option>
                </select>
            </div>
            <div>
                <label class="label" for="bulan">Bulan</label>
                <input id="bulan" type="month" name="bulan" value="<?= e($filters['bulan']) ?>" class="input">
            </div>
            <div>
                <label class="label" for="tanggal">Tanggal (Harian)</label>
                <input id="tanggal" type="date" name="tanggal" value="<?= e($filters['tanggal']) ?>" class="input">
            </div>
            <div>
                <label class="label" for="dari">Dari (Rentang)</label>
                <input id="dari" type="date" name="dari" value="<?= e($filters['dari']) ?>" class="input">
            </div>
            <div>
                <label class="label" for="sampai">Sampai (Rentang)</label>
                <input id="sampai" type="date" name="sampai" value="<?= e($filters['sampai']) ?>" class="input">
            </div>
            <div>
                <label class="label" for="jenis">Jenis</label>
                <select id="jenis" name="jenis" class="input">
                    <option value="">Semua</option>
                    <option value="masuk" <?= $filters['jenis'] === 'masuk' ? 'selected' : '' ?>>Masuk</option>
                    <option value="keluar" <?= $filters['jenis'] === 'keluar' ? 'selected' : '' ?>>Keluar</option>
                </select>
            </div>
            <div>
                <label class="label" for="bentuk">Bentuk</label>
                <select id="bentuk" name="bentuk" class="input">
                    <option value="">Semua</option>
                    <option value="cash" <?= $filters['bentuk'] === 'cash' ? 'selected' : '' ?>>Cash</option>
                    <option value="saldo" <?= $filters['bentuk'] === 'saldo' ? 'selected' : '' ?>>Saldo</option>
                </select>
            </div>
            <div class="md:col-span-3">
                <label class="label" for="q">Cari Kategori / Keterangan</label>
                <input id="q" type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Misal: konsumsi, shodaqoh..." class="input">
            </div>
            <div class="flex items-end gap-2 md:col-span-2">
                <button type="submit" class="btn-primary w-full">Terapkan Filter</button>
                <a href="/kas" class="btn-secondary">Reset</a>
            </div>
        </form>

        <div class="mt-4 grid gap-3 border-t border-border pt-4 text-sm sm:grid-cols-3">
            <div class="rounded-lg bg-muted px-3 py-2">
                <span class="text-[var(--color-muted-foreground)]">Pemasukan Periode:</span>
                <strong class="ml-1 text-primary">Rp <?= number_format($rekap['total_masuk'], 0, ',', '.') ?></strong>
                <span class="block text-xs text-[var(--color-muted-foreground)]">Cash: Rp <?= number_format($rekap['masuk_cash'], 0, ',', '.') ?> | Saldo: Rp <?= number_format($rekap['masuk_saldo'], 0, ',', '.') ?></span>
            </div>
            <div class="rounded-lg bg-muted px-3 py-2">
                <span class="text-[var(--color-muted-foreground)]">Pengeluaran Periode:</span>
                <strong class="ml-1 text-destructive">Rp <?= number_format($rekap['total_keluar'], 0, ',', '.') ?></strong>
                <span class="block text-xs text-[var(--color-muted-foreground)]">Cash: Rp <?= number_format($rekap['keluar_cash'], 0, ',', '.') ?> | Saldo: Rp <?= number_format($rekap['keluar_saldo'], 0, ',', '.') ?></span>
            </div>
            <div class="rounded-lg bg-muted px-3 py-2">
                <span class="text-[var(--color-muted-foreground)]">Selisih Periode:</span>
                <strong class="ml-1 text-foreground">Rp <?= number_format($rekap['netto'], 0, ',', '.') ?></strong>
            </div>
        </div>
    </div>

    <div class="card overflow-hidden p-0">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-muted text-left text-xs font-semibold text-[var(--color-muted-foreground)]">
                    <tr>
                        <th class="px-4 py-3">Tanggal</th>
                        <th class="px-4 py-3">Jenis</th>
                        <th class="px-4 py-3">Bentuk</th>
                        <th class="px-4 py-3">Kategori</th>
                        <th class="px-4 py-3 text-right">Nominal</th>
                        <th class="px-4 py-3">Keterangan</th>
                        <th class="px-4 py-3">Bukti</th>
                        <?php if ($canWrite): ?>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <?php if ($daftar['items'] === []): ?>
                        <tr>
                            <td colspan="<?= $canWrite ? 8 : 7 ?>" class="px-4 py-8 text-center text-[var(--color-muted-foreground)]">
                                Belum ada transaksi kas pada filter ini.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($daftar['items'] as $row): ?>
                            <tr class="hover:bg-muted/50">
                                <td class="whitespace-nowrap px-4 py-3 text-foreground"><?= e((string) $row['tanggal']) ?></td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <?php if ($row['jenis'] === 'masuk'): ?>
                                        <span class="badge-success">Masuk</span>
                                    <?php else: ?>
                                        <span class="badge-danger">Keluar</span>
                                    <?php endif; ?>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 uppercase text-xs font-semibold text-[var(--color-muted-foreground)]">
                                    <?= e((string) $row['bentuk']) ?>
                                </td>
                                <td class="px-4 py-3 font-medium text-foreground">
                                    <?= e((string) $row['kategori']) ?>
                                    <?php if (($row['sumber'] ?? '') === 'shodaqoh_kas'): ?>
                                        <span class="ml-1 badge-info">Shodaqoh</span>
                                    <?php endif; ?>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-semibold <?= $row['jenis'] === 'masuk' ? 'text-primary' : 'text-destructive' ?>">
                                    <?= $row['jenis'] === 'masuk' ? '+' : '-' ?>Rp <?= number_format((int) $row['nominal'], 0, ',', '.') ?>
                                </td>
                                <td class="px-4 py-3 text-[var(--color-muted-foreground)]"><?= e((string) ($row['keterangan'] ?? '-')) ?></td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <?php if (!empty($row['bukti_path'])): ?>
                                        <a href="/kas/<?= (int) $row['id'] ?>/bukti" target="_blank" class="inline-flex min-h-touch items-center text-primary hover:underline">Lihat</a>
                                    <?php else: ?>
                                        <span class="text-[var(--color-muted-foreground)]">-</span>
                                    <?php endif; ?>
                                </td>
                                <?php if ($canWrite): ?>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <div class="inline-flex items-center gap-3">
                                            <a href="/kas/<?= (int) $row['id'] ?>/edit" class="inline-flex min-h-touch items-center text-primary hover:underline">Ubah</a>
                                            <form method="post" action="/kas/<?= (int) $row['id'] ?>/hapus" data-confirm data-confirm-title="Hapus transaksi kas?" data-confirm-text="Transaksi akan dihapus dari perhitungan saldo dan dicatat di log aktivitas." data-confirm-button="Ya, hapus">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="inline-flex min-h-touch items-center text-destructive hover:underline">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($daftar['total_pages'] > 1): ?>
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border px-4 py-3 text-sm">
                <span class="text-[var(--color-muted-foreground)]">Halaman <?= $daftar['page'] ?> dari <?= $daftar['total_pages'] ?> (<?= $daftar['total'] ?> transaksi)</span>
                <div class="flex gap-2">
                    <?php if ($daftar['page'] > 1): ?>
                        <a href="/kas?<?= e(http_build_query(array_merge($filters, ['page' => $daftar['page'] - 1]))) ?>" class="btn-secondary">Sebelumnya</a>
                    <?php endif; ?>
                    <?php if ($daftar['page'] < $daftar['total_pages']): ?>
                        <a href="/kas?<?= e(http_build_query(array_merge($filters, ['page' => $daftar['page'] + 1]))) ?>" class="btn-secondary">Berikutnya</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
