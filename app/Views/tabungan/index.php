<?php

declare(strict_types=1);

/**
 * @var array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int, total_saldo_desa: int} $rekap
 * @var string $q
 * @var bool $canWrite
 * @var list<array<string, mixed>> $pesertaList
 */
?>
<div class="space-y-6">
    <div>
        <h1 class="font-display text-2xl font-bold text-text">Tabungan Peserta</h1>
        <p class="mt-1 text-sm text-muted">Setoran dan penarikan manual tabungan peserta. Saldo dijamin tidak pernah negatif.</p>
    </div>

    <div class="card border-primary/30 bg-primary/5 p-5">
        <p class="text-xs font-semibold uppercase tracking-wide text-primary">Total Saldo Tabungan Seluruh Peserta</p>
        <p class="mt-2 font-display text-2xl font-bold text-text">Rp <?= number_format($rekap['total_saldo_desa'], 0, ',', '.') ?></p>
    </div>

    <?php if ($canWrite): ?>
        <div class="card p-5">
            <h2 class="font-display text-lg font-semibold text-text">Catat Setoran / Penarikan</h2>
            <form method="post" action="/tabungan" class="mt-4 grid gap-3 md:grid-cols-6">
                <?= csrf_field() ?>
                <div class="md:col-span-2">
                    <label class="label-field" for="tab_cari">Cari Peserta (ketik nama/kelompok)</label>
                    <input id="tab_cari" type="text" placeholder="Ketik untuk memfilter pilihan..." class="input-field">
                </div>
                <div class="md:col-span-2">
                    <label class="label-field" for="tab_peserta_id">Peserta *</label>
                    <select id="tab_peserta_id" name="peserta_id" required class="input-field">
                        <option value="">-- Pilih Peserta --</option>
                        <?php foreach ($pesertaList as $p): ?>
                            <option value="<?= (int) $p['id'] ?>">
                                <?= e((string) $p['nama']) ?> (<?= e((string) $p['kelompok_nama']) ?>) — Saldo: Rp <?= number_format((int) $p['saldo'], 0, ',', '.') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="label-field" for="tab_tanggal">Tanggal *</label>
                    <input id="tab_tanggal" type="date" name="tanggal" value="<?= e(date('Y-m-d')) ?>" required class="input-field">
                </div>
                <div>
                    <label class="label-field" for="tab_jenis">Jenis *</label>
                    <select id="tab_jenis" name="jenis" required class="input-field">
                        <option value="setor">Setor (+)</option>
                        <option value="tarik">Tarik (-)</option>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="label-field" for="tab_nominal">Nominal (Rp) *</label>
                    <input id="tab_nominal" type="number" min="1" step="1" name="nominal" required placeholder="Contoh: 25000" class="input-field">
                </div>
                <div class="md:col-span-3">
                    <label class="label-field" for="tab_keterangan">Keterangan</label>
                    <input id="tab_keterangan" type="text" maxlength="255" name="keterangan" placeholder="Opsional..." class="input-field">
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
                <label class="label-field" for="rekap_q">Cari Peserta atau Kelompok</label>
                <input id="rekap_q" type="text" name="q" value="<?= e($q) ?>" placeholder="Nama peserta atau kelompok..." class="input-field">
            </div>
            <button type="submit" class="btn-primary">Cari</button>
            <a href="/tabungan" class="btn-secondary">Reset</a>
        </form>
    </div>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-subtle text-left text-xs font-semibold uppercase tracking-wide text-muted">
                    <tr>
                        <th class="px-4 py-3">Peserta</th>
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
                            <td colspan="6" class="px-4 py-8 text-center text-muted">Belum ada data peserta.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rekap['items'] as $row): ?>
                            <tr class="hover:bg-surface-subtle/60">
                                <td class="px-4 py-3 font-medium text-text"><?= e((string) $row['peserta_nama']) ?></td>
                                <td class="px-4 py-3 text-muted"><?= e((string) $row['kelompok_nama']) ?></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right text-emerald-600 dark:text-emerald-400">Rp <?= number_format((int) $row['total_setor'], 0, ',', '.') ?></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right text-rose-600 dark:text-rose-400">Rp <?= number_format((int) $row['total_tarik'], 0, ',', '.') ?></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-bold text-text">Rp <?= number_format((int) $row['saldo'], 0, ',', '.') ?></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <a href="/tabungan/peserta/<?= (int) $row['peserta_id'] ?>" class="text-primary hover:underline">Riwayat</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($rekap['total_pages'] > 1): ?>
            <div class="flex items-center justify-between border-t border-border px-4 py-3 text-sm">
                <span class="text-muted">Halaman <?= $rekap['page'] ?> dari <?= $rekap['total_pages'] ?></span>
                <div class="flex gap-2">
                    <?php if ($rekap['page'] > 1): ?>
                        <a href="/tabungan?<?= e(http_build_query(['q' => $q, 'page' => $rekap['page'] - 1])) ?>" class="btn-secondary py-1.5 px-3">Sebelumnya</a>
                    <?php endif; ?>
                    <?php if ($rekap['page'] < $rekap['total_pages']): ?>
                        <a href="/tabungan?<?= e(http_build_query(['q' => $q, 'page' => $rekap['page'] + 1])) ?>" class="btn-secondary py-1.5 px-3">Berikutnya</a>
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
            fetch('/tabungan/cari-peserta?q=' + encodeURIComponent(input.value), {
                headers: { 'Accept': 'application/json' }
            })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                var items = Array.isArray(res.items) ? res.items : [];
                select.innerHTML = '<option value="">-- Pilih Peserta --</option>';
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
