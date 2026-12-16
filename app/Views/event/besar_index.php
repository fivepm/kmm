<?php

declare(strict_types=1);

/** @var array<int, array<string, mixed>> $rows */
/** @var array<string, string> $filter */
/** @var bool $bisaTulis */
/** @var bool $bisaUbah */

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
                    <h2 class="mt-0.5 font-heading text-xl font-bold">Event Besar</h2>
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                        <?= e((string) count($rows)) ?> event besar terdaftar. Mendukung multi-sesi, form konfirmasi, dan shodaqoh event.
                    </p>
                </div>
            </div>
            <?php if ($bisaTulis): ?>
                <a href="/event/besar/tambah" class="btn-primary shrink-0">
                    <?= icon_svg('calendar', 'h-4 w-4') ?>
                    Tambah Event Besar
                </a>
            <?php endif; ?>
        </div>
    </section>

    <section class="card">
        <form method="get" action="/event/besar" class="grid gap-3 sm:grid-cols-3">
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
                <a href="/event/besar" class="btn-secondary">Reset</a>
            </div>
        </form>
    </section>

    <section class="card overflow-hidden p-0">
        <?php if ($rows === []): ?>
            <div class="p-6">
                <div class="callout">
                    <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                    <span>Belum ada event besar yang sesuai filter.</span>
                </div>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead class="bg-muted text-[var(--color-muted-foreground)]">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-semibold">Event</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Rentang Waktu</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Deadline Form</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Shodaqoh Min</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Target</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Status</th>
                            <th scope="col" class="px-4 py-3 text-right font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <?php foreach ($rows as $row): ?>
                            <tr class="hover:bg-muted/40">
                                <td class="px-4 py-3">
                                    <div class="font-medium"><?= e((string) $row['judul']) ?></div>
                                    <div class="text-xs text-[var(--color-muted-foreground)]">
                                        <?= e((string) ($row['jumlah_sesi'] ?? 1)) ?> sesi
                                        <?php if (!empty($row['lokasi'])): ?>
                                            · <?= e((string) $row['lokasi']) ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-xs">
                                    <div><?= e(date('d M Y H:i', strtotime((string) $row['mulai_at']))) ?></div>
                                    <?php if (!empty($row['selesai_at'])): ?>
                                        <div class="text-[var(--color-muted-foreground)]">
                                            s.d. <?= e(date('d M Y H:i', strtotime((string) $row['selesai_at']))) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 text-xs">
                                    <?= !empty($row['deadline_form']) ? e(date('d M Y H:i', strtotime((string) $row['deadline_form']))) : '-' ?>
                                </td>
                                <td class="px-4 py-3 font-medium">
                                    Rp <?= e(number_format((int) ($row['nominal_shodaqoh_min'] ?? 0), 0, ',', '.')) ?>
                                </td>
                                <td class="px-4 py-3 text-xs">
                                    <?= ($row['target'] ?? 'semua') === 'semua'
                                        ? 'Semua kelompok'
                                        : e((string) ($row['kelompok_nama_list'] ?: 'Kelompok tertentu')) ?>
                                </td>
                                <td class="px-4 py-3"><?= $statusBadge((string) $row['status']) ?></td>
                                <td class="px-4 py-3 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <a href="/event/besar/<?= e((string) $row['id']) ?>" class="btn-secondary px-3 py-1.5 text-xs">
                                            Detail & Rekap
                                        </a>
                                        <?php if ($bisaUbah): ?>
                                            <a href="/event/besar/<?= e((string) $row['id']) ?>/ubah" class="btn-secondary px-3 py-1.5 text-xs">
                                                Ubah
                                            </a>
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
