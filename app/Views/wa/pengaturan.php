<?php

declare(strict_types=1);

/** @var bool $waAktif */
/** @var ?string $configError */
/** @var string $provider */
/** @var bool $apiUrlSet */
/** @var bool $apiTokenSet */
/** @var int $batchSize */
/** @var int $jedaMin */
/** @var int $jedaMax */
?>
<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="font-heading text-xl font-bold text-foreground">Pengaturan Notifikasi WhatsApp</h2>
            <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Kontrol saklar global pengiriman WhatsApp dan pantau status konfigurasi gateway dari <code>.env</code>.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="/wa/template" class="btn-secondary">Template Pesan</a>
            <a href="/wa/riwayat" class="btn-secondary">Riwayat Pengiriman</a>
        </div>
    </div>

    <?php if ($configError !== null && $configError !== ''): ?>
        <div class="callout-danger">
            <div>
                <div class="font-semibold">Peringatan Konfigurasi Gateway</div>
                <p class="mt-1">Pengiriman batch terakhir dihentikan karena galat konfigurasi: <strong><?= e($configError) ?></strong>. Periksa <code>WA_API_URL</code> dan <code>WA_API_TOKEN</code> di file <code>.env</code> server.</p>
            </div>
        </div>
    <?php endif; ?>

    <div class="grid gap-6 md:grid-cols-2">
        <section class="card">
            <h2 class="font-heading text-lg font-semibold text-foreground">Saklar Global</h2>
            <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Jika dinonaktifkan, seluruh pemicu sistem tidak akan memasukkan pesan baru ke antrean <code>wa_outbox</code>.</p>

            <form method="post" action="/wa/pengaturan" class="mt-4 space-y-4">
                <?= csrf_field() ?>
                <div class="flex items-center justify-between gap-4 rounded-lg border border-border bg-background p-4">
                    <div>
                        <div class="text-sm font-semibold text-foreground">Notifikasi WhatsApp Global</div>
                        <div id="wa_global_status_text" class="mt-0.5 text-xs font-medium <?= $waAktif ? 'text-primary' : 'text-[var(--color-muted-foreground)]' ?>">
                            <?= $waAktif ? 'ON — Aktif' : 'OFF — Nonaktif' ?>
                        </div>
                    </div>

                    <label class="relative inline-flex min-h-touch cursor-pointer items-center">
                        <input id="wa_aktif_toggle" type="checkbox" name="wa_aktif" value="1" <?= $waAktif ? 'checked' : '' ?> class="peer sr-only">
                        <div class="h-7 w-14 rounded-full bg-muted transition-colors after:absolute after:left-1 after:top-1/2 after:h-5 after:w-5 after:-translate-y-1/2 after:rounded-full after:bg-card after:transition-transform peer-checked:bg-primary peer-checked:after:translate-x-7 peer-focus-visible:ring-2 peer-focus-visible:ring-primary"></div>
                    </label>
                </div>

                <button type="submit" class="btn-primary">
                    Simpan Pengaturan
                </button>
            </form>
        </section>

        <script>
        (() => {
            const toggle = document.getElementById('wa_aktif_toggle');
            const label = document.getElementById('wa_global_status_text');
            if (!toggle || !label) return;
            toggle.addEventListener('change', () => {
                if (toggle.checked) {
                    label.textContent = 'ON — Aktif';
                    label.className = 'mt-0.5 text-xs font-medium text-primary';
                } else {
                    label.textContent = 'OFF — Nonaktif';
                    label.className = 'mt-0.5 text-xs font-medium text-[var(--color-muted-foreground)]';
                }
            });
        })();
        </script>

        <section class="card">
            <h2 class="font-heading text-lg font-semibold text-foreground">Ringkasan Adapter (.env)</h2>
            <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Kredensial hanya dibaca dari file <code>.env</code> di server dan tidak pernah disimpan di database.</p>

            <dl class="mt-4 space-y-2 text-sm">
                <div class="flex justify-between gap-3 border-b border-border pb-2">
                    <dt class="text-[var(--color-muted-foreground)]">Adapter Aktif (<code>WA_PROVIDER</code>)</dt>
                    <dd class="font-mono font-semibold text-foreground"><?= e($provider) ?></dd>
                </div>
                <div class="flex justify-between gap-3 border-b border-border pb-2">
                    <dt class="text-[var(--color-muted-foreground)]">URL API (<code>WA_API_URL</code>)</dt>
                    <dd class="font-medium <?= $apiUrlSet ? 'text-primary' : 'text-[var(--color-muted-foreground)]' ?>"><?= $apiUrlSet ? 'Terisi' : 'Kosong' ?></dd>
                </div>
                <div class="flex justify-between gap-3 border-b border-border pb-2">
                    <dt class="text-[var(--color-muted-foreground)]">Token API (<code>WA_API_TOKEN</code>)</dt>
                    <dd class="font-medium <?= $apiTokenSet ? 'text-primary' : 'text-[var(--color-muted-foreground)]' ?>"><?= $apiTokenSet ? 'Terisi (dirahasiakan)' : 'Kosong' ?></dd>
                </div>
                <div class="flex justify-between gap-3 border-b border-border pb-2">
                    <dt class="text-[var(--color-muted-foreground)]">Ukuran Batch (<code>WA_BATCH</code>)</dt>
                    <dd class="font-mono text-foreground"><?= e((string) $batchSize) ?> pesan/menit</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-[var(--color-muted-foreground)]">Jeda Antar Pesan</dt>
                    <dd class="font-mono text-foreground"><?= e((string) $jedaMin) ?>–<?= e((string) $jedaMax) ?> detik</dd>
                </div>
            </dl>
        </section>
    </div>
</div>
