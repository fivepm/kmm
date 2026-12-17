<?php

declare(strict_types=1);

/** @var array{status: string, tanggal_dari: string, tanggal_sampai: string} $filter */
/** @var array{rows: array<int, array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int} $hasil */
$rows = $hasil['rows'];
$page = $hasil['page'];
$totalPages = $hasil['total_pages'];

$badgeStatus = static function (string $status): string {
    return match ($status) {
        'terkirim' => 'badge-success',
        'antri' => 'badge-info',
        'diproses' => 'badge-warning',
        'gagal' => 'badge-danger',
        default => 'badge',
    };
};
?>
<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="font-heading text-xl font-bold text-foreground">Riwayat Pengiriman WhatsApp</h2>
            <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Pantau status antrean <code>wa_outbox</code> dan jadwalkan ulang pengiriman yang gagal.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="/wa/template" class="btn-secondary">Template Pesan</a>
            <a href="/wa/pengaturan" class="btn-secondary">Pengaturan Global</a>
        </div>
    </div>

    <form method="get" action="/wa/riwayat" class="card grid gap-3 sm:grid-cols-4">
        <div>
            <label for="f_status" class="label">Status</label>
            <select id="f_status" name="status" class="input">
                <option value="">Semua Status</option>
                <?php foreach (['antri' => 'Antri', 'diproses' => 'Diproses', 'terkirim' => 'Terkirim', 'gagal' => 'Gagal', 'dibatalkan' => 'Dibatalkan'] as $k => $lbl): ?>
                    <option value="<?= e($k) ?>" <?= $filter['status'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="f_dari" class="label">Dari Tanggal</label>
            <input id="f_dari" type="date" name="tanggal_dari" value="<?= e($filter['tanggal_dari']) ?>" class="input">
        </div>
        <div>
            <label for="f_sampai" class="label">Sampai Tanggal</label>
            <input id="f_sampai" type="date" name="tanggal_sampai" value="<?= e($filter['tanggal_sampai']) ?>" class="input">
        </div>
        <div class="flex items-end gap-2">
            <button type="submit" class="btn-primary">Filter</button>
            <a href="/wa/riwayat" class="btn-secondary">Reset</a>
        </div>
    </form>

    <div class="card overflow-hidden p-0">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-muted text-left text-xs font-semibold text-[var(--color-muted-foreground)]">
                    <tr>
                        <th class="px-4 py-3">Waktu</th>
                        <th class="px-4 py-3">Jenis</th>
                        <th class="px-4 py-3">Penerima</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Percobaan</th>
                        <th class="px-4 py-3">Keterangan / Galat</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <?php if ($rows === []): ?>
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-[var(--color-muted-foreground)]">Belum ada riwayat pengiriman WhatsApp.</td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $r): ?>
                        <?php $status = (string) $r['status']; ?>
                        <tr class="hover:bg-muted/50">
                            <td class="whitespace-nowrap px-4 py-3 text-[var(--color-muted-foreground)]">
                                <div><?= e((string) $r['created_at']) ?></div>
                                <?php if (!empty($r['terkirim_at'])): ?>
                                    <div class="text-xs text-primary">Terkirim: <?= e((string) $r['terkirim_at']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-foreground"><?= e((string) $r['jenis']) ?></td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-foreground"><?= e((string) ($r['penerima_nama'] ?? '-')) ?></div>
                                <div class="text-xs text-[var(--color-muted-foreground)]"><?= e((string) $r['penerima_tipe']) ?> &middot; <?= e((string) $r['tujuan']) ?></div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">
                                <span class="<?= e($badgeStatus($status)) ?>">
                                    <?= e(ucfirst($status)) ?>
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-[var(--color-muted-foreground)]"><?= e((string) $r['percobaan']) ?> / 3</td>
                            <td class="max-w-xs px-4 py-3 text-xs text-[var(--color-muted-foreground)]">
                                <?php if (!empty($r['error'])): ?>
                                    <span class="text-destructive"><?= e((string) $r['error']) ?></span>
                                <?php elseif (!empty($r['provider_message_id'])): ?>
                                    <span class="font-mono text-[var(--color-muted-foreground)]">ID: <?= e((string) $r['provider_message_id']) ?></span>
                                <?php else: ?>
                                    <span class="text-[var(--color-muted-foreground)]">Jadwal: <?= e((string) $r['jadwal_kirim']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                <?php if ($status === 'gagal'): ?>
                                    <form method="post" action="/wa/riwayat/<?= (int) $r['id'] ?>/kirim-ulang" class="inline js-requeue-form">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn-secondary text-xs">
                                            Kirim Ulang
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-xs text-[var(--color-muted-foreground)]">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border bg-muted/40 px-4 py-3 text-sm">
                <span class="text-[var(--color-muted-foreground)]">Halaman <?= e((string) $page) ?> dari <?= e((string) $totalPages) ?> (Total <?= e((string) $hasil['total']) ?>)</span>
                <div class="flex gap-2">
                    <?php if ($page > 1): ?>
                        <a href="/wa/riwayat?<?= e(http_build_query(array_merge($filter, ['page' => $page - 1]))) ?>" class="btn-secondary">Sebelumnya</a>
                    <?php endif; ?>
                    <?php if ($page < $totalPages): ?>
                        <a href="/wa/riwayat?<?= e(http_build_query(array_merge($filter, ['page' => $page + 1]))) ?>" class="btn-secondary">Berikutnya</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.querySelectorAll('.js-requeue-form').forEach((form) => {
    form.addEventListener('submit', (e) => {
        e.preventDefault();
        Swal.fire({
            title: 'Kirim ulang pesan ini?',
            text: 'Pesan akan dikembalikan ke antrean tanpa membuat duplikat.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Ya, kirim ulang',
            cancelButtonText: 'Batal'
        }).then((res) => {
            if (res.isConfirmed) {
                form.submit();
            }
        });
    });
});
</script>
