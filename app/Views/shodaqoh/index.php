<?php

declare(strict_types=1);

/**
 * @var array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int} $daftar
 * @var array{belum_count: int, total_dikonfirmasi: int} $ringkasan
 * @var array<string, string> $filters
 * @var bool $canWrite
 * @var bool $canConfirm
 * @var list<array<string, mixed>> $pesertaList
 */
?>
<div class="space-y-6">
    <div>
        <h2 class="font-heading text-xl font-bold text-foreground">Shodaqoh Kas Desa</h2>
        <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Input langsung atau konfirmasi pengajuan shodaqoh kas dari muda-mudi. Tunai masuk ke Cash, QRIS masuk ke Saldo.</p>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <div class="card p-5">
            <p class="text-xs font-semibold text-[var(--color-muted-foreground)]">Menunggu Konfirmasi</p>
            <p class="mt-2 font-heading text-2xl font-bold text-foreground"><?= $ringkasan['belum_count'] ?> pengajuan</p>
        </div>
        <div class="card p-5">
            <p class="text-xs font-semibold text-[var(--color-muted-foreground)]">Total Terkonfirmasi</p>
            <p class="mt-2 font-heading text-2xl font-bold text-primary">Rp <?= number_format($ringkasan['total_dikonfirmasi'], 0, ',', '.') ?></p>
        </div>
    </div>

    <?php if ($canWrite): ?>
        <div class="card p-5">
            <h2 class="font-heading text-lg font-semibold text-foreground">Input Langsung Bendahara</h2>
            <p class="mt-1 text-xs text-[var(--color-muted-foreground)]">Input langsung otomatis berstatus dikonfirmasi dan langsung menambah kas desa.</p>
            <form method="post" action="/shodaqoh" class="mt-4 grid gap-3 md:grid-cols-4">
                <?= csrf_field() ?>
                <div class="md:col-span-2">
                    <label class="label" for="shodaqoh_peserta_id">Muda-Mudi *</label>
                    <select id="shodaqoh_peserta_id" name="peserta_id" required class="input">
                        <option value="">-- Pilih Muda-Mudi --</option>
                        <?php foreach ($pesertaList as $p): ?>
                            <option value="<?= (int) $p['id'] ?>"><?= e((string) $p['nama']) ?> (<?= e((string) $p['kelompok_nama']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="label" for="shodaqoh_nominal">Nominal (Rp) *</label>
                    <input id="shodaqoh_nominal" type="number" min="1" step="1" name="nominal" required placeholder="Contoh: 50000" class="input">
                </div>
                <div>
                    <label class="label" for="shodaqoh_metode">Metode *</label>
                    <select id="shodaqoh_metode" name="metode" required class="input">
                        <option value="tunai">Tunai (Cash)</option>
                        <option value="qris">QRIS (Saldo)</option>
                    </select>
                </div>
                <div class="md:col-span-4 flex justify-end">
                    <button type="submit" class="btn-primary">Catat &amp; Konfirmasi</button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <div class="card p-5">
        <form method="get" action="/shodaqoh" class="grid gap-3 sm:grid-cols-4">
            <div>
                <label class="label" for="f_status">Status</label>
                <select id="f_status" name="status" class="input">
                    <option value="">Semua</option>
                    <option value="belum" <?= $filters['status'] === 'belum' ? 'selected' : '' ?>>Menunggu Konfirmasi</option>
                    <option value="dikonfirmasi" <?= $filters['status'] === 'dikonfirmasi' ? 'selected' : '' ?>>Dikonfirmasi</option>
                    <option value="ditolak" <?= $filters['status'] === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                </select>
            </div>
            <div>
                <label class="label" for="f_metode">Metode</label>
                <select id="f_metode" name="metode" class="input">
                    <option value="">Semua</option>
                    <option value="tunai" <?= $filters['metode'] === 'tunai' ? 'selected' : '' ?>>Tunai</option>
                    <option value="qris" <?= $filters['metode'] === 'qris' ? 'selected' : '' ?>>QRIS</option>
                </select>
            </div>
            <div>
                <label class="label" for="f_q">Cari Muda-Mudi / Kelompok</label>
                <input id="f_q" type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Nama muda-mudi..." class="input">
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="btn-primary w-full">Filter</button>
                <a href="/shodaqoh" class="btn-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="card overflow-hidden p-0">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-muted text-left text-xs font-semibold text-[var(--color-muted-foreground)]">
                    <tr>
                        <th class="px-4 py-3">Waktu</th>
                        <th class="px-4 py-3">Muda-Mudi</th>
                        <th class="px-4 py-3">Kelompok</th>
                        <th class="px-4 py-3 text-right">Nominal</th>
                        <th class="px-4 py-3">Metode</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Sumber</th>
                        <?php if ($canConfirm): ?>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <?php if ($daftar['items'] === []): ?>
                        <tr>
                            <td colspan="<?= $canConfirm ? 8 : 7 ?>" class="px-4 py-8 text-center text-[var(--color-muted-foreground)]">Belum ada data shodaqoh kas.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($daftar['items'] as $row): ?>
                            <tr class="hover:bg-muted/50">
                                <td class="whitespace-nowrap px-4 py-3 text-[var(--color-muted-foreground)]"><?= e((string) $row['created_at']) ?></td>
                                <td class="px-4 py-3 font-medium text-foreground"><?= e((string) $row['peserta_nama']) ?></td>
                                <td class="px-4 py-3 text-[var(--color-muted-foreground)]"><?= e((string) $row['kelompok_nama']) ?></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-semibold text-foreground">Rp <?= number_format((int) $row['nominal'], 0, ',', '.') ?></td>
                                <td class="whitespace-nowrap px-4 py-3 uppercase text-xs font-semibold text-[var(--color-muted-foreground)]"><?= e((string) $row['metode']) ?></td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <?php if ($row['status_konfirmasi'] === 'dikonfirmasi'): ?>
                                        <span class="badge-success">Dikonfirmasi</span>
                                    <?php elseif ($row['status_konfirmasi'] === 'ditolak'): ?>
                                        <span class="badge-danger">Ditolak</span>
                                    <?php else: ?>
                                        <span class="badge-warning">Menunggu</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 text-xs text-[var(--color-muted-foreground)]">
                                    <?= !empty($row['dibuat_oleh']) ? 'Input Bendahara (' . e((string) ($row['dibuat_oleh_nama'] ?? '')) . ')' : 'Pengajuan Peserta' ?>
                                </td>
                                <?php if ($canConfirm): ?>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <?php if ($row['status_konfirmasi'] === 'belum'): ?>
                                            <div class="inline-flex items-center gap-3">
                                                <form method="post" action="/shodaqoh/<?= (int) $row['id'] ?>/konfirmasi" data-confirm data-confirm-title="Konfirmasi shodaqoh?" data-confirm-text="Otomatis masuk sebagai pemasukan kas desa." data-confirm-button="Ya, konfirmasi">
                                                    <?= csrf_field() ?>
                                                    <button type="submit" class="inline-flex min-h-touch items-center text-primary hover:underline">Konfirmasi</button>
                                                </form>
                                                <form method="post" action="/shodaqoh/<?= (int) $row['id'] ?>/tolak" data-confirm data-confirm-title="Tolak pengajuan shodaqoh?" data-confirm-text="Pengajuan akan ditandai ditolak." data-confirm-button="Ya, tolak">
                                                    <?= csrf_field() ?>
                                                    <button type="submit" class="inline-flex min-h-touch items-center text-destructive hover:underline">Tolak</button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-xs text-[var(--color-muted-foreground)]"><?= e((string) ($row['dikonfirmasi_oleh_nama'] ?? '-')) ?></span>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($daftar['total_pages'] > 1): ?>
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border px-4 py-3 text-sm">
                <span class="text-[var(--color-muted-foreground)]">Halaman <?= $daftar['page'] ?> dari <?= $daftar['total_pages'] ?> (<?= $daftar['total'] ?> baris)</span>
                <div class="flex gap-2">
                    <?php if ($daftar['page'] > 1): ?>
                        <a href="/shodaqoh?<?= e(http_build_query(array_merge($filters, ['page' => $daftar['page'] - 1]))) ?>" class="btn-secondary">Sebelumnya</a>
                    <?php endif; ?>
                    <?php if ($daftar['page'] < $daftar['total_pages']): ?>
                        <a href="/shodaqoh?<?= e(http_build_query(array_merge($filters, ['page' => $daftar['page'] + 1]))) ?>" class="btn-secondary">Berikutnya</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
