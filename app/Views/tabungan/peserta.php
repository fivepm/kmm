<?php

declare(strict_types=1);

/**
 * @var int $saldo
 * @var list<array<string, mixed>> $riwayat
 */
?>
<div class="space-y-5 pb-6">
    <div>
        <h1 class="font-display text-xl font-bold text-text">Tabungan Saya</h1>
        <p class="text-xs text-muted">Saldo dan riwayat setoran/penarikan tabungan Anda.</p>
    </div>

    <div class="card border-primary/30 bg-primary/5 p-5">
        <p class="text-xs font-semibold uppercase tracking-wide text-primary">Saldo Tabungan Saat Ini</p>
        <p class="mt-1 font-display text-2xl font-bold text-text">Rp <?= number_format($saldo, 0, ',', '.') ?></p>
    </div>

    <div class="card p-5">
        <h2 class="font-display text-base font-semibold text-text">Riwayat Transaksi</h2>
        <?php if ($riwayat === []): ?>
            <p class="mt-3 text-sm text-muted">Belum ada transaksi tabungan.</p>
        <?php else: ?>
            <div class="mt-3 space-y-2.5">
                <?php foreach ($riwayat as $row): ?>
                    <div class="flex items-center justify-between rounded-xl border border-border p-3">
                        <div>
                            <p class="font-medium text-text"><?= e((string) ($row['keterangan'] ?: ($row['jenis'] === 'setor' ? 'Setoran Tabungan' : 'Penarikan Tabungan'))) ?></p>
                            <p class="text-xs text-muted"><?= e((string) $row['tanggal']) ?></p>
                        </div>
                        <div class="text-right">
                            <p class="font-bold <?= $row['jenis'] === 'setor' ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' ?>">
                                <?= $row['jenis'] === 'setor' ? '+' : '-' ?>Rp <?= number_format((int) $row['nominal'], 0, ',', '.') ?>
                            </p>
                            <span class="text-[11px] uppercase text-muted"><?= e((string) $row['jenis']) ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
