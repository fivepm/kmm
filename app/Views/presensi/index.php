<?php

declare(strict_types=1);

/** @var bool $bisaScan */
/** @var array<int, array<string, mixed>> $sesiAktif */
/** @var array<int, array<string, mixed>> $events */
?>
<div class="space-y-6">
    <section class="card">
        <div class="flex items-start gap-4">
            <span class="icon-tile"><?= icon_svg('qr-code') ?></span>
            <div>
                <p class="eyebrow">Pengajian</p>
                <h2 class="mt-0.5 font-heading text-xl font-bold">Presensi</h2>
                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                    <?= $bisaScan
                        ? 'Pilih sesi yang sedang berada di jendela presensi untuk mulai memindai QR peserta atau input manual.'
                        : 'Rekap kehadiran pengajian sesuai cakupan akses Anda.' ?>
                </p>
            </div>
        </div>
    </section>

    <?php if ($bisaScan): ?>
        <section class="card space-y-4">
            <div class="flex items-center justify-between gap-2">
                <h3 class="font-heading text-base font-semibold">Sesi aktif dalam jendela presensi</h3>
                <span class="badge-info"><?= e((string) count($sesiAktif)) ?> sesi siap</span>
            </div>

            <?php if ($sesiAktif === []): ?>
                <div class="callout">
                    <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                    <span>Saat ini belum ada sesi yang berada dalam jendela presensi (dibuka 15 menit sebelum mulai sampai selesai).</span>
                </div>
            <?php else: ?>
                <div class="grid gap-4 md:grid-cols-2">
                    <?php foreach ($sesiAktif as $sesi): ?>
                        <div class="rounded-xl border border-border bg-card p-4 shadow-sm">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide text-primary"><?= e((string) $sesi['nama']) ?></p>
                                    <h4 class="mt-1 font-heading text-base font-bold"><?= e((string) $sesi['event_judul']) ?></h4>
                                    <p class="mt-1 text-xs text-[var(--color-muted-foreground)]">
                                        <?= e(date('d M Y H:i', strtotime((string) $sesi['mulai_at']))) ?> –
                                        <?= e(date('H:i', strtotime((string) $sesi['selesai_at']))) ?> WIB
                                        <?php if (!empty($sesi['event_lokasi'])): ?>
                                            · <?= e((string) $sesi['event_lokasi']) ?>
                                        <?php endif; ?>
                                    </p>
                                </div>
                                <a href="/presensi/scan/<?= e((string) $sesi['id']) ?>" class="btn-primary shrink-0 px-3 py-2 text-xs">
                                    Mulai Scan
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="card overflow-hidden p-0">
        <div class="border-b border-border p-4">
            <h3 class="font-heading text-base font-semibold">Rekap presensi per event</h3>
        </div>

        <?php if ($events === []): ?>
            <div class="p-6">
                <div class="callout">
                    <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                    <span>Belum ada event terbuka atau selesai yang dapat ditampilkan.</span>
                </div>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[680px] text-left text-sm">
                    <thead class="bg-muted text-[var(--color-muted-foreground)]">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-semibold">Event</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Waktu</th>
                            <th scope="col" class="px-4 py-3 text-center font-semibold">Hadir</th>
                            <th scope="col" class="px-4 py-3 text-center font-semibold">Terlambat</th>
                            <th scope="col" class="px-4 py-3 text-center font-semibold">Izin</th>
                            <th scope="col" class="px-4 py-3 text-center font-semibold">Alpa</th>
                            <th scope="col" class="px-4 py-3 text-right font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <?php foreach ($events as $ev): ?>
                            <?php $r = $ev['rekap']; ?>
                            <tr class="hover:bg-muted/40">
                                <td class="px-4 py-3 font-medium">
                                    <?= e((string) $ev['judul']) ?>
                                    <span class="ml-1 badge-muted uppercase"><?= e((string) ($ev['jenis'] ?? 'rutin')) ?></span>
                                </td>
                                <td class="px-4 py-3 text-xs text-[var(--color-muted-foreground)]">
                                    <?= e(date('d M Y H:i', strtotime((string) $ev['mulai_at']))) ?>
                                </td>
                                <td class="px-4 py-3 text-center"><span class="badge-success"><?= e((string) $r['hadir']) ?></span></td>
                                <td class="px-4 py-3 text-center"><span class="badge-warning"><?= e((string) $r['terlambat']) ?></span></td>
                                <td class="px-4 py-3 text-center"><span class="badge-info"><?= e((string) $r['izin']) ?></span></td>
                                <td class="px-4 py-3 text-center"><span class="badge-danger"><?= e((string) $r['alpa']) ?></span></td>
                                <td class="px-4 py-3 text-right">
                                    <a href="/presensi/rekap?event_id=<?= e((string) $ev['id']) ?>" class="btn-secondary px-3 py-1.5 text-xs">
                                        Detail Rekap
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
