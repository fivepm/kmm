<?php

declare(strict_types=1);

/** @var array<int, array<string, mixed>> $rows */
/** @var array<string, string> $filter */
/** @var bool $bisaTulis */
/** @var bool $bisaUbah */
/** @var bool $bisaPresensi */

$statusBadge = static function (string $status): string {
    return match ($status) {
        'terbuka' => '<span class="badge-success">Terbuka</span>',
        'ditutup' => '<span class="badge-muted">Ditutup</span>',
        default => '<span class="badge-warning">Draft</span>',
    };
};
?>
<div class="space-y-6">
    <section class="card">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-4">
                <span class="icon-tile"><?= icon_svg('calendar') ?></span>
                <div>
                    <p class="eyebrow">Pengajian</p>
                    <h2 class="mt-0.5 font-heading text-xl font-bold">Jadwal Pengajian Rutin</h2>
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                        <?= e((string) count($rows)) ?> jadwal terdaftar. Setiap jadwal otomatis memiliki 1 sesi presensi.
                    </p>
                </div>
            </div>
            <?php if ($bisaTulis): ?>
                <a href="/event/rutin/tambah" class="btn-primary shrink-0">
                    <?= icon_svg('calendar', 'h-4 w-4') ?>
                    Tambah Jadwal
                </a>
            <?php endif; ?>
        </div>
    </section>

    <section class="card">
        <form method="get" action="/event/rutin" class="grid gap-3 sm:grid-cols-3">
            <div>
                <label for="q" class="label">Cari judul / lokasi</label>
                <input id="q" name="q" type="text" class="input" placeholder="Ketik kata kunci..."
                       value="<?= e($filter['q'] ?? '') ?>">
            </div>
            <div>
                <label for="status" class="label">Status</label>
                <select id="status" name="status" class="input">
                    <option value="">Semua status</option>
                    <option value="draft" <?= ($filter['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Draft</option>
                    <option value="terbuka" <?= ($filter['status'] ?? '') === 'terbuka' ? 'selected' : '' ?>>Terbuka</option>
                    <option value="ditutup" <?= ($filter['status'] ?? '') === 'ditutup' ? 'selected' : '' ?>>Ditutup</option>
                </select>
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="btn-secondary">Filter</button>
                <a href="/event/rutin" class="btn-secondary">Reset</a>
            </div>
        </form>
    </section>

    <section class="card overflow-hidden p-0">
        <div class="border-b border-border p-4">
            <h3 class="font-heading text-base font-semibold">Daftar jadwal</h3>
        </div>

        <?php if ($rows === []): ?>
            <div class="p-6">
                <div class="callout">
                    <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                    <span>Belum ada jadwal pengajian rutin yang sesuai filter.</span>
                </div>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-sm">
                    <thead class="bg-muted text-[var(--color-muted-foreground)]">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-semibold">Judul &amp; Lokasi</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Waktu Pelaksanaan</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Target</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Status</th>
                            <th scope="col" class="px-4 py-3 text-right font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <?php foreach ($rows as $row): ?>
                            <?php
                            $id = (int) $row['id'];
                            $status = (string) ($row['status'] ?? 'draft');
                            ?>
                            <tr class="hover:bg-muted/40">
                                <td class="px-4 py-3">
                                    <a href="/event/rutin/<?= e((string) $id) ?>" class="font-semibold text-primary hover:underline">
                                        <?= e((string) $row['judul']) ?>
                                    </a>
                                    <?php if (!empty($row['lokasi'])): ?>
                                        <p class="mt-0.5 text-xs text-[var(--color-muted-foreground)]"><?= e((string) $row['lokasi']) ?></p>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 text-xs">
                                    <div>Mulai: <span class="font-medium"><?= e(date('d M Y H:i', strtotime((string) $row['mulai_at']))) ?></span></div>
                                    <div>Selesai: <span class="font-medium"><?= e(date('d M Y H:i', strtotime((string) $row['selesai_at']))) ?></span></div>
                                </td>
                                <td class="px-4 py-3 text-xs">
                                    <?php if (($row['target'] ?? 'semua') === 'semua'): ?>
                                        <span class="badge-info">Semua kelompok</span>
                                    <?php else: ?>
                                        <span><?= e((string) ($row['kelompok_nama_list'] ?: 'Kelompok tertentu')) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3"><?= $statusBadge($status) ?></td>
                                <td class="px-4 py-3 text-right">
                                    <div class="inline-flex flex-wrap justify-end gap-2">
                                        <a href="/event/rutin/<?= e((string) $id) ?>" class="btn-secondary px-3 py-1.5 text-xs">Detail</a>
                                        <?php if ($bisaPresensi && $status !== 'draft'): ?>
                                            <a href="/presensi/rekap?event_id=<?= e((string) $id) ?>" class="btn-secondary px-3 py-1.5 text-xs">Rekap</a>
                                        <?php endif; ?>
                                        <?php if ($bisaUbah && $status === 'draft'): ?>
                                            <form method="post" action="/event/rutin/<?= e((string) $id) ?>/status"
                                                  data-confirm="1"
                                                  data-confirm-title="Buka jadwal pengajian?"
                                                  data-confirm-text="Jadwal akan tampil di muda-mudi dan dapat dipresensi."
                                                  data-confirm-button="Ya, buka">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="status" value="terbuka">
                                                <button type="submit" class="btn-primary px-3 py-1.5 text-xs">Buka</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
