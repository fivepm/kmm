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
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Pengaturan Notifikasi WhatsApp</h1>
            <p class="mt-1 text-sm text-slate-600">Kontrol saklar global pengiriman WhatsApp dan pantau status konfigurasi gateway dari <code>.env</code>.</p>
        </div>
        <div class="flex gap-2">
            <a href="/wa/template" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Template Pesan</a>
            <a href="/wa/riwayat" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Riwayat Pengiriman</a>
        </div>
    </div>

    <?php if ($configError !== null && $configError !== ''): ?>
        <div class="rounded-xl border border-rose-300 bg-rose-50 p-4 text-sm text-rose-800">
            <div class="font-semibold">Peringatan Konfigurasi Gateway</div>
            <p class="mt-1">Pengiriman batch terakhir dihentikan karena galat konfigurasi: <strong><?= e($configError) ?></strong>. Periksa <code>WA_API_URL</code> dan <code>WA_API_TOKEN</code> di file <code>.env</code> server.</p>
        </div>
    <?php endif; ?>

    <div class="grid gap-6 md:grid-cols-2">
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-lg font-semibold text-slate-900">Saklar Global</h2>
            <p class="mt-1 text-sm text-slate-600">Jika dinonaktifkan, seluruh pemicu sistem tidak akan memasukkan pesan baru ke antrean <code>wa_outbox</code>.</p>

            <form method="post" action="/wa/pengaturan" class="mt-4 space-y-4">
                <?= csrf_field() ?>
                <div class="flex items-center justify-between rounded-lg border border-slate-200 p-4">
                    <div>
                        <div class="text-sm font-semibold text-slate-900">Notifikasi WhatsApp Global</div>
                        <div id="wa_global_status_text" class="mt-0.5 text-xs font-medium <?= $waAktif ? 'text-emerald-700' : 'text-slate-500' ?>">
                            <?= $waAktif ? 'ON — Aktif' : 'OFF — Nonaktif' ?>
                        </div>
                    </div>

                    <label class="relative inline-flex cursor-pointer items-center">
                        <input id="wa_aktif_toggle" type="checkbox" name="wa_aktif" value="1" <?= $waAktif ? 'checked' : '' ?> class="peer sr-only">
                        <div class="h-7 w-14 rounded-full bg-slate-300 transition-colors after:absolute after:left-1 after:top-1 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-transform peer-checked:bg-emerald-600 peer-checked:after:translate-x-7 peer-focus:ring-2 peer-focus:ring-emerald-500"></div>
                    </label>
                </div>

                <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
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
                    label.className = 'mt-0.5 text-xs font-medium text-emerald-700';
                } else {
                    label.textContent = 'OFF — Nonaktif';
                    label.className = 'mt-0.5 text-xs font-medium text-slate-500';
                }
            });
        })();
        </script>

        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-lg font-semibold text-slate-900">Ringkasan Adapter (.env)</h2>
            <p class="mt-1 text-sm text-slate-600">Kredensial hanya dibaca dari file <code>.env</code> di server dan tidak pernah disimpan di database.</p>

            <dl class="mt-4 space-y-2 text-sm">
                <div class="flex justify-between border-b border-slate-100 pb-2">
                    <dt class="text-slate-600">Adapter Aktif (<code>WA_PROVIDER</code>)</dt>
                    <dd class="font-mono font-semibold text-slate-900"><?= e($provider) ?></dd>
                </div>
                <div class="flex justify-between border-b border-slate-100 pb-2">
                    <dt class="text-slate-600">URL API (<code>WA_API_URL</code>)</dt>
                    <dd class="font-medium <?= $apiUrlSet ? 'text-emerald-700' : 'text-slate-500' ?>"><?= $apiUrlSet ? 'Terisi' : 'Kosong' ?></dd>
                </div>
                <div class="flex justify-between border-b border-slate-100 pb-2">
                    <dt class="text-slate-600">Token API (<code>WA_API_TOKEN</code>)</dt>
                    <dd class="font-medium <?= $apiTokenSet ? 'text-emerald-700' : 'text-slate-500' ?>"><?= $apiTokenSet ? 'Terisi (dirahasiakan)' : 'Kosong' ?></dd>
                </div>
                <div class="flex justify-between border-b border-slate-100 pb-2">
                    <dt class="text-slate-600">Ukuran Batch (<code>WA_BATCH</code>)</dt>
                    <dd class="font-mono text-slate-900"><?= e((string) $batchSize) ?> pesan/menit</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-600">Jeda Antar Pesan</dt>
                    <dd class="font-mono text-slate-900"><?= e((string) $jedaMin) ?>–<?= e((string) $jedaMax) ?> detik</dd>
                </div>
            </dl>
        </section>
    </div>
</div>
