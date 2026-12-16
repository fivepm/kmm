<?php

declare(strict_types=1);

/** @var array<int, array<string, mixed>> $eventTersedia */
/** @var array<int, array<string, mixed>> $riwayat */

$badge = static function (string $status): string {
    return match ($status) {
        'disetujui' => '<span class="badge-success">Disetujui</span>',
        'ditolak' => '<span class="badge-danger">Ditolak</span>',
        default => '<span class="badge-warning">Menunggu</span>',
    };
};
?>
<div class="space-y-6">
    <section class="card">
        <p class="eyebrow">Perizinan</p>
        <h2 class="mt-0.5 font-heading text-xl font-bold">Ajukan Izin Pengajian Rutin</h2>
        <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
            Ajukan izin sebelum sesi pengajian selesai apabila berhalangan hadir.
        </p>

        <?php if ($eventTersedia === []): ?>
            <div class="callout mt-4">
                <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                <span>Saat ini tidak ada jadwal pengajian rutin terbuka yang dapat diajukan izin.</span>
            </div>
        <?php else: ?>
            <form method="post" action="/izin" class="mt-4 space-y-4">
                <?= csrf_field() ?>
                <div>
                    <label for="event_id" class="label">Pilih jadwal pengajian</label>
                    <select id="event_id" name="event_id" class="input" required>
                        <option value="">-- Pilih jadwal --</option>
                        <?php foreach ($eventTersedia as $ev): ?>
                            <option value="<?= e((string) $ev['id']) ?>">
                                <?= e((string) $ev['judul']) ?> (<?= e(date('d M Y H:i', strtotime((string) $ev['mulai_at']))) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="alasan" class="label">Alasan izin</label>
                    <textarea id="alasan" name="alasan" rows="2" maxlength="255" class="input" required
                              placeholder="Tuliskan alasan berhalangan hadir..."></textarea>
                </div>
                <button type="submit" class="btn-primary w-full justify-center">Kirim Permohonan Izin</button>
            </form>
        <?php endif; ?>
    </section>

    <section class="card space-y-3">
        <h3 class="font-heading text-base font-semibold">Riwayat permohonan izin</h3>

        <?php if ($riwayat === []): ?>
            <p class="text-sm text-[var(--color-muted-foreground)]">Belum ada riwayat pengajuan izin.</p>
        <?php else: ?>
            <div class="divide-y divide-border">
                <?php foreach ($riwayat as $row): ?>
                    <div class="py-3 text-sm">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="font-semibold"><?= e((string) $row['event_judul']) ?></p>
                                <p class="text-xs text-[var(--color-muted-foreground)]">
                                    <?= e(date('d M Y H:i', strtotime((string) $row['event_mulai_at']))) ?>
                                </p>
                            </div>
                            <?= $badge((string) $row['status']) ?>
                        </div>
                        <p class="mt-1.5 text-[var(--color-muted-foreground)]">Alasan: <?= e((string) $row['alasan']) ?></p>
                        <?php if (($row['status'] ?? '') === 'ditolak' && !empty($row['alasan_penolakan'])): ?>
                            <p class="mt-1 text-xs text-rose-600">Catatan penolakan: <?= e((string) $row['alasan_penolakan']) ?></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
