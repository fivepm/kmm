<?php

declare(strict_types=1);

/** @var array<int, array<string, mixed>> $events */
?>
<div class="space-y-6">
    <section class="card">
        <p class="eyebrow">Event</p>
        <h2 class="mt-0.5 font-heading text-xl font-bold">Jadwal Pengajian</h2>
        <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
            Daftar pengajian rutin yang ditujukan untuk kelompok Anda.
        </p>
    </section>

    <?php if ($events === []): ?>
        <section class="card">
            <div class="callout">
                <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                <span>Belum ada jadwal pengajian yang dibuka untuk kelompok Anda.</span>
            </div>
        </section>
    <?php else: ?>
        <div class="space-y-3">
            <?php foreach ($events as $ev): ?>
                <?php
                $presensi = $ev['presensi_status'] ?? null;
                $izin = $ev['izin_status'] ?? null;
                $selesai = strtotime((string) $ev['selesai_at']) < time();
                ?>
                <article class="card space-y-2.5">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h3 class="font-heading text-base font-bold"><?= e((string) $ev['judul']) ?></h3>
                            <p class="mt-0.5 text-xs text-[var(--color-muted-foreground)]">
                                <?= e(date('d M Y H:i', strtotime((string) $ev['mulai_at']))) ?> –
                                <?= e(date('H:i', strtotime((string) $ev['selesai_at']))) ?> WIB
                                <?php if (!empty($ev['lokasi'])): ?>
                                    · <?= e((string) $ev['lokasi']) ?>
                                <?php endif; ?>
                            </p>
                        </div>
                        <?php if ($presensi !== null): ?>
                            <span class="badge-info uppercase"><?= e((string) $presensi) ?></span>
                        <?php elseif ($izin !== null): ?>
                            <span class="badge-warning uppercase">Izin: <?= e((string) $izin) ?></span>
                        <?php elseif ($ev['status'] === 'ditutup' || $selesai): ?>
                            <span class="badge-muted">Selesai</span>
                        <?php else: ?>
                            <span class="badge-success">Terbuka</span>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($ev['deskripsi'])): ?>
                        <p class="text-sm text-[var(--color-muted-foreground)]"><?= e((string) $ev['deskripsi']) ?></p>
                    <?php endif; ?>

                    <?php if ($presensi === null && $izin === null && ($ev['status'] ?? '') === 'terbuka' && !$selesai): ?>
                        <div class="pt-1">
                            <a href="/izin" class="btn-secondary px-3 py-1.5 text-xs">Ajukan Izin</a>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
