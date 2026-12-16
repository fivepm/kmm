<?php

declare(strict_types=1);

/** @var array<int, array<string, mixed>> $events */
/** @var array<int, array<string, mixed>> $eventsBesar */
$eventsBesar = $eventsBesar ?? [];
?>
<div class="space-y-6">
    <section class="card">
        <p class="eyebrow">Event</p>
        <h2 class="mt-0.5 font-heading text-xl font-bold">Jadwal Pengajian & Event Besar</h2>
        <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
            Daftar pengajian rutin dan event besar yang ditujukan untuk kelompok Anda.
        </p>
    </section>

    <section class="space-y-3">
        <h3 class="font-heading text-base font-semibold">Event Besar</h3>
        <?php if ($eventsBesar === []): ?>
            <section class="card">
                <div class="callout">
                    <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                    <span>Belum ada event besar yang dibuka untuk kelompok Anda.</span>
                </div>
            </section>
        <?php else: ?>
            <div class="space-y-3">
                <?php foreach ($eventsBesar as $eb): ?>
                    <?php
                    $kehadiran = $eb['response_kehadiran'] ?? null;
                    $konfirmasi = $eb['response_status_konfirmasi'] ?? null;
                    $deadline = !empty($eb['deadline_form']) ? strtotime((string) $eb['deadline_form']) : null;
                    $lewatDeadline = $deadline !== null && $deadline < time();
                    ?>
                    <article class="card space-y-2.5">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h4 class="font-heading text-base font-bold"><?= e((string) $eb['judul']) ?></h4>
                                <p class="mt-0.5 text-xs text-[var(--color-muted-foreground)]">
                                    <?= e(date('d M Y H:i', strtotime((string) $eb['mulai_at']))) ?> WIB
                                    · <?= e((string) ($eb['jumlah_sesi'] ?? 1)) ?> sesi
                                    <?php if (!empty($eb['lokasi'])): ?>
                                        · <?= e((string) $eb['lokasi']) ?>
                                    <?php endif; ?>
                                </p>
                            </div>
                            <?php if ($kehadiran === 'hadir'): ?>
                                <span class="badge-success uppercase">Hadir</span>
                            <?php elseif ($kehadiran === 'izin'): ?>
                                <span class="badge-warning uppercase">Izin</span>
                            <?php elseif (($eb['status'] ?? '') === 'ditutup' || $lewatDeadline): ?>
                                <span class="badge-muted">Ditutup</span>
                            <?php else: ?>
                                <span class="badge-info">Belum Diisi</span>
                            <?php endif; ?>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 text-xs text-[var(--color-muted-foreground)]">
                            <?php if (!empty($eb['deadline_form'])): ?>
                                <span>Deadline: <?= e(date('d M Y H:i', strtotime((string) $eb['deadline_form']))) ?> WIB</span>
                                <span class="font-semibold text-primary" data-countdown="<?= e((string) $eb['deadline_form']) ?>"></span>
                            <?php endif; ?>
                            <?php if ($kehadiran === 'hadir' && $konfirmasi !== null): ?>
                                · <span>Shodaqoh: Rp <?= e(number_format((int) ($eb['response_nominal'] ?? 0), 0, ',', '.')) ?> (<?= e(strtoupper((string) $konfirmasi)) ?>)</span>
                            <?php endif; ?>
                        </div>

                        <div class="pt-1">
                            <a href="/event/besar/<?= e((string) $eb['id']) ?>/form" class="btn-primary px-3 py-1.5 text-xs">
                                <?= $kehadiran !== null ? 'Lihat / Ubah Respons' : 'Isi Form Event' ?>
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="space-y-3">
        <h3 class="font-heading text-base font-semibold">Pengajian Rutin</h3>
        <?php if ($events === []): ?>
            <section class="card">
                <div class="callout">
                    <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                    <span>Belum ada jadwal pengajian rutin yang dibuka untuk kelompok Anda.</span>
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
    </section>
</div>

<script>
(function () {
    document.querySelectorAll('[data-countdown]').forEach((el) => {
        const target = new Date(el.getAttribute('data-countdown').replace(' ', 'T') + '+07:00').getTime();
        const update = () => {
            const diff = target - Date.now();
            if (diff <= 0) {
                el.textContent = '(Berakhir)';
                return;
            }
            const hari = Math.floor(diff / 86400000);
            const jam = Math.floor((diff % 86400000) / 3600000);
            const menit = Math.floor((diff % 3600000) / 60000);
            el.textContent = `(Sisa ${hari}h ${jam}j ${menit}m)`;
        };
        update();
        setInterval(update, 60000);
    });
})();
</script>
