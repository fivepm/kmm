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
            <h2 class="font-heading text-xl font-bold text-foreground"><?= e((string) $item['judul']) ?></h2>
            <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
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
                <p class="text-xs font-semibold text-[var(--color-muted-foreground)]">Ringkasan Muda-Mudi Rapat</p>
                <p class="mt-1 text-foreground"><?= e((string) $item['peserta_rapat']) ?></p>
            </div>
        <?php endif; ?>

        <div>
            <p class="text-xs font-semibold text-[var(--color-muted-foreground)]">Agenda Musyawarah</p>
            <div class="mt-1 whitespace-pre-line rounded-lg bg-muted p-3 text-foreground"><?= e((string) ($item['agenda'] ?: '-')) ?></div>
        </div>

        <div>
            <p class="text-xs font-semibold text-[var(--color-muted-foreground)]">Hasil / Keputusan</p>
            <div class="mt-1 whitespace-pre-line rounded-lg bg-muted p-3 text-foreground"><?= e((string) ($item['hasil'] ?: '-')) ?></div>
        </div>
    </div>

    <div class="card overflow-hidden p-0">
        <div class="border-b border-border px-5 py-3">
            <h2 class="font-heading text-lg font-semibold text-foreground">Daftar Hadir Muda-Mudi Musyawarah</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-muted text-left text-xs font-semibold text-[var(--color-muted-foreground)]">
                    <tr>
                        <th class="w-12 px-4 py-2.5">No</th>
                        <th class="px-4 py-2.5">Nama</th>
                        <th class="px-4 py-2.5">Jabatan / Unsur</th>
                        <th class="px-4 py-2.5">Status</th>
                        <th class="px-4 py-2.5">Keterangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <?php if ($daftarHadir === []): ?>
                        <tr>
                            <td colspan="5" class="px-4 py-6 text-center text-[var(--color-muted-foreground)]">Belum ada data daftar hadir.</td>
                        </tr>
                    <?php else: ?>
                        <?php $no = 1; foreach ($daftarHadir as $h): ?>
                            <tr>
                                <td class="px-4 py-2.5 text-[var(--color-muted-foreground)]"><?= $no++ ?></td>
                                <td class="px-4 py-2.5 font-medium text-foreground"><?= e((string) $h['nama']) ?></td>
                                <td class="px-4 py-2.5 text-[var(--color-muted-foreground)]"><?= e((string) ($h['jabatan'] ?? '-')) ?></td>
                                <td class="px-4 py-2.5">
                                    <?php if ($h['status'] === 'hadir'): ?>
                                        <span class="badge-success">Hadir</span>
                                    <?php elseif ($h['status'] === 'izin'): ?>
                                        <span class="badge-warning">Izin</span>
                                    <?php else: ?>
                                        <span class="badge-danger">Tidak Hadir</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-2.5 text-[var(--color-muted-foreground)]"><?= e((string) ($h['keterangan'] ?? '-')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card p-6">
        <h2 class="font-heading text-lg font-semibold text-foreground">Lampiran Dokumen</h2>
        <?php if ($lampiran === []): ?>
            <p class="mt-2 text-sm text-[var(--color-muted-foreground)]">Tidak ada lampiran.</p>
        <?php else: ?>
            <ul class="mt-3 space-y-2 text-sm">
                <?php foreach ($lampiran as $lamp): ?>
                    <li class="flex items-center justify-between gap-3 rounded-lg border border-border px-3 py-2">
                        <a href="/notulensi/<?= (int) $item['id'] ?>/lampiran/<?= (int) $lamp['id'] ?>" target="_blank" class="inline-flex min-h-touch items-center font-medium text-primary hover:underline">
                            <?= e((string) $lamp['nama_asli']) ?>
                        </a>
                        <span class="text-xs text-[var(--color-muted-foreground)]"><?= number_format(((int) $lamp['ukuran']) / 1024, 1) ?> KB</span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>
