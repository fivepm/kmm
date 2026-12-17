<?php

declare(strict_types=1);

use App\Services\WaTemplateDefaults;

/** @var array<int, array<string, mixed>> $templates */
/** @var array<string, array<string, mixed>> $defaults */
/** @var array<string, array<string, string>> $sampleFormatted */
?>
<div class="space-y-6">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Template Pesan WhatsApp</h1>
            <p class="mt-1 text-sm text-slate-600">Atur isi pesan, penerima, status aktif, dan jadwal H-n untuk delapan jenis notifikasi tetap. Perubahan hanya memengaruhi pesan baru.</p>
        </div>
        <div class="flex gap-2">
            <a href="/wa/riwayat" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Riwayat Pengiriman</a>
            <a href="/wa/pengaturan" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Pengaturan Global</a>
        </div>
    </div>

    <div class="grid gap-6">
        <?php foreach ($templates as $tpl): ?>
            <?php
            $jenis = (string) $tpl['jenis'];
            $def = $defaults[$jenis] ?? null;
            if ($def === null) {
                continue;
            }
            $placeholders = $def['placeholders'] ?? [];
            $selectedPenerima = array_filter(explode(',', (string) ($tpl['penerima'] ?? '')));
            $isReminder = WaTemplateDefaults::isReminder($jenis);
            $isAktif = (int) ($tpl['aktif'] ?? 0) === 1;
            $safeId = preg_replace('/[^a-z0-9_]/', '_', $jenis);
            ?>
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm" data-wa-card="<?= e($jenis) ?>">
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4">
                    <div>
                        <div class="flex items-center gap-2">
                            <h2 class="text-lg font-semibold text-slate-900"><?= e((string) $tpl['nama']) ?></h2>
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 font-mono text-xs text-slate-600"><?= e($jenis) ?></span>
                            <?php if ($isAktif): ?>
                                <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-700">Aktif</span>
                            <?php else: ?>
                                <span class="rounded-full bg-slate-200 px-2.5 py-0.5 text-xs font-medium text-slate-600">Nonaktif</span>
                            <?php endif; ?>
                        </div>
                        <p class="mt-1 text-sm text-slate-600"><?= e((string) $tpl['deskripsi']) ?></p>
                    </div>

                    <form method="post" action="/wa/template/reset" class="js-reset-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="jenis" value="<?= e($jenis) ?>">
                        <button type="submit" class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-medium text-amber-800 hover:bg-amber-100">
                            Reset ke Default
                        </button>
                    </form>
                </div>

                <form method="post" action="/wa/template/simpan" class="mt-4 space-y-4">
                    <?= csrf_field() ?>
                    <input type="hidden" name="jenis" value="<?= e($jenis) ?>">

                    <div class="grid gap-4 md:grid-cols-3">
                        <div>
                            <span class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Status Jenis</span>
                            <div class="mt-2 flex items-center gap-3">
                                <label class="relative inline-flex cursor-pointer items-center">
                                    <input type="checkbox" name="aktif" value="1" <?= $isAktif ? 'checked' : '' ?> class="peer sr-only">
                                    <div class="h-6 w-11 rounded-full bg-slate-300 transition-colors after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-transform peer-checked:bg-emerald-600 peer-checked:after:translate-x-5 peer-focus:ring-2 peer-focus:ring-emerald-500"></div>
                                </label>
                                <span class="text-sm text-slate-700"><?= $isAktif ? 'ON (Aktif)' : 'OFF (Nonaktif)' ?></span>
                            </div>
                        </div>

                        <div>
                            <span class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Penerima</span>
                            <div class="mt-2 flex flex-wrap gap-4">
                                <?php foreach (['peserta' => 'Peserta', 'ayah' => 'Ayah', 'ibu' => 'Ibu'] as $val => $label): ?>
                                    <label class="inline-flex cursor-pointer items-center gap-1.5">
                                        <input type="checkbox" name="penerima[]" value="<?= e($val) ?>" <?= in_array($val, $selectedPenerima, true) ? 'checked' : '' ?> class="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                                        <span class="text-sm text-slate-700"><?= e($label) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <?php if ($isReminder): ?>
                            <div>
                                <label for="hari_<?= e($safeId) ?>" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Jadwal Pengingat (H-n)</label>
                                <div class="mt-1.5 flex items-center gap-2">
                                    <span class="text-sm text-slate-600">H -</span>
                                    <input id="hari_<?= e($safeId) ?>" type="number" name="hari_sebelum" min="0" max="30" value="<?= e((string) ($tpl['hari_sebelum'] ?? 1)) ?>" class="w-20 rounded-lg border border-slate-300 px-2.5 py-1.5 text-sm focus:border-emerald-500 focus:outline-none">
                                    <span class="text-xs text-slate-500">hari sebelumnya</span>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <label for="isi_<?= e($safeId) ?>" class="text-xs font-semibold uppercase tracking-wide text-slate-500">Isi Pesan (maks. 1.000 karakter)</label>
                            <span class="text-xs text-slate-500 js-char-count" data-for="isi_<?= e($safeId) ?>">0 / 1000</span>
                        </div>

                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <span class="self-center text-xs text-slate-500">Sisipkan:</span>
                            <?php foreach ($placeholders as $ph): ?>
                                <button type="button"
                                    class="js-insert-ph rounded-md border border-slate-200 bg-slate-50 px-2 py-1 font-mono text-xs text-slate-700 hover:bg-emerald-50 hover:border-emerald-300"
                                    data-target="isi_<?= e($safeId) ?>"
                                    data-ph="{<?= e($ph) ?>}">
                                    {<?= e($ph) ?>}
                                </button>
                            <?php endforeach; ?>
                        </div>

                        <textarea id="isi_<?= e($safeId) ?>"
                            name="isi"
                            rows="3"
                            maxlength="1000"
                            data-jenis="<?= e($jenis) ?>"
                            data-preview="prev_<?= e($safeId) ?>"
                            class="js-wa-textarea mt-2 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-emerald-500 focus:outline-none"><?= e((string) $tpl['isi']) ?></textarea>
                    </div>

                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                        <span class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Pratinjau (Data Contoh)</span>
                        <p id="prev_<?= e($safeId) ?>" class="mt-1 whitespace-pre-wrap text-sm text-slate-700"></p>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                            Simpan Template
                        </button>
                    </div>
                </form>
            </section>
        <?php endforeach; ?>
    </div>
