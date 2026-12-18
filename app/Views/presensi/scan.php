<?php

declare(strict_types=1);

/** @var array<string, mixed> $sesi */
/** @var array<string, mixed> $jendela */

$sesiId = (int) $sesi['id'];
?>
<div class="mx-auto max-w-4xl space-y-6">
    <section class="card">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-4">
                <span class="icon-tile"><?= icon_svg('qr-code') ?></span>
                <div>
                    <p class="eyebrow">Scan presensi</p>
                    <h2 class="mt-0.5 font-heading text-xl font-bold"><?= e((string) $sesi['event_judul']) ?></h2>
                    <p class="mt-1 text-xs text-[var(--color-muted-foreground)]">
                        <?= e((string) $sesi['nama']) ?> ·
                        <?= e(date('d M Y H:i', strtotime((string) $sesi['mulai_at']))) ?> –
                        <?= e(date('H:i', strtotime((string) $sesi['selesai_at']))) ?> WIB
                        · Batas hadir: <?= e($jendela['batas_hadir_at']->format('H:i')) ?> WIB
                    </p>
                </div>
            </div>
            <a href="/presensi" class="btn-secondary shrink-0">Ganti Sesi</a>
        </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="font-heading text-base font-semibold">Kamera QR</h3>
                <span id="scan-status-badge" class="badge-info gap-1.5"><span class="status-dot-pulse" aria-hidden="true"></span>Menyiapkan kamera...</span>
            </div>

            <div id="qr-reader" class="overflow-hidden rounded-xl border border-border-accent bg-background"></div>

            <div class="flex flex-wrap gap-2">
                <button type="button" id="btn-scan-start" class="btn-primary">Aktifkan Kamera</button>
                <button type="button" id="btn-scan-stop" class="btn-secondary hidden">Jeda Kamera</button>
            </div>
        </section>

        <section class="space-y-6">
            <div id="last-scan-card" class="card hidden space-y-3 animate-scale-in">
                <h3 class="font-heading text-base font-semibold">Hasil pindai terakhir</h3>
                <div class="flex items-center gap-4">
                    <img id="last-scan-foto" src="" alt="Foto muda-mudi"
                         class="h-24 w-[72px] shrink-0 rounded-lg border border-border object-cover bg-muted">
                    <div class="min-w-0">
                        <p id="last-scan-nama" class="font-heading text-base font-bold"></p>
                        <p id="last-scan-kelompok" class="text-sm text-[var(--color-muted-foreground)]"></p>
                        <p id="last-scan-pesan" class="mt-1 text-xs font-semibold"></p>
                    </div>
                </div>
            </div>

            <div class="card space-y-4">
                <div>
                    <h3 class="font-heading text-base font-semibold">Input presensi manual (cadangan)</h3>
                    <p class="mt-1 text-xs text-[var(--color-muted-foreground)]">
                        Gunakan bila QR muda-mudi bermasalah. Cari nama muda-mudi target sesi ini.
                    </p>
                </div>

                <div class="space-y-2">
                    <label for="manual-search" class="label">Cari nama muda-mudi</label>
                    <div class="flex gap-2">
                        <input id="manual-search" type="text" class="input" placeholder="Ketik minimal 2 huruf...">
                        <button type="button" id="btn-manual-search" class="btn-secondary shrink-0">Cari</button>
                    </div>
                </div>

                <form id="manual-form" method="post" action="/presensi/manual/<?= e((string) $sesiId) ?>" class="space-y-3">
                    <?= csrf_field() ?>
                    <div>
                        <label for="manual-peserta-id" class="label">Pilih muda-mudi</label>
                        <select id="manual-peserta-id" name="peserta_id" class="input" required>
                            <option value="">-- Cari muda-mudi terlebih dahulu --</option>
                        </select>
                    </div>
                    <div>
                        <label for="manual-catatan" class="label">Catatan (opsional)</label>
                        <input id="manual-catatan" name="catatan" type="text" class="input" maxlength="255"
                               placeholder="Mis. HP tertinggal / QR rusak">
                    </div>
                    <button type="submit" class="btn-primary w-full justify-center">Catat Presensi Manual</button>
                </form>
            </div>
        </section>
    </div>
</div>

<div id="presensi-config"
     data-scan-url="/presensi/scan/<?= e((string) $sesiId) ?>"
     data-manual-url="/presensi/manual/<?= e((string) $sesiId) ?>"
     data-search-url="/presensi/scan/<?= e((string) $sesiId) ?>/cari-muda-mudi"
     data-csrf="<?= e(\App\Core\Csrf::token()) ?>"></div>
<script src="<?= e(asset('assets/vendor/html5-qrcode/html5-qrcode.min.js')) ?>"></script>
<script src="<?= e(asset('assets/js/presensi-scan.js')) ?>"></script>
