<?php

declare(strict_types=1);

/** @var array<int, array<string, mixed>> $passkeys */
/** @var bool $isReadOnlyPembina */
/** @var string $csrfToken */
?>
<div class="space-y-6">
    <section class="card">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="flex items-start gap-4">
                <span class="icon-tile"><?= icon_svg('key-round') ?></span>
                <div>
                    <p class="eyebrow">Keamanan Akun</p>
                    <h2 class="mt-0.5 font-heading text-2xl font-bold"><?= e('Passkey (Biometrik)') ?></h2>
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                        Daftarkan passkey perangkat (sidik jari, Face ID, atau PIN perangkat) untuk masuk langsung tanpa memindai QR dan PIN.
                    </p>
                </div>
            </div>
            <a href="/profil" class="btn-secondary self-start">
                <?= icon_svg('arrow-right', 'h-4 w-4 rotate-180') ?>
                Kembali ke Profil
            </a>
        </div>
    </section>

    <?php if ($isReadOnlyPembina): ?>
        <div class="callout callout-warning">
            <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
            <span>Akun pembina berada pada mode baca-saja sehingga tidak dapat menambah atau menghapus passkey.</span>
        </div>
    <?php else: ?>
        <section class="card space-y-4" aria-labelledby="passkey-register-title">
            <div>
                <h2 id="passkey-register-title" class="font-heading text-lg font-semibold">Daftarkan Perangkat Baru</h2>
                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                    Satu akun dapat memiliki lebih dari satu passkey (misalnya ponsel dan laptop).
                </p>
            </div>

            <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                <div class="flex-1">
                    <label for="passkey-device-name" class="label">Nama Perangkat</label>
                    <input type="text" id="passkey-device-name" class="input" maxlength="100" placeholder="Contoh: HP Android, Laptop Kerja">
                </div>
                <button type="button" id="btn-register-passkey" class="btn-primary">
                    <?= icon_svg('key-round', 'h-4 w-4') ?>
                    Daftarkan Passkey
                </button>
            </div>
            <p id="passkey-register-status" class="text-sm text-[var(--color-muted-foreground)]" aria-live="polite"></p>
        </section>
    <?php endif; ?>

    <section class="card space-y-4" aria-labelledby="passkey-list-title">
        <div class="flex items-center justify-between gap-2">
            <h2 id="passkey-list-title" class="font-heading text-lg font-semibold">Daftar Passkey Anda</h2>
            <span class="badge"><?= count($passkeys) ?> perangkat</span>
        </div>

        <?php if ($passkeys === []): ?>
            <div class="callout">
                <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                <span>Belum ada passkey terdaftar pada akun ini.</span>
            </div>
        <?php else: ?>
            <div class="divide-y divide-border">
                <?php foreach ($passkeys as $pk): ?>
                    <div class="flex flex-col gap-3 py-4 first:pt-1 last:pb-1 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <p class="font-semibold"><?= e((string) ($pk['nama_perangkat'] ?: 'Perangkat Passkey')) ?></p>
                            <p class="mt-0.5 text-xs text-[var(--color-muted-foreground)]">
                                Dibuat: <?= e(date('d/m/Y H:i', strtotime((string) $pk['created_at']))) ?>
                                · Terakhir dipakai:
                                <?= $pk['last_used_at'] ? e(date('d/m/Y H:i', strtotime((string) $pk['last_used_at']))) : 'Belum pernah' ?>
                            </p>
                        </div>
                        <?php if (!$isReadOnlyPembina): ?>
                            <form method="post" action="/passkey/<?= e((string) $pk['id']) ?>/hapus" data-confirm="Hapus passkey perangkat ini?">
                                <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                                <button type="submit" class="btn-danger px-3 text-xs">
                                    Hapus
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<script src="<?= e(asset('js/passkey.js')) ?>"></script>
