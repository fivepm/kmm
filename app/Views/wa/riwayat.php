<?php

declare(strict_types=1);

/** @var array{status: string, tanggal_dari: string, tanggal_sampai: string} $filter */
/** @var array{rows: array<int, array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int} $hasil */
$rows = $hasil['rows'];
$page = $hasil['page'];
$totalPages = $hasil['total_pages'];

$badgeStatus = static function (string $status): string {
    return match ($status) {
        'terkirim' => 'bg-emerald-100 text-emerald-700',
        'antri' => 'bg-sky-100 text-sky-700',
        'diproses' => 'bg-amber-100 text-amber-700',
        'gagal' => 'bg-rose-100 text-rose-700',
        default => 'bg-slate-100 text-slate-600',
    };
};
?>
<div class="space-y-6">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Riwayat Pengiriman WhatsApp</h1>
            <p class="mt-1 text-sm text-slate-600">Pantau status antrean `wa_outbox` dan jadwalkan ulang pengiriman yang gagal.</p>
        </div>
        <div class="flex gap-2">
            <a href="/wa/template" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Template Pesan</a>
            <a href="/wa/pengaturan" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Pengaturan Global</a>
        </div>
    </div>

    <form method="get" action="/wa/riwayat" class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-4">
        <div>
            <label for="f_status" class="block text-xs font-medium text-slate-600">Status</label>
            <select id="f_status" name="status" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">Semua Status</option>
                <?php foreach (['antri' => 'Antri', 'diproses' => 'Diproses', 'terkirim' => 'Terkirim', 'gagal' => 'Gagal', 'dibatalkan' => 'Dibatalkan'] as $k => $lbl): ?>
                    <option value="<?= e($k) ?>" <?= $filter['status'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="f_dari" class="block text-xs font-medium text-slate-600">Dari Tanggal</label>
            <input id="f_dari" type="date" name="tanggal_dari" value="<?= e($filter['tanggal_dari']) ?>" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label for="f_sampai" class="block text-xs font-medium text-slate-600">Sampai Tanggal</label>
            <input id="f_sampai" type="date" name="tanggal_sampai" value="<?= e($filter['tanggal_sampai']) ?>" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div class="flex items-end gap-2">
            <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Filter</button>
            <a href="/wa/riwayat" class="rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">Reset</a>
        </div>
    </form>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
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
                <tbody class="divide-y divide-slate-100">
                    <?php if ($rows === []): ?>
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-slate-500">Belum ada riwayat pengiriman WhatsApp.</td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $r): ?>
                        <?php $status = (string) $r['status']; ?>
                        <tr class="hover:bg-slate-50">
                            <td class="whitespace-nowrap px-4 py-3 text-slate-600">
                                <div><?= e((string) $r['created_at']) ?></div>
                                <?php if (!empty($r['terkirim_at'])): ?>
                                    <div class="text-xs text-emerald-700">Terkirim: <?= e((string) $r['terkirim_at']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-slate-700"><?= e((string) $r['jenis']) ?></td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-900"><?= e((string) ($r['penerima_nama'] ?? '-')) ?></div>
                                <div class="text-xs text-slate-500"><?= e((string) $r['penerima_tipe']) ?> &middot; <?= e((string) $r['tujuan']) ?></div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">
                                <span class="rounded-full px-2.5 py-0.5 text-xs font-medium <?= e($badgeStatus($status)) ?>">
                                    <?= e(ucfirst($status)) ?>
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-slate-600"><?= e((string) $r['percobaan']) ?> / 3</td>
                            <td class="max-w-xs px-4 py-3 text-xs text-slate-600">
                                <?php if (!empty($r['error'])): ?>
                                    <span class="text-rose-700"><?= e((string) $r['error']) ?></span>
                                <?php elseif (!empty($r['provider_message_id'])): ?>
                                    <span class="font-mono text-slate-500">ID: <?= e((string) $r['provider_message_id']) ?></span>
                                <?php else: ?>
                                    <span class="text-slate-400">Jadwal: <?= e((string) $r['jadwal_kirim']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                <?php if ($status === 'gagal'): ?>
                                    <form method="post" action="/wa/riwayat/<?= (int) $r['id'] ?>/kirim-ulang" class="inline js-requeue-form">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="rounded-lg bg-amber-600 px-3 py-1 text-xs font-semibold text-white hover:bg-amber-700">
                                            Kirim Ulang
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-xs text-slate-400">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-4 py-3 text-sm">
                <span class="text-slate-600">Halaman <?= e((string) $page) ?> dari <?= e((string) $totalPages) ?> (Total <?= e((string) $hasil['total']) ?>)</span>
                <div class="flex gap-2">
                    <?php if ($page > 1): ?>
                        <a href="/wa/riwayat?<?= e(http_build_query(array_merge($filter, ['page' => $page - 1]))) ?>" class="rounded-lg border border-slate-300 bg-white px-3 py-1 text-slate-700 hover:bg-slate-50">Sebelumnya</a>
                    <?php endif; ?>
                    <?php if ($page < $totalPages): ?>
                        <a href="/wa/riwayat?<?= e(http_build_query(array_merge($filter, ['page' => $page + 1]))) ?>" class="rounded-lg border border-slate-300 bg-white px-3 py-1 text-slate-700 hover:bg-slate-50">Berikutnya</a>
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
            cancelButtonText: 'Batal',
            confirmButtonColor: '#059669'
        }).then((res) => {
            if (res.isConfirmed) {
                form.submit();
            }
        });
    });
});
</script>
