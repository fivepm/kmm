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
                <label class="flex cursor-pointer items-center gap-3 rounded-lg border border-slate-200 p-3 hover:bg-slate-50">
                    <input type="checkbox" name="wa_aktif" value="1" <?= $waAktif ? 'checked' : '' ?> class="h-5 w-5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                    <div>
                        <div class="text-sm font-semibold text-slate-900">Aktifkan Notifikasi WhatsApp</div>
                        <div class="text-xs text-slate-500">Status saat ini: <?= $waAktif ? 'Aktif' : 'Nonaktif' ?></div>
                    </div>
                </label>

                <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                    Simpan Pengaturan
                </button>
            </form>
        </section>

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
