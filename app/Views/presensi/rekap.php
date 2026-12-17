<?php

declare(strict_types=1);

/** @var array<string, mixed> $event */
/** @var array{hadir: int, terlambat: int, izin: int, alpa: int, total: int} $ringkas */
/** @var array<int, array<string, mixed>> $sesiList */
/** @var int $sesiId */
/** @var string $statusFilter */
/** @var array<int, array<string, mixed>> $detail */

$badgeStatus = static function (string $status): string {
    return match ($status) {
        'hadir' => '<span class="badge-success">Hadir</span>',
        'terlambat' => '<span class="badge-warning">Terlambat</span>',
        'izin' => '<span class="badge-info">Izin</span>',
        default => '<span class="badge-danger">Alpa</span>',
    };
};
?>
<div class="space-y-6">
    <section class="card">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-4">
                <span class="icon-tile"><?= icon_svg('calendar') ?></span>
                <div>
                    <p class="eyebrow">Rekap presensi</p>
                    <h2 class="mt-0.5 font-heading text-xl font-bold"><?= e((string) $event['judul']) ?></h2>
                    <p class="mt-1 text-xs text-[var(--color-muted-foreground)]">
                        <?= e(date('d M Y H:i', strtotime((string) $event['mulai_at']))) ?> –
                        <?= e(date('d M Y H:i', strtotime((string) $event['selesai_at']))) ?> WIB
                    </p>
                </div>
            </div>
            <a href="/presensi" class="btn-secondary shrink-0">Kembali</a>
        </div>
    </section>

    <section class="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div class="card text-center">
            <p class="text-xs text-[var(--color-muted-foreground)]">Hadir</p>
            <p class="mt-1 font-heading text-2xl font-bold text-emerald-600"><?= e((string) $ringkas['hadir']) ?></p>
        </div>
        <div class="card text-center">
            <p class="text-xs text-[var(--color-muted-foreground)]">Terlambat</p>
            <p class="mt-1 font-heading text-2xl font-bold text-amber-600"><?= e((string) $ringkas['terlambat']) ?></p>
        </div>
        <div class="card text-center">
            <p class="text-xs text-[var(--color-muted-foreground)]">Izin</p>
            <p class="mt-1 font-heading text-2xl font-bold text-sky-600"><?= e((string) $ringkas['izin']) ?></p>
        </div>
        <div class="card text-center">
            <p class="text-xs text-[var(--color-muted-foreground)]">Alpa</p>
            <p class="mt-1 font-heading text-2xl font-bold text-rose-600"><?= e((string) $ringkas['alpa']) ?></p>
        </div>
    </section>

    <section class="card">
        <form method="get" action="/presensi/rekap" class="grid gap-3 sm:grid-cols-3">
            <input type="hidden" name="event_id" value="<?= e((string) $event['id']) ?>">
            <div>
                <label for="sesi_id" class="label">Sesi</label>
                <select id="sesi_id" name="sesi_id" class="input">
                    <?php foreach ($sesiList as $s): ?>
                        <option value="<?= e((string) $s['sesi_id']) ?>" <?= (int) $s['sesi_id'] === $sesiId ? 'selected' : '' ?>>
                            <?= e((string) $s['sesi_nama']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="status" class="label">Filter status</label>
                <select id="status" name="status" class="input">
                    <option value="">Semua status</option>
                    <option value="hadir" <?= $statusFilter === 'hadir' ? 'selected' : '' ?>>Hadir</option>
                    <option value="terlambat" <?= $statusFilter === 'terlambat' ? 'selected' : '' ?>>Terlambat</option>
                    <option value="izin" <?= $statusFilter === 'izin' ? 'selected' : '' ?>>Izin</option>
                    <option value="alpa" <?= $statusFilter === 'alpa' ? 'selected' : '' ?>>Alpa</option>
                </select>
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="btn-secondary">Terapkan</button>
            </div>
        </form>
    </section>

    <section class="card overflow-hidden p-0">
        <div class="border-b border-border p-4">
            <h3 class="font-heading text-base font-semibold">Daftar kehadiran (<?= e((string) count($detail)) ?>)</h3>
        </div>

        <?php if ($detail === []): ?>
            <div class="p-6">
                <div class="callout">
                    <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                    <span>Belum ada catatan presensi pada sesi/filter ini.</span>
                </div>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead class="bg-muted text-[var(--color-muted-foreground)]">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-semibold">Muda-Mudi</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Kelompok</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Status</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Metode</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Waktu</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Pencatat</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <?php foreach ($detail as $row): ?>
                            <tr class="hover:bg-muted/40">
                                <td class="px-4 py-3 font-medium"><?= e((string) $row['peserta_nama']) ?></td>
                                <td class="px-4 py-3"><?= e((string) $row['kelompok_nama']) ?></td>
                                <td class="px-4 py-3"><?= $badgeStatus((string) $row['status']) ?></td>
                                <td class="px-4 py-3 text-xs uppercase"><?= e((string) $row['metode']) ?></td>
                                <td class="px-4 py-3 text-xs"><?= e(date('d M Y H:i:s', strtotime((string) $row['waktu']))) ?></td>
                                <td class="px-4 py-3 text-xs text-[var(--color-muted-foreground)]">
                                    <?= e((string) ($row['dicatat_oleh_nama'] ?: 'Sistem')) ?>
                                    <?php if (!empty($row['catatan'])): ?>
                                        <span class="block text-[11px]"><?= e((string) $row['catatan']) ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
