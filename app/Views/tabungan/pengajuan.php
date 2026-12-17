<?php

declare(strict_types=1);

/**
 * @var array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int} $pengajuan
 * @var array{status: string, jenis: string} $filters
 * @var bool $canApprove
 * @var int $menungguCount
 */
?>
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="font-heading text-xl font-bold text-foreground">Pengajuan Tabungan Muda-Mudi</h2>
            <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                Setujui atau tolak pengajuan setoran dan penarikan tabungan dari muda-mudi.
                <?php if ($menungguCount > 0): ?>
                    <span class="ml-1 inline-flex items-center rounded-full bg-amber-500/15 px-2.5 py-0.5 text-xs font-semibold text-amber-700 dark:text-amber-300">
                        <?= $menungguCount ?> menunggu
                    </span>
                <?php endif; ?>
            </p>
        </div>
        <a href="/tabungan" class="btn-secondary">Kembali ke Rekap Tabungan</a>
    </div>

    <div class="card p-5">
        <form method="get" action="/tabungan/pengajuan" class="flex flex-wrap items-end gap-3">
            <div class="min-w-[180px]">
                <label class="label" for="filter_status">Status</label>
                <select id="filter_status" name="status" class="input">
                    <option value="">Semua Status</option>
                    <option value="menunggu" <?= $filters['status'] === 'menunggu' ? 'selected' : '' ?>>Menunggu</option>
                    <option value="disetujui" <?= $filters['status'] === 'disetujui' ? 'selected' : '' ?>>Disetujui</option>
                    <option value="ditolak" <?= $filters['status'] === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                    <option value="dibatalkan" <?= $filters['status'] === 'dibatalkan' ? 'selected' : '' ?>>Dibatalkan</option>
                </select>
            </div>
            <div class="min-w-[180px]">
                <label class="label" for="filter_jenis">Jenis</label>
                <select id="filter_jenis" name="jenis" class="input">
                    <option value="">Semua Jenis</option>
                    <option value="setor" <?= $filters['jenis'] === 'setor' ? 'selected' : '' ?>>Setor</option>
                    <option value="tarik" <?= $filters['jenis'] === 'tarik' ? 'selected' : '' ?>>Tarik</option>
                </select>
            </div>
            <button type="submit" class="btn-primary">Filter</button>
            <a href="/tabungan/pengajuan" class="btn-secondary">Reset</a>
        </form>
    </div>

    <div class="card overflow-hidden p-0">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-muted text-left text-xs font-semibold text-[var(--color-muted-foreground)]">
                    <tr>
                        <th class="px-4 py-3">Tanggal</th>
                        <th class="px-4 py-3">Muda-Mudi</th>
                        <th class="px-4 py-3">Jenis</th>
                        <th class="px-4 py-3 text-right">Nominal</th>
                        <th class="px-4 py-3">Metode & Bukti</th>
                        <th class="px-4 py-3">Catatan</th>
                        <th class="px-4 py-3">Status</th>
                        <?php if ($canApprove): ?>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <?php if ($pengajuan['items'] === []): ?>
                        <tr>
                            <td colspan="<?= $canApprove ? 8 : 7 ?>" class="px-4 py-8 text-center text-[var(--color-muted-foreground)]">
                                Belum ada data pengajuan tabungan.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($pengajuan['items'] as $row): ?>
                            <tr class="hover:bg-muted/50">
                                <td class="whitespace-nowrap px-4 py-3 text-xs text-[var(--color-muted-foreground)]">
                                    <?= e((string) $row['created_at']) ?>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-medium text-foreground"><?= e((string) $row['peserta_nama']) ?></p>
                                    <p class="text-xs text-[var(--color-muted-foreground)]"><?= e((string) $row['kelompok_nama']) ?></p>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <?php if ($row['jenis'] === 'setor'): ?>
                                        <span class="badge-success">Setor</span>
                                    <?php else: ?>
                                        <span class="badge-danger">Tarik</span>
                                    <?php endif; ?>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-semibold <?= $row['jenis'] === 'setor' ? 'text-primary' : 'text-destructive' ?>">
                                    Rp <?= number_format((int) $row['nominal'], 0, ',', '.') ?>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-xs">
                                    <?php if (!empty($row['metode'])): ?>
                                        <span class="font-medium text-foreground"><?= e(strtoupper((string) $row['metode'])) ?></span>
                                    <?php else: ?>
                                        <span class="text-[var(--color-muted-foreground)]">-</span>
                                    <?php endif; ?>
                                    <?php if (!empty($row['bukti_path'])): ?>
                                        <div>
                                            <a href="/tabungan/pengajuan/<?= (int) $row['id'] ?>/bukti" target="_blank" rel="noopener" class="text-primary hover:underline">Lihat Bukti</a>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="max-w-xs px-4 py-3 text-xs text-foreground">
                                    <?= e((string) ($row['catatan'] ?: '-')) ?>
                                </td>
                                <td class="px-4 py-3 text-xs">
                                    <?php if ($row['status'] === 'disetujui'): ?>
                                        <span class="badge-success">Disetujui</span>
                                    <?php elseif ($row['status'] === 'ditolak'): ?>
                                        <span class="badge-danger">Ditolak</span>
                                        <?php if (!empty($row['alasan_penolakan'])): ?>
                                            <p class="mt-1 text-destructive"><?= e((string) $row['alasan_penolakan']) ?></p>
                                        <?php endif; ?>
                                    <?php elseif ($row['status'] === 'dibatalkan'): ?>
                                        <span class="badge-muted">Dibatalkan</span>
                                    <?php else: ?>
                                        <span class="badge-warning">Menunggu</span>
                                    <?php endif; ?>
                                    <?php if (!empty($row['pemroses_nama'])): ?>
                                        <p class="mt-1 text-[var(--color-muted-foreground)]">Oleh: <?= e((string) $row['pemroses_nama']) ?></p>
                                    <?php endif; ?>
                                </td>
                                <?php if ($canApprove): ?>
                                    <td class="px-4 py-3 text-right">
                                        <?php if ($row['status'] === 'menunggu'): ?>
                                            <div class="flex flex-col items-end gap-2">
                                                <form method="post"
                                                      action="/tabungan/pengajuan/<?= (int) $row['id'] ?>/setujui"
                                                      data-confirm="1"
                                                      data-confirm-title="Setujui pengajuan ini?"
                                                      data-confirm-text="Saldo muda-mudi akan langsung diperbarui sesuai transaksi."
                                                      data-confirm-button="Ya, setujui">
                                                    <?= csrf_field() ?>
                                                    <button type="submit" class="btn-primary px-3 py-1.5 text-xs">Setujui</button>
                                                </form>
                                                <form method="post"
                                                      action="/tabungan/pengajuan/<?= (int) $row['id'] ?>/tolak"
                                                      class="flex items-center gap-1.5"
                                                      data-confirm="1"
                                                      data-confirm-title="Tolak pengajuan ini?"
                                                      data-confirm-text="Alasan penolakan akan ditampilkan ke muda-mudi."
                                                      data-confirm-button="Ya, tolak">
                                                    <?= csrf_field() ?>
                                                    <input type="text"
                                                           name="alasan_penolakan"
                                                           required
                                                           maxlength="255"
                                                           placeholder="Alasan penolakan..."
                                                           aria-label="Alasan penolakan"
                                                           class="input h-8 w-44 text-xs">
                                                    <button type="submit" class="btn-danger px-3 py-1.5 text-xs">Tolak</button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-xs text-[var(--color-muted-foreground)]">-</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pengajuan['total_pages'] > 1): ?>
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border px-4 py-3 text-sm">
                <span class="text-[var(--color-muted-foreground)]">Halaman <?= $pengajuan['page'] ?> dari <?= $pengajuan['total_pages'] ?> (<?= $pengajuan['total'] ?> data)</span>
                <div class="flex gap-2">
                    <?php if ($pengajuan['page'] > 1): ?>
                        <a href="/tabungan/pengajuan?<?= e(http_build_query(['status' => $filters['status'], 'jenis' => $filters['jenis'], 'page' => $pengajuan['page'] - 1])) ?>" class="btn-secondary px-3 py-1.5 text-xs">Sebelumnya</a>
                    <?php endif; ?>
                    <?php if ($pengajuan['page'] < $pengajuan['total_pages']): ?>
                        <a href="/tabungan/pengajuan?<?= e(http_build_query(['status' => $filters['status'], 'jenis' => $filters['jenis'], 'page' => $pengajuan['page'] + 1])) ?>" class="btn-secondary px-3 py-1.5 text-xs">Berikutnya</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
