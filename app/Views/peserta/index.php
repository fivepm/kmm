<?php

declare(strict_types=1);

/** @var array<int, array<string, mixed>> $rows */
/** @var int $total */
/** @var int $halaman */
/** @var int $perHalaman */
/** @var int $totalHalaman */
/** @var array<string, mixed> $filter */
/** @var array<int, array<string, mixed>> $kategoriOpsi */
/** @var array<int, array{id: int, nama: string}> $kelompokOpsi */
/** @var bool $bisaTulis */
/** @var bool $bisaFoto */
/** @var int $jumlahMenungguFoto */

$buatUrl = static function (array $ubah) use ($filter): string {
    $params = array_merge($filter, $ubah);
    $bersih = [];
    foreach ($params as $kunci => $nilai) {
        if ($nilai === null || $nilai === '' || ($kunci === 'status' && $nilai === 'semua')) {
            continue;
        }
        $bersih[$kunci] = (string) $nilai;
    }

    return '/peserta' . ($bersih === [] ? '' : '?' . http_build_query($bersih));
};

$dari = $total === 0 ? 0 : (($halaman - 1) * $perHalaman) + 1;
$sampai = min($total, $halaman * $perHalaman);
?>
<div class="space-y-6">
    <section class="card">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex items-start gap-4">
                <span class="icon-tile"><?= icon_svg('user') ?></span>
                <div>
                    <p class="eyebrow">Data master</p>
                    <h2 class="mt-0.5 font-heading text-xl font-bold">Muda-Mudi KMM</h2>
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                        Menampilkan <?= e((string) $dari) ?>–<?= e((string) $sampai) ?> dari <?= e((string) $total) ?> muda-mudi sesuai cakupan Anda.
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <?php if ($bisaFoto && $jumlahMenungguFoto > 0): ?>
                    <a href="/foto" class="btn-secondary">
                        <?= icon_svg('camera', 'h-4 w-4') ?>
                        Permohonan Foto (<?= e((string) $jumlahMenungguFoto) ?>)
                    </a>
                <?php endif; ?>
                <?php if ($bisaTulis): ?>
                    <a href="/peserta/tambah" class="btn-primary">
                        <?= icon_svg('user', 'h-4 w-4') ?>
                        Tambah Muda-Mudi
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <form method="get" action="/peserta" class="card">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <label for="q" class="label">Cari nama</label>
                <input id="q" name="q" type="search" class="input" value="<?= e((string) ($filter['q'] ?? '')) ?>" placeholder="Nama muda-mudi">
            </div>
            <div>
                <label for="kelompok" class="label">Kelompok</label>
                <?php if ($kelompokOpsi === []): ?>
                    <input id="kelompok" class="input" value="<?= e((string) ($principal['kelompok_nama'] ?? 'Kelompok Anda')) ?>" disabled>
                <?php else: ?>
                    <select id="kelompok" name="kelompok" class="input">
                        <option value="">Semua kelompok</option>
                        <?php foreach ($kelompokOpsi as $opsi): ?>
                            <option value="<?= e((string) $opsi['id']) ?>" <?= (string) ($filter['kelompok'] ?? '') === (string) $opsi['id'] ? 'selected' : '' ?>>
                                <?= e($opsi['nama']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>
            <div>
                <label for="kategori" class="label">Kategori usia</label>
                <select id="kategori" name="kategori" class="input">
                    <option value="">Semua kategori</option>
                    <?php foreach ($kategoriOpsi as $opsi): ?>
                        <option value="<?= e((string) $opsi['id']) ?>" <?= (string) ($filter['kategori'] ?? '') === (string) $opsi['id'] ? 'selected' : '' ?>>
                            <?= e((string) $opsi['nama']) ?>
                        </option>
                    <?php endforeach; ?>
                    <option value="belum" <?= (string) ($filter['kategori'] ?? '') === 'belum' ? 'selected' : '' ?>>Belum berkategori</option>
                </select>
            </div>
            <div>
                <label for="status" class="label">Status</label>
                <select id="status" name="status" class="input">
                    <?php foreach (['semua' => 'Semua status', 'aktif' => 'Aktif', 'nonaktif' => 'Nonaktif'] as $nilai => $label): ?>
                        <option value="<?= e($nilai) ?>" <?= (string) ($filter['status'] ?? 'semua') === $nilai ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="mt-4 flex flex-wrap justify-end gap-2">
            <a href="/peserta" class="btn-ghost">Reset</a>
            <button type="submit" class="btn-secondary">
                <?= icon_svg('info', 'h-4 w-4') ?>
                Terapkan Filter
            </button>
        </div>
    </form>

    <?php if ($bisaTulis && $total > 0): ?>
        <div class="card">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-3">
                    <span class="icon-tile"><?= icon_svg('qr-code') ?></span>
                    <div>
                        <h3 class="font-heading text-base font-semibold">Cetak QR massal</h3>
                        <p class="text-sm text-[var(--color-muted-foreground)]">Semua QR muda-mudi aktif dalam cakupan akan dibuat ulang. QR lama langsung tidak berlaku.</p>
                    </div>
                </div>
                <form method="post" action="/peserta/qr-massal"
                      data-confirm="1"
                      data-confirm-title="Regenerasi QR massal?"
                      data-confirm-text="Semua QR muda-mudi dalam cakupan Anda akan diganti dan QR lama tidak bisa dipakai lagi. Lanjutkan?"
                      data-confirm-button="Ya, buat QR baru">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn-secondary"><?= icon_svg('refresh', 'h-4 w-4') ?>Regenerasi QR Massal</button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <section class="card overflow-hidden p-0" aria-labelledby="daftar-peserta-title">
        <div class="border-b border-border p-4">
            <h3 id="daftar-peserta-title" class="font-heading text-base font-semibold">Daftar muda-mudi</h3>
        </div>

        <?php if ($rows === []): ?>
            <div class="p-6">
                <div class="callout">
                    <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                    <span>Tidak ada muda-mudi yang cocok dengan filter ini.</span>
                </div>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead class="bg-muted text-[var(--color-muted-foreground)]">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-semibold">Foto</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Nama</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Kelompok</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Usia</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Kategori</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Status</th>
                            <th scope="col" class="px-4 py-3 text-right font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <?php foreach ($rows as $row): ?>
                            <?php $aktif = (int) ($row['aktif'] ?? 0) === 1; ?>
                            <tr>
                                <td class="px-4 py-3">
                                    <img src="/muda-mudi/<?= e((string) $row['id']) ?>/foto" alt="Foto <?= e((string) $row['nama']) ?>"
                                         class="h-14 w-11 rounded-lg border border-border object-cover" width="44" height="56" loading="lazy">
                                </td>
                                <td class="px-4 py-3">
                                    <a href="/muda-mudi/<?= e((string) $row['id']) ?>" class="font-semibold text-primary hover:underline"><?= e((string) $row['nama']) ?></a>
                                    <p class="text-xs text-[var(--color-muted-foreground)]"><?= ($row['jenis_kelamin'] ?? '') === 'L' ? 'Laki-laki' : 'Perempuan' ?></p>
                                </td>
                                <td class="px-4 py-3"><?= e((string) ($row['kelompok_nama'] ?? '-')) ?></td>
                                <td class="px-4 py-3"><?= e((string) ($row['usia'] ?? '-')) ?> th</td>
                                <td class="px-4 py-3">
                                    <?php if (!empty($row['kategori_usia'])): ?>
                                        <span class="badge"><?= e((string) $row['kategori_usia']) ?></span>
                                    <?php else: ?>
                                        <span class="text-[var(--color-muted-foreground)]">Belum ada</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="badge <?= $aktif ? 'text-primary' : '' ?>">
                                        <span class="status-dot mr-1.5 <?= $aktif ? '' : 'bg-[var(--color-muted-foreground)]' ?>"></span>
                                        <?= $aktif ? 'Aktif' : 'Nonaktif' ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap items-center justify-end gap-2">
                                        <a href="/muda-mudi/<?= e((string) $row['id']) ?>" class="btn-ghost min-h-touch px-3 py-1.5 text-sm">Detail</a>
                                        <?php if ($bisaTulis): ?>
                                            <a href="/muda-mudi/<?= e((string) $row['id']) ?>/ubah" class="btn-secondary min-h-touch px-3 py-1.5 text-sm">Ubah</a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalHalaman > 1): ?>
                <nav class="flex flex-wrap items-center justify-between gap-3 border-t border-border p-4" aria-label="Navigasi halaman muda-mudi">
                    <p class="text-sm text-[var(--color-muted-foreground)]">Halaman <?= e((string) $halaman) ?> dari <?= e((string) $totalHalaman) ?></p>
                    <div class="flex gap-2">
                        <?php if ($halaman > 1): ?>
                            <a href="<?= e($buatUrl(['halaman' => $halaman - 1])) ?>" class="btn-secondary min-h-touch px-3 py-1.5 text-sm">Sebelumnya</a>
                        <?php endif; ?>
                        <?php if ($halaman < $totalHalaman): ?>
                            <a href="<?= e($buatUrl(['halaman' => $halaman + 1])) ?>" class="btn-secondary min-h-touch px-3 py-1.5 text-sm">Berikutnya</a>
                        <?php endif; ?>
                    </div>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>
