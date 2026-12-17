<?php

declare(strict_types=1);

/** @var array<int, array<string, mixed>> $rows */
/** @var bool $bisaTulis */

$aktifCount = 0;
foreach ($rows as $row) {
    if ((int) ($row['aktif'] ?? 0) === 1) {
        $aktifCount++;
    }
}
?>
<div class="space-y-6">
    <section class="card">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-4">
                <span class="icon-tile"><?= icon_svg('layers') ?></span>
                <div>
                    <p class="eyebrow">Data master</p>
                    <h2 class="mt-0.5 font-heading text-xl font-bold">Kelompok KMM</h2>
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                        <?= e((string) count($rows)) ?> kelompok terdaftar, <?= e((string) $aktifCount) ?> aktif.
                    </p>
                </div>
            </div>
            <?php if ($bisaTulis): ?>
                <a href="/kelompok/tambah" class="btn-primary shrink-0">
                    <?= icon_svg('users', 'h-4 w-4') ?>
                    Tambah Kelompok
                </a>
            <?php endif; ?>
        </div>
    </section>

    <section class="card overflow-hidden p-0" aria-labelledby="daftar-kelompok-title">
        <div class="border-b border-border p-4">
            <h3 id="daftar-kelompok-title" class="font-heading text-base font-semibold">Daftar kelompok</h3>
        </div>

        <?php if ($rows === []): ?>
            <div class="p-6">
                <div class="callout">
                    <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                    <span>Belum ada kelompok. Tambahkan kelompok terlebih dahulu sebelum mendata muda-mudi.</span>
                </div>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead class="bg-muted text-[var(--color-muted-foreground)]">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-semibold">Nama</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Kode</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Muda-Mudi aktif</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Status</th>
                            <?php if ($bisaTulis): ?>
                                <th scope="col" class="px-4 py-3 text-right font-semibold">Aksi</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <?php foreach ($rows as $row): ?>
                            <?php $aktif = (int) ($row['aktif'] ?? 0) === 1; ?>
                            <tr class="align-middle">
                                <td class="px-4 py-3 font-semibold"><?= e((string) $row['nama']) ?></td>
                                <td class="px-4 py-3"><span class="badge"><?= e((string) $row['kode']) ?></span></td>
                                <td class="px-4 py-3"><?= e((string) ($row['jumlah_peserta'] ?? 0)) ?> muda-mudi</td>
                                <td class="px-4 py-3">
                                    <span class="badge <?= $aktif ? 'text-primary' : '' ?>">
                                        <span class="status-dot mr-1.5 <?= $aktif ? '' : 'bg-[var(--color-muted-foreground)]' ?>"></span>
                                        <?= $aktif ? 'Aktif' : 'Nonaktif' ?>
                                    </span>
                                </td>
                                <?php if ($bisaTulis): ?>
                                    <td class="px-4 py-3">
                                        <div class="flex flex-wrap items-center justify-end gap-2">
                                            <a href="/kelompok/<?= e((string) $row['id']) ?>/ubah" class="btn-secondary min-h-touch px-3 py-1.5 text-sm">Ubah</a>
                                            <form method="post" action="/kelompok/<?= e((string) $row['id']) ?>/aktif"
                                                  data-confirm="1"
                                                  data-confirm-title="<?= $aktif ? 'Nonaktifkan kelompok?' : 'Aktifkan kelompok?' ?>"
                                                  data-confirm-text="<?= $aktif ? 'Kelompok nonaktif tidak akan muncul saat menambah peserta.' : 'Kelompok akan aktif kembali dan bisa dipakai mendata peserta.' ?>"
                                                  data-confirm-button="<?= $aktif ? 'Ya, nonaktifkan' : 'Ya, aktifkan' ?>">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="aktif" value="<?= $aktif ? '0' : '1' ?>">
                                                <button type="submit" class="<?= $aktif ? 'btn-danger' : 'btn-secondary' ?> min-h-touch px-3 py-1.5 text-sm">
                                                    <?= $aktif ? 'Nonaktifkan' : 'Aktifkan' ?>
                                                </button>
                                            </form>
                                        </div>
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
