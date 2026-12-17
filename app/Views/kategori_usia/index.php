<?php

declare(strict_types=1);

/** @var array<int, array<string, mixed>> $rows */
/** @var array<int, array{dari: int, sampai: int}> $celah */
/** @var bool $bisaTulis */

$adaCelah = $celah !== [] && !($celah === [['dari' => 0, 'sampai' => 150]] && $rows === []);
?>
<div class="space-y-6">
    <section class="card">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-4">
                <span class="icon-tile"><?= icon_svg('users') ?></span>
                <div>
                    <p class="eyebrow">Data master</p>
                    <h2 class="mt-0.5 font-heading text-xl font-bold">Kategori Usia</h2>
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                        Kategori dihitung otomatis dari tanggal lahir muda-mudi. Rentang antar kategori tidak boleh tumpang tindih.
                    </p>
                </div>
            </div>
            <?php if ($bisaTulis): ?>
                <a href="/kategori-usia/tambah" class="btn-primary shrink-0">
                    <?= icon_svg('users', 'h-4 w-4') ?>
                    Tambah Kategori
                </a>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($adaCelah): ?>
        <div class="callout-warning" role="status">
            <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
            <span>
                Ada usia yang belum tercakup kategori:
                <?php
                $potongan = array_map(
                    static fn (array $c): string => $c['dari'] . '–' . $c['sampai'] . ' tahun',
                    $celah
                );
                echo e(implode(', ', $potongan));
                ?>.
                Muda-Mudi pada usia tersebut akan tampil tanpa kategori.
            </span>
        </div>
    <?php endif; ?>

    <section class="card overflow-hidden p-0" aria-labelledby="daftar-kategori-title">
        <div class="border-b border-border p-4">
            <h3 id="daftar-kategori-title" class="font-heading text-base font-semibold">Daftar kategori</h3>
        </div>

        <?php if ($rows === []): ?>
            <div class="p-6">
                <div class="callout">
                    <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                    <span>Belum ada kategori usia. Tambahkan kategori seperti Anak, Remaja, atau Dewasa.</span>
                </div>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[680px] text-left text-sm">
                    <thead class="bg-muted text-[var(--color-muted-foreground)]">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-semibold">Urutan</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Nama</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Rentang usia</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Muda-Mudi</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Status</th>
                            <?php if ($bisaTulis): ?>
                                <th scope="col" class="px-4 py-3 text-right font-semibold">Aksi</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <?php foreach ($rows as $row): ?>
                            <?php $aktif = (int) ($row['aktif'] ?? 0) === 1; ?>
                            <tr>
                                <td class="px-4 py-3"><?= e((string) ($row['urutan'] ?? 0)) ?></td>
                                <td class="px-4 py-3 font-semibold"><?= e((string) $row['nama']) ?></td>
                                <td class="px-4 py-3">
                                    <?= e((string) $row['usia_min']) ?>–<?= $row['usia_max'] !== null ? e((string) $row['usia_max']) : 'ke atas' ?> tahun
                                </td>
                                <td class="px-4 py-3"><?= e((string) ($row['jumlah_peserta'] ?? 0)) ?></td>
                                <td class="px-4 py-3">
                                    <span class="badge <?= $aktif ? 'text-primary' : '' ?>">
                                        <span class="status-dot mr-1.5 <?= $aktif ? '' : 'bg-[var(--color-muted-foreground)]' ?>"></span>
                                        <?= $aktif ? 'Aktif' : 'Nonaktif' ?>
                                    </span>
                                </td>
                                <?php if ($bisaTulis): ?>
                                    <td class="px-4 py-3">
                                        <div class="flex flex-wrap items-center justify-end gap-2">
                                            <a href="/kategori-usia/<?= e((string) $row['id']) ?>/ubah" class="btn-secondary min-h-touch px-3 py-1.5 text-sm">Ubah</a>
                                            <form method="post" action="/kategori-usia/<?= e((string) $row['id']) ?>/aktif"
                                                  data-confirm="1"
                                                  data-confirm-title="<?= $aktif ? 'Nonaktifkan kategori?' : 'Aktifkan kategori?' ?>"
                                                  data-confirm-text="<?= $aktif ? 'Peserta pada rentang usia ini akan tampil tanpa kategori.' : 'Kategori akan dipakai kembali untuk menghitung usia peserta.' ?>"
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
