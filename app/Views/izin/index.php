<?php

declare(strict_types=1);

/** @var array<int, array<string, mixed>> $rows */
/** @var array<int, array<string, mixed>> $events */
/** @var array<string, string> $filter */
/** @var bool $bisaProses */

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
        <div class="flex items-start gap-4">
            <span class="icon-tile"><?= icon_svg('file-text') ?></span>
            <div>
                <p class="eyebrow">Pengajian</p>
                <h2 class="mt-0.5 font-heading text-xl font-bold">Perizinan Pengajian Rutin</h2>
                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                    <?= $bisaProses
                        ? 'Kelola permohonan izin peserta. Izin yang disetujui otomatis tercatat pada presensi.'
                        : 'Daftar permohonan izin peserta sesuai cakupan akses Anda.' ?>
                </p>
            </div>
        </div>
    </section>

    <section class="card">
        <form method="get" action="/izin" class="grid gap-3 sm:grid-cols-3">
            <div>
                <label for="event_id" class="label">Jadwal pengajian</label>
                <select id="event_id" name="event_id" class="input">
                    <option value="">Semua jadwal</option>
                    <?php foreach ($events as $ev): ?>
                        <option value="<?= e((string) $ev['id']) ?>" <?= (string) ($filter['event_id'] ?? '') === (string) $ev['id'] ? 'selected' : '' ?>>
                            <?= e((string) $ev['judul']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="status" class="label">Status</label>
                <select id="status" name="status" class="input">
                    <option value="">Semua status</option>
                    <option value="menunggu" <?= ($filter['status'] ?? '') === 'menunggu' ? 'selected' : '' ?>>Menunggu</option>
                    <option value="disetujui" <?= ($filter['status'] ?? '') === 'disetujui' ? 'selected' : '' ?>>Disetujui</option>
                    <option value="ditolak" <?= ($filter['status'] ?? '') === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                </select>
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="btn-secondary">Filter</button>
                <a href="/izin" class="btn-secondary">Reset</a>
            </div>
        </form>
    </section>

    <section class="card overflow-hidden p-0">
        <div class="border-b border-border p-4">
            <h3 class="font-heading text-base font-semibold">Daftar permohonan izin (<?= e((string) count($rows)) ?>)</h3>
        </div>

        <?php if ($rows === []): ?>
            <div class="p-6">
                <div class="callout">
                    <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                    <span>Belum ada permohonan izin yang sesuai filter.</span>
                </div>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead class="bg-muted text-[var(--color-muted-foreground)]">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-semibold">Peserta</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Pengajian</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Alasan</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Status</th>
                            <?php if ($bisaProses): ?>
                                <th scope="col" class="px-4 py-3 text-right font-semibold">Aksi</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <?php foreach ($rows as $row): ?>
                            <?php
                            $id = (int) $row['id'];
                            $status = (string) $row['status'];
                            ?>
                            <tr class="hover:bg-muted/40">
                                <td class="px-4 py-3">
                                    <div class="font-medium"><?= e((string) $row['peserta_nama']) ?></div>
                                    <div class="text-xs text-[var(--color-muted-foreground)]"><?= e((string) $row['kelompok_nama']) ?></div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium"><?= e((string) $row['event_judul']) ?></div>
                                    <div class="text-xs text-[var(--color-muted-foreground)]">
                                        <?= e(date('d M Y H:i', strtotime((string) $row['event_mulai_at']))) ?>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <p><?= e((string) $row['alasan']) ?></p>
                                    <?php if ($status === 'ditolak' && !empty($row['alasan_penolakan'])): ?>
                                        <p class="mt-1 text-xs text-rose-600">Ditolak: <?= e((string) $row['alasan_penolakan']) ?></p>
                                    <?php endif; ?>
                                    <?php if (!empty($row['diproses_oleh_nama'])): ?>
                                        <p class="mt-0.5 text-[11px] text-[var(--color-muted-foreground)]">
                                            Oleh <?= e((string) $row['diproses_oleh_nama']) ?>
                                            <?= !empty($row['diproses_at']) ? '· ' . e(date('d M Y H:i', strtotime((string) $row['diproses_at']))) : '' ?>
                                        </p>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3"><?= $badge($status) ?></td>
                                <?php if ($bisaProses): ?>
                                    <td class="px-4 py-3 text-right">
                                        <?php if ($status === 'menunggu'): ?>
                                            <div class="inline-flex flex-wrap justify-end gap-2">
                                                <form method="post" action="/izin/<?= e((string) $id) ?>/setujui"
                                                      data-confirm="1"
                                                      data-confirm-title="Setujui izin?"
                                                      data-confirm-text="Izin akan dicatat ke presensi peserta."
                                                      data-confirm-button="Ya, setujui">
                                                    <?= csrf_field() ?>
                                                    <button type="submit" class="btn-primary px-3 py-1.5 text-xs">Setujui</button>
                                                </form>
                                                <form method="post" action="/izin/<?= e((string) $id) ?>/tolak" class="js-izin-tolak">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="alasan_penolakan" value="">
                                                    <button type="submit" class="btn-danger px-3 py-1.5 text-xs">Tolak</button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-xs text-[var(--color-muted-foreground)]">Selesai</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php if ($bisaProses): ?>
<script>
document.querySelectorAll('.js-izin-tolak').forEach(function (form) {
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (typeof window.Swal === 'undefined') {
            return;
        }
        window.Swal.fire({
            title: 'Tolak permohonan izin',
            input: 'text',
            inputLabel: 'Alasan penolakan',
            inputPlaceholder: 'Tuliskan alasan penolakan...',
            showCancelButton: true,
            confirmButtonText: 'Tolak Izin',
            cancelButtonText: 'Batal',
            inputValidator: function (value) {
                if (!value || !value.trim()) {
                    return 'Alasan penolakan wajib diisi.';
                }
            }
        }).then(function (result) {
            if (result.isConfirmed && result.value) {
                var hidden = form.querySelector('input[name="alasan_penolakan"]');
                if (hidden) hidden.value = result.value.trim();
                form.submit();
            }
        });
    });
});
</script>
<?php endif; ?>
