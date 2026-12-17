<?php

declare(strict_types=1);

/**
 * @var int $saldo
 * @var list<array<string, mixed>> $riwayat
 */
?>
<div class="space-y-5 pb-6">
    <div>
        <h2 class="font-heading text-xl font-bold text-foreground">Tabungan Saya</h2>
        <p class="text-xs text-[var(--color-muted-foreground)]">Saldo dan riwayat setoran/penarikan tabungan Anda.</p>
    </div>

    <div class="card border-primary/30 bg-primary-soft/50 p-5">
        <p class="text-xs font-semibold text-primary">Saldo Tabungan Saat Ini</p>
        <p class="mt-1 font-heading text-2xl font-bold text-foreground">Rp <?= number_format($saldo, 0, ',', '.') ?></p>
    </div>

    <div class="card p-5">
        <h2 class="font-heading text-base font-semibold text-foreground">Riwayat Transaksi</h2>
        <?php if ($riwayat === []): ?>
            <p class="mt-3 text-sm text-[var(--color-muted-foreground)]">Belum ada transaksi tabungan.</p>
        <?php else: ?>
            <div class="mt-3 space-y-2.5">
                <?php foreach ($riwayat as $row): ?>
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-border p-3">
                        <div class="min-w-0">
                            <p class="font-medium text-foreground"><?= e((string) ($row['keterangan'] ?: ($row['jenis'] === 'setor' ? 'Setoran Tabungan' : 'Penarikan Tabungan'))) ?></p>
                            <p class="text-xs text-[var(--color-muted-foreground)]"><?= e((string) $row['tanggal']) ?></p>
                        </div>
                        <div class="shrink-0 text-right">
                            <p class="font-bold <?= $row['jenis'] === 'setor' ? 'text-primary' : 'text-destructive' ?>">
                                <?= $row['jenis'] === 'setor' ? '+' : '-' ?>Rp <?= number_format((int) $row['nominal'], 0, ',', '.') ?>
                            </p>
                            <span class="text-xs text-[var(--color-muted-foreground)]"><?= e(ucfirst((string) $row['jenis'])) ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