</div>

<script>
(() => {
    const sampleMap = <?= json_encode($sampleFormatted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

    function updatePreview(textarea) {
        const jenis = textarea.dataset.jenis || '';
        const prevEl = document.getElementById(textarea.dataset.preview || '');
        const countEl = document.querySelector('.js-char-count[data-for="' + textarea.id + '"]');
        if (countEl) {
            countEl.textContent = textarea.value.length + ' / 1000';
        }
        if (!prevEl) return;

        let text = textarea.value;
        const map = sampleMap[jenis] || {};
        Object.keys(map).forEach((key) => {
            text = text.split('{' + key + '}').join(map[key]);
        });
        prevEl.textContent = text;
    }

    document.querySelectorAll('.js-wa-textarea').forEach((ta) => {
        updatePreview(ta);
        ta.addEventListener('input', () => updatePreview(ta));
    });

    document.querySelectorAll('.js-insert-ph').forEach((btn) => {
        btn.addEventListener('click', () => {
            const ta = document.getElementById(btn.dataset.target || '');
            if (!ta) return;
            const ph = btn.dataset.ph || '';
            const start = ta.selectionStart ?? ta.value.length;
            const end = ta.selectionEnd ?? ta.value.length;
            ta.value = ta.value.slice(0, start) + ph + ta.value.slice(end);
            ta.focus();
            ta.selectionStart = ta.selectionEnd = start + ph.length;
            updatePreview(ta);
        });
    });

    document.querySelectorAll('.js-reset-form').forEach((form) => {
        form.addEventListener('submit', (e) => {
            e.preventDefault();
            Swal.fire({
                title: 'Reset template ke bawaan?',
                text: 'Isi pesan, penerima, dan status aktif jenis ini akan dikembalikan ke bawaan sistem.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, reset',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#d97706'
            }).then((res) => {
                if (res.isConfirmed) {
                    form.submit();
                }
            });
        });
    });
})();
</script>
