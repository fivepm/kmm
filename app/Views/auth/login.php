<?php

declare(strict_types=1);

/** @var array<string, mixed> $settings */
?>
<section class="card space-y-5" aria-labelledby="login-title">
    <div>
        <span class="step-chip">
            <?= icon_svg('qr-code', 'h-3.5 w-3.5') ?>
            Langkah 1 dari 2
        </span>
        <h1 id="login-title" class="mt-3 font-heading text-2xl font-bold">Masuk</h1>
        <p class="mt-1 text-base text-[var(--color-muted-foreground)]">Pindai QR pribadi Anda menggunakan kamera atau unggah gambar QR.</p>
    </div>

    <noscript>
        <div class="callout callout-warning">
            <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
            <span>JavaScript diperlukan untuk memindai QR. Aktifkan JavaScript di browser Anda.</span>
        </div>
    </noscript>

    <div id="scan-panel" class="space-y-4" data-stagger>
        <div class="qr-reader-shell" data-scanning="false">
            <div id="qr-reader" class="w-full p-2"></div>
            <div class="qr-idle">
                <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-primary-soft text-primary">
                    <?= icon_svg('camera', 'h-6 w-6') ?>
                </span>
                <span class="max-w-xs font-medium">Kamera belum aktif. Tekan tombol mulai kamera atau unggah gambar QR.</span>
            </div>
        </div>
        <p id="scan-status" class="min-h-[24px] text-sm text-[var(--color-muted-foreground)]" aria-live="polite"></p>

        <div class="grid gap-2">
            <button type="button" id="btn-start-camera" class="btn-primary btn-magnetic w-full">
                <?= icon_svg('camera') ?>
                Mulai Kamera
            </button>
            <button type="button" id="btn-stop-camera" class="btn-secondary hidden w-full">
                Hentikan Kamera
            </button>
            <label class="btn-secondary w-full cursor-pointer" for="qr-file">
                <?= icon_svg('upload') ?>
                Unggah Gambar QR
                <input type="file" id="qr-file" accept="image/*" class="sr-only">
            </label>
            <button type="button" id="btn-passkey-login" class="btn-secondary w-full">
                <?= icon_svg('key-round') ?>
                Masuk dengan Passkey
            </button>
        </div>

        <div class="callout">
            <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
            <span>Muda-Mudi cukup memindai QR. Pengurus dan pembina melanjutkan dengan memasukkan PIN 6 digit.</span>
        </div>
    </div>

    <div id="pin-panel" class="hidden space-y-4">
        <div>
            <span class="step-chip">
                <?= icon_svg('lock', 'h-3.5 w-3.5') ?>
                Langkah 2 dari 2
            </span>
            <h2 class="mt-3 font-heading text-xl font-semibold">Masukkan PIN</h2>
            <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">QR dikenali. Masukkan PIN 6 digit akun Anda.</p>
        </div>
        <form id="pin-form" class="space-y-3" novalidate>
            <div>
                <label for="pin-input" class="label">PIN</label>
                <input id="pin-input" name="pin" type="password" inputmode="numeric" pattern="\d{6}" minlength="6" maxlength="6" autocomplete="one-time-code" class="pin-input" placeholder="••••••" required>
            </div>
            <p id="pin-status" class="min-h-[24px] text-sm text-destructive" aria-live="polite"></p>
            <button type="submit" class="btn-primary w-full">Masuk</button>
            <button type="button" id="btn-back-scan" class="btn-ghost w-full">Kembali ke Scan QR</button>
        </form>
    </div>

    <div id="buat-pin-panel" class="hidden space-y-4">
        <div>
            <span class="step-chip">
                <?= icon_svg('key-round', 'h-3.5 w-3.5') ?>
                Login pertama
            </span>
            <h2 class="mt-3 font-heading text-xl font-semibold">Buat PIN Baru</h2>
            <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">QR dikenali. Buat PIN 6 digit untuk masuk. PIN ini yang Anda pakai pada login berikutnya.</p>
        </div>
        <form id="buat-pin-form" class="space-y-3" novalidate>
            <div>
                <label for="buat-pin-input" class="label">PIN baru</label>
                <input id="buat-pin-input" name="pin" type="password" inputmode="numeric" pattern="\d{6}" minlength="6" maxlength="6" autocomplete="new-password" class="pin-input" placeholder="••••••" required>
            </div>
            <div>
                <label for="buat-pin-confirm" class="label">Ulangi PIN baru</label>
                <input id="buat-pin-confirm" name="pin_konfirmasi" type="password" inputmode="numeric" pattern="\d{6}" minlength="6" maxlength="6" autocomplete="new-password" class="pin-input" placeholder="••••••" required>
            </div>
            <p id="buat-pin-status" class="min-h-[24px] text-sm text-destructive" aria-live="polite"></p>
            <button type="submit" class="btn-primary w-full">Simpan PIN &amp; Masuk</button>
            <button type="button" id="btn-back-scan-3" class="btn-ghost w-full">Kembali ke Scan QR</button>
        </form>
    </div>

    <div id="locked-panel" class="hidden space-y-4 text-center">
        <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-destructive-soft text-destructive">
            <?= icon_svg('lock', 'h-7 w-7') ?>
        </span>
        <div>
            <h2 class="font-heading text-xl font-semibold text-destructive">Akun Terkunci</h2>
            <p id="locked-message" class="mt-1 text-sm text-[var(--color-muted-foreground)]"></p>
        </div>
        <div class="callout text-left">
            <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
            <span>Lupa atau terkunci? Minta Ketua KMM Desa mereset PIN akun Anda, lalu masuk kembali dengan QR dan PIN baru.</span>
        </div>
        <button type="button" id="btn-reset-pin" class="btn-primary w-full">Reset PIN</button>
        <button type="button" id="btn-back-scan-2" class="btn-ghost w-full">Kembali ke Scan QR</button>
    </div>
</section>
