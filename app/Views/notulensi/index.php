<?php

declare(strict_types=1);

/**
 * @var array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int} $daftar
 * @var array<string, string> $filters
 * @var bool $canWrite
 */
?>
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="font-heading text-xl font-bold text-foreground">Notulensi Musyawarah</h2>
            <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Arsip catatan musyawarah, daftar hadir muda-mudi, lampiran dokumen, dan ekspor PDF resmi.</p>
        </div>
        <?php if ($canWrite): ?>
            <a href="/notulensi/tambah" class="btn-primary">+ Tambah Notulensi</a>
        <?php endif; ?>
    </div>

    <div class="card p-5">
        <form method="get" action="/notulensi" class="grid gap-3 md:grid-cols-5">
            <div class="md:col-span-2">
                <label class="label" for="n_q">Cari Judul / Tempat / Agenda</label>
                <input id="n_q" type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Kata kunci..." class="input">
            </div>
            <div>
                <label class="label" for="n_dari">Dari Tanggal</label>
                <input id="n_dari" type="date" name="dari" value="<?= e($filters['dari']) ?>" class="input">
            </div>
            <div>
                <label class="label" for="n_sampai">Sampai Tanggal</label>
                <input id="n_sampai" type="date" name="sampai" value="<?= e($filters['sampai']) ?>" class="input">
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="btn-primary w-full">Filter</button>
                <a href="/notulensi" class="btn-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="card overflow-hidden p-0">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-muted text-left text-xs font-semibold text-[var(--color-muted-foreground)]">
                    <tr>
                        <th class="px-4 py-3">Tanggal</th>
                        <th class="px-4 py-3">Judul Musyawarah</th>
                        <th class="px-4 py-3">Tempat</th>
                        <th class="px-4 py-3 text-center">Hadir</th>
                        <th class="px-4 py-3 text-center">Lampiran</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <?php if ($daftar['items'] === []): ?>
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-[var(--color-muted-foreground)]">Belum ada notulensi musyawarah.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($daftar['items'] as $row): ?>
                            <tr class="hover:bg-muted/50">
                                <td class="whitespace-nowrap px-4 py-3 text-foreground"><?= e((string) $row['tanggal']) ?></td>
                                <td class="px-4 py-3 font-medium text-foreground">
                                    <a href="/notulensi/<?= (int) $row['id'] ?>" class="hover:text-primary hover:underline">
                                        <?= e((string) $row['judul']) ?>
                                    </a>
                                </td>
                                <td class="px-4 py-3 text-[var(--color-muted-foreground)]"><?= e((string) ($row['tempat'] ?? '-')) ?></td>
                                <td class="whitespace-nowrap px-4 py-3 text-center text-[var(--color-muted-foreground)]"><?= (int) ($row['jumlah_hadir'] ?? 0) ?></td>
                                <td class="whitespace-nowrap px-4 py-3 text-center text-[var(--color-muted-foreground)]"><?= (int) ($row['jumlah_lampiran'] ?? 0) ?></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <div class="inline-flex items-center gap-3">
                                        <a href="/notulensi/<?= (int) $row['id'] ?>" class="inline-flex min-h-touch items-center text-primary hover:underline">Detail</a>
                                        <a href="/notulensi/<?= (int) $row['id'] ?>/pdf" class="inline-flex min-h-touch items-center text-primary hover:underline">PDF</a>
                                        <?php if ($canWrite): ?>
                                            <a href="/notulensi/<?= (int) $row['id'] ?>/edit" class="inline-flex min-h-touch items-center text-primary hover:underline">Ubah</a>
                                            <form method="post" action="/notulensi/<?= (int) $row['id'] ?>/hapus" data-confirm data-confirm-title="Hapus notulensi?" data-confirm-text="Notulensi beserta daftar hadir dan lampirannya akan dihapus." data-confirm-button="Ya, hapus">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="inline-flex min-h-touch items-center text-destructive hover:underline">Hapus</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($daftar['total_pages'] > 1): ?>
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border px-4 py-3 text-sm">
                <span class="text-[var(--color-muted-foreground)]">Halaman <?= $daftar['page'] ?> dari <?= $daftar['total_pages'] ?> (<?= $daftar['total'] ?> notulensi)</span>
                <div class="flex gap-2">
                    <?php if ($daftar['page'] > 1): ?>
                        <a href="/notulensi?<?= e(http_build_query(array_merge($filters, ['page' => $daftar['page'] - 1]))) ?>" class="btn-secondary">Sebelumnya</a>
                    <?php endif; ?>
                    <?php if ($daftar['page'] < $daftar['total_pages']): ?>
                        <a href="/notulensi?<?= e(http_build_query(array_merge($filters, ['page' => $daftar['page'] + 1]))) ?>" class="btn-secondary">Berikutnya</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
