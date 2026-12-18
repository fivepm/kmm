<?php

declare(strict_types=1);

/**
 * @var int $saldo
 * @var int $saldoTersedia
 * @var list<array<string, mixed>> $riwayat
 * @var list<array<string, mixed>> $pengajuanList
 * @var bool $qrisTersedia
 * @var bool $hasMenungguSetor
 * @var bool $hasMenungguTarik
 */
?>
<div class="space-y-5 pb-6">
    <div>
        <h2 class="font-heading text-xl font-bold text-foreground">Tabungan Saya</h2>
        <p class="text-xs text-[var(--color-muted-foreground)]">Saldo, pengajuan setoran/penarikan, dan riwayat tabungan Anda.</p>
    </div>

    <div class="card border-primary/30 bg-primary-soft/50 p-5">
        <p class="text-xs font-semibold text-primary">Saldo Tabungan Saat Ini</p>
        <p class="mt-1 font-heading text-2xl font-bold text-foreground">Rp <?= number_format($saldo, 0, ',', '.') ?></p>
        <?php if ($saldoTersedia !== $saldo): ?>
            <p class="mt-1.5 text-xs text-[var(--color-muted-foreground)]">
                Saldo tersedia untuk penarikan: <strong class="text-foreground">Rp <?= number_format(max(0, $saldoTersedia), 0, ',', '.') ?></strong>
                (dikurangi pengajuan penarikan yang masih menunggu).
            </p>
        <?php endif; ?>

        <div class="mt-4 flex flex-wrap gap-2">
            <button type="button"
                    id="btn-toggle-setor"
                    class="btn-primary"
                    <?= $hasMenungguSetor ? 'disabled aria-disabled="true"' : '' ?>>
                Ajukan Setoran
            </button>
            <button type="button"
                    id="btn-toggle-tarik"
                    class="btn-secondary"
                    <?= ($hasMenungguTarik || $saldoTersedia <= 0) ? 'disabled aria-disabled="true"' : '' ?>>
                Ajukan Penarikan
            </button>
        </div>
        <?php if ($hasMenungguSetor || $hasMenungguTarik): ?>
            <p class="mt-2 text-xs text-[var(--color-muted-foreground)]">
                <?= $hasMenungguSetor ? 'Anda masih memiliki pengajuan setoran yang menunggu diproses. ' : '' ?>
                <?= $hasMenungguTarik ? 'Anda masih memiliki pengajuan penarikan yang menunggu diproses.' : '' ?>
            </p>
        <?php endif; ?>
    </div>

    <?php if (!$hasMenungguSetor): ?>
        <div id="panel-ajukan-setor" class="card hidden p-5">
            <div class="flex items-center justify-between gap-2">
                <h2 class="font-heading text-base font-semibold text-foreground">Ajukan Setoran Tabungan</h2>
                <button type="button" data-close-panel="panel-ajukan-setor" class="btn-ghost px-2 py-1 text-xs">Tutup</button>
            </div>
            <form method="post" action="/tabungan/ajukan" enctype="multipart/form-data" class="mt-4 space-y-4">
                <?= csrf_field() ?>
                <input type="hidden" name="jenis" value="setor">

                <div>
                    <label class="label" for="setor_nominal">Nominal Setoran (Rp) *</label>
                    <input id="setor_nominal" type="number" name="nominal" min="1" step="1" required placeholder="Contoh: 25000" class="input">
                </div>

                <div>
                    <label class="label" for="setor_metode">Metode Setoran *</label>
                    <select id="setor_metode" name="metode" required class="input">
                        <option value="tunai">Tunai (serahkan ke bendahara)</option>
                        <option value="qris" <?= $qrisTersedia ? '' : 'disabled' ?>>
                            QRIS<?= $qrisTersedia ? '' : ' (belum tersedia — gambar QRIS belum diunggah)' ?>
                        </option>
                    </select>
                    <?php if (!$qrisTersedia): ?>
                        <p class="mt-1 text-xs text-[var(--color-muted-foreground)]">Opsi QRIS dinonaktifkan karena gambar QRIS statis belum diunggah oleh admin.</p>
                    <?php endif; ?>
                </div>

                <div id="setor-qris-box" class="hidden space-y-3 rounded-xl border border-border bg-muted/40 p-4 text-center">
                    <?php if ($qrisTersedia): ?>
                        <p class="text-xs font-medium text-foreground">Pindai QRIS berikut untuk melakukan transfer:</p>
                        <img src="/qris/gambar" alt="QRIS KMM Desa" class="qr-canvas mx-auto max-h-60 rounded-lg border border-border-accent p-2">
                        <div class="text-left">
                            <label class="label" for="setor_bukti">Bukti Transfer (JPG, PNG, WebP, atau PDF, maks 5 MB) *</label>
                            <input id="setor_bukti" type="file" name="bukti" accept="image/jpeg,image/png,image/webp,application/pdf" class="input">
                        </div>
                    <?php else: ?>
                        <p class="text-xs text-[var(--color-muted-foreground)]">Gambar QRIS belum tersedia.</p>
                    <?php endif; ?>
                </div>

                <div>
                    <label class="label" for="setor_catatan">Catatan (opsional)</label>
                    <input id="setor_catatan" type="text" name="catatan" maxlength="255" placeholder="Contoh: Setoran bulan ini" class="input">
                </div>

                <button type="submit" class="btn-primary w-full sm:w-auto">Kirim Pengajuan Setoran</button>
            </form>
        </div>
    <?php endif; ?>

    <?php if (!$hasMenungguTarik && $saldoTersedia > 0): ?>
        <div id="panel-ajukan-tarik" class="card hidden p-5">
            <div class="flex items-center justify-between gap-2">
                <h2 class="font-heading text-base font-semibold text-foreground">Ajukan Penarikan Tabungan</h2>
                <button type="button" data-close-panel="panel-ajukan-tarik" class="btn-ghost px-2 py-1 text-xs">Tutup</button>
            </div>
            <p class="mt-1 text-xs text-[var(--color-muted-foreground)]">
                Saldo tersedia untuk penarikan: <strong class="text-foreground">Rp <?= number_format($saldoTersedia, 0, ',', '.') ?></strong>
            </p>
            <form method="post" action="/tabungan/ajukan" class="mt-4 space-y-4">
                <?= csrf_field() ?>
                <input type="hidden" name="jenis" value="tarik">

                <div>
                    <label class="label" for="tarik_nominal">Nominal Penarikan (Rp) *</label>
                    <input id="tarik_nominal" type="number" name="nominal" min="1" max="<?= $saldoTersedia ?>" step="1" required placeholder="Maksimal <?= $saldoTersedia ?>" class="input">
                </div>

                <div>
                    <label class="label" for="tarik_catatan">Catatan (opsional)</label>
                    <input id="tarik_catatan" type="text" name="catatan" maxlength="255" placeholder="Contoh: Keperluan acara" class="input">
                </div>

                <button type="submit" class="btn-primary w-full sm:w-auto">Kirim Pengajuan Penarikan</button>
            </form>
        </div>
    <?php endif; ?>

    <div class="card p-5">
        <h2 class="font-heading text-base font-semibold text-foreground">Pengajuan Tabungan Saya</h2>
        <?php if ($pengajuanList === []): ?>
            <p class="mt-3 text-sm text-[var(--color-muted-foreground)]">Belum ada pengajuan setoran atau penarikan.</p>
        <?php else: ?>
            <div class="mt-3 space-y-3">
                <?php foreach ($pengajuanList as $pg): ?>
                    <div class="rounded-xl border border-border p-3.5">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="font-semibold text-foreground">
                                    <?= $pg['jenis'] === 'setor' ? 'Pengajuan Setoran' : 'Pengajuan Penarikan' ?>
                                    <?php if (!empty($pg['metode'])): ?>
                                        <span class="text-xs font-normal text-[var(--color-muted-foreground)]">(<?= e(strtoupper((string) $pg['metode'])) ?>)</span>
                                    <?php endif; ?>
                                </p>
                                <p class="text-xs text-[var(--color-muted-foreground)]"><?= e((string) $pg['created_at']) ?></p>
                                <?php if (!empty($pg['catatan'])): ?>
                                    <p class="mt-1 text-xs text-foreground">Catatan: <?= e((string) $pg['catatan']) ?></p>
                                <?php endif; ?>
                                <?php if (!empty($pg['bukti_path'])): ?>
                                    <p class="mt-1 text-xs">
                                        <a href="/tabungan/pengajuan/<?= (int) $pg['id'] ?>/bukti" target="_blank" rel="noopener" class="text-primary hover:underline">Lihat Bukti Transfer</a>
                                    </p>
                                <?php endif; ?>
                                <?php if ($pg['status'] === 'ditolak' && !empty($pg['alasan_penolakan'])): ?>
                                    <p class="mt-1 text-xs text-destructive">Alasan penolakan: <?= e((string) $pg['alasan_penolakan']) ?></p>
                                <?php endif; ?>
                            </div>

                            <div class="shrink-0 text-right">
                                <p class="font-bold <?= $pg['jenis'] === 'setor' ? 'text-primary' : 'text-destructive' ?>">
                                    <?= $pg['jenis'] === 'setor' ? '+' : '-' ?>Rp <?= number_format((int) $pg['nominal'], 0, ',', '.') ?>
                                </p>
                                <div class="mt-1">
                                    <?php if ($pg['status'] === 'disetujui'): ?>
                                        <span class="badge-success">Disetujui</span>
                                    <?php elseif ($pg['status'] === 'ditolak'): ?>
                                        <span class="badge-danger">Ditolak</span>
                                    <?php elseif ($pg['status'] === 'dibatalkan'): ?>
                                        <span class="badge-muted">Dibatalkan</span>
                                    <?php else: ?>
                                        <span class="badge-warning">Menunggu</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <?php if ($pg['status'] === 'menunggu'): ?>
                            <div class="mt-3 flex justify-end border-t border-border pt-2.5">
                                <form method="post"
                                      action="/tabungan/pengajuan/<?= (int) $pg['id'] ?>/batal"
                                      data-confirm="1"
                                      data-confirm-title="Batalkan pengajuan ini?"
                                      data-confirm-text="Pengajuan yang dibatalkan tidak akan diproses oleh bendahara."
                                      data-confirm-button="Ya, batalkan">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn-danger px-3 py-1.5 text-xs">Batalkan</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="card p-5">
        <h2 class="font-heading text-base font-semibold text-foreground">Riwayat Transaksi</h2>
        <?php if ($riwayat === []): ?>
            <p class="mt-3 text-sm text-[var(--color-muted-foreground)]">Belum ada transaksi tabungan.</p>
        <?php else: ?>
            <div class="mt-3 space-y-2.5">
                <?php foreach ($riwayat as $row): ?>
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-border p-3">
                        <div class="min-w-0">
                            <p class="font-medium text-foreground"><?= e((string) ($row['keterangan'] ?: ($row['jenis'] === 'setor' ? 'Setoran Tabungan' : 'Penarikan Tabungan'))) ?></p>
                            <p class="text-xs text-[var(--color-muted-foreground)]"><?= e((string) $row['tanggal']) ?></p>
                        </div>
                        <div class="shrink-0 text-right">
                            <p class="font-bold <?= $row['jenis'] === 'setor' ? 'text-primary' : 'text-destructive' ?>">
                                <?= $row['jenis'] === 'setor' ? '+' : '-' ?>Rp <?= number_format((int) $row['nominal'], 0, ',', '.') ?>
                            </p>
                            <span class="text-xs text-[var(--color-muted-foreground)]"><?= e(ucfirst((string) $row['jenis'])) ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    var btnSetor = document.getElementById('btn-toggle-setor');
    var btnTarik = document.getElementById('btn-toggle-tarik');
    var panelSetor = document.getElementById('panel-ajukan-setor');
    var panelTarik = document.getElementById('panel-ajukan-tarik');

    if (btnSetor && panelSetor) {
        btnSetor.addEventListener('click', function () {
            panelSetor.classList.toggle('hidden');
            if (panelTarik) panelTarik.classList.add('hidden');
        });
    }
    if (btnTarik && panelTarik) {
        btnTarik.addEventListener('click', function () {
            panelTarik.classList.toggle('hidden');
            if (panelSetor) panelSetor.classList.add('hidden');
        });
    }
    document.querySelectorAll('[data-close-panel]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var target = document.getElementById(btn.getAttribute('data-close-panel'));
            if (target) target.classList.add('hidden');
        });
    });

    var metodeSelect = document.getElementById('setor_metode');
    var qrisBox = document.getElementById('setor-qris-box');
    var buktiInput = document.getElementById('setor_bukti');
    if (metodeSelect && qrisBox) {
        var syncQris = function () {
            var isQris = metodeSelect.value === 'qris';
            qrisBox.classList.toggle('hidden', !isQris);
            if (buktiInput) {
                buktiInput.required = isQris;
            }
        };
        metodeSelect.addEventListener('change', syncQris);
        syncQris();
    }
})();
</script>
