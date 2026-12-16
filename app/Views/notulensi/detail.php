<?php

declare(strict_types=1);

/**
 * @var array<string, mixed> $item
 * @var list<array<string, mixed>> $daftarHadir
 * @var list<array<string, mixed>> $lampiran
 * @var bool $canWrite
 */
?>
<div class="mx-auto max-w-4xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="font-display text-2xl font-bold text-text"><?= e((string) $item['judul']) ?></h1>
            <p class="mt-1 text-sm text-muted">
                Tanggal: <?= e((string) $item['tanggal']) ?>
                <?php if (!empty($item['tempat'])): ?>
                    &middot; Tempat: <?= e((string) $item['tempat']) ?>
                <?php endif; ?>
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="/notulensi/<?= (int) $item['id'] ?>/pdf" class="btn-primary">Ekspor PDF</a>
            <?php if ($canWrite): ?>
                <a href="/notulensi/<?= (int) $item['id'] ?>/edit" class="btn-secondary">Ubah</a>
            <?php endif; ?>
            <a href="/notulensi" class="btn-secondary">Kembali</a>
        </div>
    </div>

    <div class="card space-y-4 p-6 text-sm">
        <?php if (!empty($item['peserta_rapat'])): ?>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-muted">Ringkasan Peserta Rapat</p>
                <p class="mt-1 text-text"><?= e((string) $item['peserta_rapat']) ?></p>
            </div>
        <?php endif; ?>

        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-muted">Agenda Musyawarah</p>
            <div class="mt-1 whitespace-pre-line rounded-lg bg-surface-subtle p-3 text-text"><?= e((string) ($item['agenda'] ?: '-')) ?></div>
        </div>

        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-muted">Hasil / Keputusan</p>
            <div class="mt-1 whitespace-pre-line rounded-lg bg-surface-subtle p-3 text-text"><?= e((string) ($item['hasil'] ?: '-')) ?></div>
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="border-b border-border px-5 py-3">
            <h2 class="font-display text-lg font-semibold text-text">Daftar Hadir Peserta Musyawarah</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-subtle text-left text-xs font-semibold uppercase tracking-wide text-muted">
                    <tr>
                        <th class="px-4 py-2.5 w-12">No</th>
                        <th class="px-4 py-2.5">Nama</th>
                        <th class="px-4 py-2.5">Jabatan / Unsur</th>
                        <th class="px-4 py-2.5">Status</th>
                        <th class="px-4 py-2.5">Keterangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <?php if ($daftarHadir === []): ?>
                        <tr>
                            <td colspan="5" class="px-4 py-6 text-center text-muted">Belum ada data daftar hadir.</td>
                        </tr>
                    <?php else: ?>
                        <?php $no = 1; foreach ($daftarHadir as $h): ?>
                            <tr>
                                <td class="px-4 py-2.5 text-muted"><?= $no++ ?></td>
                                <td class="px-4 py-2.5 font-medium text-text"><?= e((string) $h['nama']) ?></td>
                                <td class="px-4 py-2.5 text-muted"><?= e((string) ($h['jabatan'] ?? '-')) ?></td>
                                <td class="px-4 py-2.5">
                                    <?php if ($h['status'] === 'hadir'): ?>
                                        <span class="badge bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">Hadir</span>
                                    <?php elseif ($h['status'] === 'izin'): ?>
                                        <span class="badge bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">Izin</span>
                                    <?php else: ?>
                                        <span class="badge bg-rose-100 text-rose-800 dark:bg-rose-900/40 dark:text-rose-300">Tidak Hadir</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-2.5 text-muted"><?= e((string) ($h['keterangan'] ?? '-')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card p-6">
        <h2 class="font-display text-lg font-semibold text-text">Lampiran Dokumen</h2>
        <?php if ($lampiran === []): ?>
            <p class="mt-2 text-sm text-muted">Tidak ada lampiran.</p>
        <?php else: ?>
            <ul class="mt-3 space-y-2 text-sm">
                <?php foreach ($lampiran as $lamp): ?>
                    <li class="flex items-center justify-between rounded-lg border border-border px-3 py-2">
                        <a href="/notulensi/<?= (int) $item['id'] ?>/lampiran/<?= (int) $lamp['id'] ?>" target="_blank" class="font-medium text-primary hover:underline">
                            <?= e((string) $lamp['nama_asli']) ?>
                        </a>
                        <span class="text-xs text-muted"><?= number_format(((int) $lamp['ukuran']) / 1024, 1) ?> KB</span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>
