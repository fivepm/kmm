<?php

declare(strict_types=1);

/**
 * @var array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int, total_saldo_desa: int} $rekap
 * @var string $q
 * @var bool $canWrite
 * @var list<array<string, mixed>> $pesertaList
 * @var bool $canReadPengajuan
 * @var int $pengajuanMenungguCount
 */
?>
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="font-heading text-xl font-bold text-foreground">Tabungan Muda-Mudi</h2>
            <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Setoran dan penarikan manual tabungan muda-mudi. Saldo dijamin tidak pernah negatif.</p>
        </div>
        <?php if (!empty($canReadPengajuan)): ?>
            <a href="/tabungan/pengajuan" class="btn-secondary">
                Pengajuan Muda-Mudi
                <?php if (!empty($pengajuanMenungguCount)): ?>
                    <span class="ml-1.5 inline-flex items-center rounded-full bg-amber-500/20 px-2 py-0.5 text-xs font-semibold text-amber-700 dark:text-amber-300">
                        <?= (int) $pengajuanMenungguCount ?>
                    </span>
                <?php endif; ?>
            </a>
        <?php endif; ?>
    </div>

    <div class="card border-primary/30 bg-primary-soft/50 p-5">
        <p class="text-xs font-semibold text-primary">Total Saldo Tabungan Seluruh Muda-Mudi</p>
        <p class="mt-2 font-heading text-2xl font-bold text-foreground">Rp <?= number_format($rekap['total_saldo_desa'], 0, ',', '.') ?></p>
    </div>

    <?php if ($canWrite): ?>
        <div class="card p-5">
            <h2 class="font-heading text-lg font-semibold text-foreground">Catat Setoran / Penarikan</h2>
            <form method="post" action="/tabungan" class="mt-4 grid gap-3 md:grid-cols-6">
                <?= csrf_field() ?>
                <div class="md:col-span-2">
                    <label class="label" for="tab_cari">Cari Muda-Mudi (ketik nama/kelompok)</label>
                    <input id="tab_cari" type="text" placeholder="Ketik untuk memfilter pilihan..." class="input">
                </div>
                <div class="md:col-span-2">
                    <label class="label" for="tab_peserta_id">Muda-Mudi *</label>
                    <select id="tab_peserta_id" name="peserta_id" required class="input">
                        <option value="">-- Pilih Muda-Mudi --</option>
                        <?php foreach ($pesertaList as $p): ?>
                            <option value="<?= (int) $p['id'] ?>">
                                <?= e((string) $p['nama']) ?> (<?= e((string) $p['kelompok_nama']) ?>) — Saldo: Rp <?= number_format((int) $p['saldo'], 0, ',', '.') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="label" for="tab_tanggal">Tanggal *</label>
                    <input id="tab_tanggal" type="date" name="tanggal" value="<?= e(date('Y-m-d')) ?>" required class="input">
                </div>
                <div>
                    <label class="label" for="tab_jenis">Jenis *</label>
                    <select id="tab_jenis" name="jenis" required class="input">
                        <option value="setor">Setor (+)</option>
                        <option value="tarik">Tarik (-)</option>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="label" for="tab_nominal">Nominal (Rp) *</label>
                    <input id="tab_nominal" type="number" min="1" step="1" name="nominal" required placeholder="Contoh: 25000" class="input">
                </div>
                <div class="md:col-span-3">
                    <label class="label" for="tab_keterangan">Keterangan</label>
                    <input id="tab_keterangan" type="text" maxlength="255" name="keterangan" placeholder="Opsional..." class="input">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="btn-primary w-full">Simpan</button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <div class="card p-5">
        <form method="get" action="/tabungan" class="flex flex-wrap items-end gap-3">
            <div class="flex-1 min-w-[220px]">
                <label class="label" for="rekap_q">Cari Muda-Mudi atau Kelompok</label>
                <input id="rekap_q" type="text" name="q" value="<?= e($q) ?>" placeholder="Nama muda-mudi atau kelompok..." class="input">
            </div>
            <button type="submit" class="btn-primary">Cari</button>
            <a href="/tabungan" class="btn-secondary">Reset</a>
        </form>
    </div>

    <div class="card overflow-hidden p-0">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-muted text-left text-xs font-semibold text-[var(--color-muted-foreground)]">
                    <tr>
                        <th class="px-4 py-3">Muda-Mudi</th>
                        <th class="px-4 py-3">Kelompok</th>
                        <th class="px-4 py-3 text-right">Total Setor</th>
                        <th class="px-4 py-3 text-right">Total Tarik</th>
                        <th class="px-4 py-3 text-right">Saldo</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <?php if ($rekap['items'] === []): ?>
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-[var(--color-muted-foreground)]">Belum ada data muda-mudi.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rekap['items'] as $row): ?>
                            <tr class="hover:bg-muted/50">
                                <td class="px-4 py-3 font-medium text-foreground"><?= e((string) $row['peserta_nama']) ?></td>
                                <td class="px-4 py-3 text-[var(--color-muted-foreground)]"><?= e((string) $row['kelompok_nama']) ?></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right text-primary">Rp <?= number_format((int) $row['total_setor'], 0, ',', '.') ?></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right text-destructive">Rp <?= number_format((int) $row['total_tarik'], 0, ',', '.') ?></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-bold text-foreground">Rp <?= number_format((int) $row['saldo'], 0, ',', '.') ?></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <a href="/tabungan/muda-mudi/<?= (int) $row['peserta_id'] ?>" class="inline-flex min-h-touch items-center text-primary hover:underline">Riwayat</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($rekap['total_pages'] > 1): ?>
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border px-4 py-3 text-sm">
                <span class="text-[var(--color-muted-foreground)]">Halaman <?= $rekap['page'] ?> dari <?= $rekap['total_pages'] ?></span>
                <div class="flex gap-2">
                    <?php if ($rekap['page'] > 1): ?>
                        <a href="/tabungan?<?= e(http_build_query(['q' => $q, 'page' => $rekap['page'] - 1])) ?>" class="btn-secondary">Sebelumnya</a>
                    <?php endif; ?>
                    <?php if ($rekap['page'] < $rekap['total_pages']): ?>
                        <a href="/tabungan?<?= e(http_build_query(['q' => $q, 'page' => $rekap['page'] + 1])) ?>" class="btn-secondary">Berikutnya</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canWrite): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var input = document.getElementById('tab_cari');
    var select = document.getElementById('tab_peserta_id');
    if (!input || !select) return;

    var timer = null;
    input.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () {
            fetch('/tabungan/cari-muda-mudi?q=' + encodeURIComponent(input.value), {
                headers: { 'Accept': 'application/json' }
            })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                var items = Array.isArray(res.items) ? res.items : [];
                select.innerHTML = '<option value="">-- Pilih Muda-Mudi --</option>';
                items.forEach(function (it) {
                    var opt = document.createElement('option');
                    opt.value = it.id;
                    opt.textContent = it.nama + ' (' + it.kelompok_nama + ') — Saldo: Rp ' + Number(it.saldo || 0).toLocaleString('id-ID');
                    select.appendChild(opt);
                });
            })
            .catch(function () {});
        }, 250);
    });
});
</script>
<?php endif; ?>
