<?php

declare(strict_types=1);

/** @var array<string, mixed> $principal */
/** @var string $roleLabel */
$isPeserta = ($principal['type'] ?? '') === 'peserta';
$nama = (string) ($principal['nama'] ?? '');
$home = $isPeserta ? '/beranda' : '/dashboard';
?>
<div class="space-y-6">
    <section class="card">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
            <?php if ($isPeserta && is_array($peserta)): ?>
                <img src="/peserta/<?= e((string) $peserta['id']) ?>/foto" alt="Foto <?= e($nama) ?>"
                     class="h-24 w-[72px] shrink-0 self-center rounded-2xl border border-border object-cover sm:self-start" width="72" height="96">
            <?php else: ?>
                <span class="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl bg-primary font-heading text-xl font-bold text-[var(--color-on-primary)]" aria-hidden="true"><?= e(inisial($nama)) ?></span>
            <?php endif; ?>
            <div class="min-w-0 flex-1">
                <p class="eyebrow">Profil</p>
                <h1 class="mt-0.5 break-words font-heading text-2xl font-bold"><?= e($nama) ?></h1>
                <div class="mt-2 flex flex-wrap gap-2">
                    <span class="badge"><?= e($roleLabel) ?></span>
                    <?php if (!empty($principal['kelompok_nama'])): ?>
                        <span class="badge"><?= e((string) $principal['kelompok_nama']) ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <a href="<?= e($home) ?>" class="btn-secondary self-start">
                <?= icon_svg('arrow-right', 'h-4 w-4 rotate-180') ?>
                Kembali
            </a>
        </div>
    </section>

    <section class="card" aria-labelledby="profile-details-title">
        <h2 id="profile-details-title" class="font-heading text-lg font-semibold">Informasi akun</h2>
        <dl class="mt-4 divide-y divide-border">
            <div class="flex items-start justify-between gap-4 py-3">
                <dt class="text-sm text-[var(--color-muted-foreground)]">Nama</dt>
                <dd class="text-right text-base font-semibold"><?= e($nama) ?></dd>
            </div>
            <div class="flex items-start justify-between gap-4 py-3">
                <dt class="text-sm text-[var(--color-muted-foreground)]">Peran</dt>
                <dd class="text-right text-base font-semibold"><?= e($roleLabel) ?></dd>
            </div>
            <div class="flex items-start justify-between gap-4 py-3">
                <dt class="text-sm text-[var(--color-muted-foreground)]">Kelompok</dt>
                <dd class="text-right text-base font-semibold"><?= e((string) ($principal['kelompok_nama'] ?? '-')) ?></dd>
            </div>
            <?php if (!$isPeserta): ?>
                <div class="flex items-start justify-between gap-4 py-3">
                    <dt class="text-sm text-[var(--color-muted-foreground)]">Desa</dt>
                    <dd class="text-right text-base font-semibold"><?= e((string) ($principal['desa_nama'] ?? '-')) ?></dd>
                </div>
            <?php endif; ?>
        </dl>
    </section>

    <?php if ($isPeserta): ?>
        <section class="card" aria-labelledby="qr-profile-title">
            <div class="flex items-start gap-4">
                <span class="icon-tile"><?= icon_svg('qr-code') ?></span>
                <div class="min-w-0 flex-1">
                    <h2 id="qr-profile-title" class="font-heading text-lg font-semibold">QR Pribadi</h2>
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                        Gunakan QR pribadi untuk presensi jika kartu fisik tertinggal. Jangan bagikan QR Anda kepada orang lain.
                    </p>

                    <?php if (!empty($qrTersedia)): ?>
                        <button type="button" id="btn-toggle-qr" class="btn-primary mt-4" aria-expanded="false" aria-controls="qr-peserta-panel">
                            <?= icon_svg('qr-code', 'h-4 w-4') ?>
                            <span>Tampilkan QR</span>
                        </button>

                        <div id="qr-peserta-panel" class="mt-4 hidden rounded-2xl border border-border bg-white p-5 text-center shadow-sm">
                            <img id="qr-peserta-img" data-src="/profil/qr" src="" alt="QR Code Presensi <?= e($nama) ?>" class="mx-auto h-56 w-56 rounded-lg" width="224" height="224">
                            <p class="mt-3 text-sm font-semibold text-slate-900"><?= e($nama) ?></p>
                            <?php if (!empty($principal['kelompok_nama'])): ?>
                                <p class="text-xs text-slate-600"><?= e((string) $principal['kelompok_nama']) ?></p>
                            <?php endif; ?>
                            <p class="mt-2 text-xs text-slate-500">Tunjukkan QR ini ke petugas presensi untuk dipindai.</p>
                        </div>
                    <?php else: ?>
                        <p class="mt-3 text-xs text-[var(--color-muted-foreground)]">
                            QR belum dimuat pada sesi ini. Silakan login ulang dengan memindai kartu QR Anda atau hubungi pengurus bila kartu hilang.
                        </p>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <?php if (!empty($qrTersedia)): ?>
        <script>
        document.addEventListener('DOMContentLoaded', function () {
            var btn = document.getElementById('btn-toggle-qr');
            var panel = document.getElementById('qr-peserta-panel');
            var img = document.getElementById('qr-peserta-img');
            if (!btn || !panel || !img) return;
            var label = btn.querySelector('span');
            btn.addEventListener('click', function () {
                var hidden = panel.classList.contains('hidden');
                if (hidden && !img.getAttribute('src')) {
                    img.setAttribute('src', img.getAttribute('data-src') || '/profil/qr');
                }
                panel.classList.toggle('hidden', !hidden);
                btn.setAttribute('aria-expanded', hidden ? 'true' : 'false');
                if (label) {
                    label.textContent = hidden ? 'Sembunyikan QR' : 'Tampilkan QR';
                }
            });
        });
        </script>
        <?php endif; ?>

        <section class="card" aria-labelledby="foto-profile-title">
            <div class="flex items-start gap-4">
                <span class="icon-tile"><?= icon_svg('camera') ?></span>
                <div class="min-w-0 flex-1">
                    <h2 id="foto-profile-title" class="font-heading text-lg font-semibold">Foto Peserta</h2>
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                        Foto wajib berrasio 3:4. Ajukan pergantian foto bila foto saat ini tidak sesuai; foto lama tetap berlaku sampai disetujui pengurus.
                    </p>

                    <?php if ($permohonan !== null): ?>
                        <div class="callout-warning mt-4">
                            <?= icon_svg('clock', 'mt-0.5 h-5 w-5 shrink-0') ?>
                            <span>Permohonan pergantian foto sedang menunggu persetujuan pengurus.</span>
                        </div>
                    <?php endif; ?>

                    <a href="/foto" class="btn-secondary mt-4"><?= icon_svg('camera', 'h-4 w-4') ?>Buka Halaman Foto Saya</a>
                </div>
            </div>
        </section>
    <?php else: ?>
        <section class="card" aria-labelledby="passkey-profile-title">
            <div class="flex items-start gap-4">
                <span class="icon-tile"><?= icon_svg('fingerprint') ?></span>
                <div class="min-w-0 flex-1">
                    <h2 id="passkey-profile-title" class="font-heading text-lg font-semibold">Passkey</h2>
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                        Pendaftaran passkey (WebAuthn) akan tersedia pada Fase 6 untuk masuk lebih cepat tanpa mengetik PIN.
                    </p>
                    <a href="/passkey" class="btn-secondary mt-4"><?= icon_svg('fingerprint') ?>Buka Pengaturan Passkey</a>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <?php if (isset($rekapPresensi) && is_array($rekapPresensi)): ?>
        <?php $rk = $rekapPresensi['ringkas'] ?? ['hadir' => 0, 'terlambat' => 0, 'izin' => 0, 'alpa' => 0]; ?>
        <section class="card space-y-3" aria-labelledby="rekap-presensi-title">
            <h2 id="rekap-presensi-title" class="font-heading text-lg font-semibold">Rekap presensi saya</h2>
            <div class="grid grid-cols-4 gap-2 text-center text-xs sm:text-sm">
                <div class="rounded-lg bg-muted/60 p-2">
                    <p class="text-[var(--color-muted-foreground)]">Hadir</p>
                    <p class="font-heading text-base font-bold text-emerald-600"><?= e((string) $rk['hadir']) ?></p>
                </div>
                <div class="rounded-lg bg-muted/60 p-2">
                    <p class="text-[var(--color-muted-foreground)]">Terlambat</p>
                    <p class="font-heading text-base font-bold text-amber-600"><?= e((string) $rk['terlambat']) ?></p>
                </div>
                <div class="rounded-lg bg-muted/60 p-2">
                    <p class="text-[var(--color-muted-foreground)]">Izin</p>
                    <p class="font-heading text-base font-bold text-sky-600"><?= e((string) $rk['izin']) ?></p>
                </div>
                <div class="rounded-lg bg-muted/60 p-2">
                    <p class="text-[var(--color-muted-foreground)]">Alpa</p>
                    <p class="font-heading text-base font-bold text-rose-600"><?= e((string) $rk['alpa']) ?></p>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <section class="card" aria-labelledby="passkey-profile-title">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-4">
                <span class="icon-tile"><?= icon_svg('key-round') ?></span>
                <div>
                    <h2 id="passkey-profile-title" class="font-heading text-lg font-semibold">Passkey (Biometrik)</h2>
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Kelola passkey perangkat untuk login cepat tanpa QR dan PIN.</p>
                </div>
            </div>
            <a href="/passkey" class="btn-secondary shrink-0">Kelola Passkey</a>
        </div>
    </section>

    <section class="card" aria-labelledby="logout-title">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-4">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-destructive-soft text-destructive"><?= icon_svg('logout') ?></span>
                <div>
                    <h2 id="logout-title" class="font-heading text-lg font-semibold">Keluar dari akun</h2>
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Anda perlu memindai QR kembali untuk masuk.</p>
                </div>
            </div>
            <form method="post" action="/auth/logout" data-confirm-logout class="shrink-0">
                <?= csrf_field() ?>
                <button type="submit" class="btn-danger w-full sm:w-auto">
                    <?= icon_svg('logout') ?>
                    Keluar
                </button>
            </form>
        </div>
    </section>
</div>
