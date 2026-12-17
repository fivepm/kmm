<?php

declare(strict_types=1);

/**
 * @var array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int} $daftar
 * @var array<string, string> $filters
 * @var list<string> $modulList
 */
?>
<div class="space-y-6">
    <div>
        <h2 class="font-heading text-xl font-bold text-foreground">Log Aktivitas</h2>
        <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Rekam jejak seluruh perubahan data, transaksi keuangan, notulensi, dan keamanan (append-only).</p>
    </div>

    <div class="card p-5">
        <form method="get" action="/log" class="grid gap-3 md:grid-cols-6">
            <div>
                <label class="label" for="l_modul">Modul</label>
                <select id="l_modul" name="modul" class="input">
                    <option value="">Semua Modul</option>
                    <?php foreach ($modulList as $m): ?>
                        <option value="<?= e($m) ?>" <?= $filters['modul'] === $m ? 'selected' : '' ?>><?= e($m) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="label" for="l_aksi">Aksi</label>
                <input id="l_aksi" type="text" name="aksi" value="<?= e($filters['aksi']) ?>" placeholder="create, update..." class="input">
            </div>
            <div>
                <label class="label" for="l_pelaku">Pelaku</label>
                <input id="l_pelaku" type="text" name="pelaku" value="<?= e($filters['pelaku']) ?>" placeholder="Nama pelaku..." class="input">
            </div>
            <div>
                <label class="label" for="l_dari">Dari Tanggal</label>
                <input id="l_dari" type="date" name="dari" value="<?= e($filters['dari']) ?>" class="input">
            </div>
            <div>
                <label class="label" for="l_sampai">Sampai Tanggal</label>
                <input id="l_sampai" type="date" name="sampai" value="<?= e($filters['sampai']) ?>" class="input">
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="btn-primary w-full">Filter</button>
                <a href="/log" class="btn-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="card overflow-hidden p-0">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-muted text-left text-xs font-semibold text-[var(--color-muted-foreground)]">
                    <tr>
                        <th class="px-4 py-3">Waktu</th>
                        <th class="px-4 py-3">Pelaku</th>
                        <th class="px-4 py-3">Modul / Aksi</th>
                        <th class="px-4 py-3">Keterangan</th>
                        <th class="px-4 py-3">Data Lama &amp; Baru</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <?php if ($daftar['items'] === []): ?>
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-[var(--color-muted-foreground)]">Belum ada catatan log yang cocok.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($daftar['items'] as $row): ?>
                            <tr class="align-top hover:bg-muted/50">
                                <td class="whitespace-nowrap px-4 py-3 text-xs text-[var(--color-muted-foreground)]">
                                    <?= e((string) $row['created_at']) ?>
                                    <?php if (!empty($row['ip'])): ?>
                                        <span class="block text-[11px]">IP: <?= e((string) $row['ip']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="font-medium text-foreground"><?= e((string) $row['actor_nama']) ?></span>
                                    <span class="block text-xs text-[var(--color-muted-foreground)]"><?= e((string) $row['actor_type']) ?><?= !empty($row['actor_role']) ? ' (' . e((string) $row['actor_role']) . ')' : '' ?></span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <span class="badge-info"><?= e((string) $row['modul']) ?></span>
                                    <span class="mt-1 block text-xs font-semibold text-foreground"><?= e((string) $row['aksi']) ?></span>
                                    <?php if (!empty($row['entitas'])): ?>
                                        <span class="block text-[11px] text-[var(--color-muted-foreground)]"><?= e((string) $row['entitas']) ?>#<?= (int) ($row['entitas_id'] ?? 0) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 text-foreground"><?= e((string) ($row['keterangan'] ?? '-')) ?></td>
                                <td class="px-4 py-3">
                                    <?php if (!empty($row['data_lama']) || !empty($row['data_baru'])): ?>
                                        <details class="text-xs">
                                            <summary class="cursor-pointer font-medium text-primary hover:underline">Lihat Perubahan</summary>
                                            <div class="mt-2 space-y-2">
                                                <?php if (!empty($row['data_lama'])): ?>
                                                    <div>
                                                        <span class="font-semibold text-destructive">Lama:</span>
                                                        <pre class="mt-0.5 max-w-md overflow-x-auto rounded bg-muted p-2 text-[11px] text-foreground"><?= e(json_encode(json_decode((string) $row['data_lama'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: (string) $row['data_lama']) ?></pre>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if (!empty($row['data_baru'])): ?>
                                                    <div>
                                                        <span class="font-semibold text-primary">Baru:</span>
                                                        <pre class="mt-0.5 max-w-md overflow-x-auto rounded bg-muted p-2 text-[11px] text-foreground"><?= e(json_encode(json_decode((string) $row['data_baru'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: (string) $row['data_baru']) ?></pre>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </details>
                                    <?php else: ?>
                                        <span class="text-xs text-[var(--color-muted-foreground)]">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($daftar['total_pages'] > 1): ?>
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border px-4 py-3 text-sm">
                <span class="text-[var(--color-muted-foreground)]">Halaman <?= $daftar['page'] ?> dari <?= $daftar['total_pages'] ?> (<?= $daftar['total'] ?> log)</span>
                <div class="flex gap-2">
                    <?php if ($daftar['page'] > 1): ?>
                        <a href="/log?<?= e(http_build_query(array_merge($filters, ['page' => $daftar['page'] - 1]))) ?>" class="btn-secondary">Sebelumnya</a>
                    <?php endif; ?>
                    <?php if ($daftar['page'] < $daftar['total_pages']): ?>
                        <a href="/log?<?= e(http_build_query(array_merge($filters, ['page' => $daftar['page'] + 1]))) ?>" class="btn-secondary">Berikutnya</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
