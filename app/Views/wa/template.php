<?php

declare(strict_types=1);

use App\Services\WaTemplateDefaults;

/** @var array<int, array<string, mixed>> $templates */
/** @var array<string, array<string, mixed>> $defaults */
/** @var array<string, array<string, string>> $sampleFormatted */
?>
<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="font-heading text-xl font-bold text-foreground">Template Pesan WhatsApp</h2>
            <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Atur isi pesan, penerima, status aktif, dan jadwal H-n untuk delapan jenis notifikasi tetap. Perubahan hanya memengaruhi pesan baru.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="/wa/riwayat" class="btn-secondary">Riwayat Pengiriman</a>
            <a href="/wa/pengaturan" class="btn-secondary">Pengaturan Global</a>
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
            <section class="card" data-wa-card="<?= e($jenis) ?>">
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-border pb-4">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-heading text-lg font-semibold text-foreground"><?= e((string) $tpl['nama']) ?></h2>
                            <span class="badge font-mono"><?= e($jenis) ?></span>
                            <?php if ($isAktif): ?>
                                <span class="badge-success">Aktif</span>
                            <?php else: ?>
                                <span class="badge">Nonaktif</span>
                            <?php endif; ?>
                        </div>
                        <p class="mt-1 text-sm text-[var(--color-muted-foreground)]"><?= e((string) $tpl['deskripsi']) ?></p>
                    </div>

                    <form method="post" action="/wa/template/reset" class="js-reset-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="jenis" value="<?= e($jenis) ?>">
                        <button type="submit" class="btn-secondary text-xs">
                            Reset ke Default
                        </button>
                    </form>
                </div>

                <form method="post" action="/wa/template/simpan" class="mt-4 space-y-4">
                    <?= csrf_field() ?>
                    <input type="hidden" name="jenis" value="<?= e($jenis) ?>">

                    <div class="grid gap-4 md:grid-cols-3">
                        <div>
                            <span class="label">Status Jenis</span>
                            <div class="mt-2 flex items-center gap-3">
                                <label class="relative inline-flex min-h-touch cursor-pointer items-center">
                                    <input type="checkbox" name="aktif" value="1" <?= $isAktif ? 'checked' : '' ?> class="peer sr-only">
                                    <div class="h-6 w-11 rounded-full bg-muted transition-colors after:absolute after:left-0.5 after:top-1/2 after:h-5 after:w-5 after:-translate-y-1/2 after:rounded-full after:bg-card after:transition-transform peer-checked:bg-primary peer-checked:after:translate-x-5 peer-focus-visible:ring-2 peer-focus-visible:ring-primary"></div>
                                </label>
                                <span class="text-sm text-foreground"><?= $isAktif ? 'ON (Aktif)' : 'OFF (Nonaktif)' ?></span>
                            </div>
                        </div>

                        <div>
                            <span class="label">Penerima</span>
                            <div class="mt-2 flex flex-wrap gap-4">
                                <?php foreach (['peserta' => 'Peserta', 'ayah' => 'Ayah', 'ibu' => 'Ibu'] as $val => $label): ?>
                                    <label class="inline-flex min-h-touch cursor-pointer items-center gap-2">
                                        <input type="checkbox" name="penerima[]" value="<?= e($val) ?>" <?= in_array($val, $selectedPenerima, true) ? 'checked' : '' ?> class="h-4 w-4 rounded border-border text-primary focus:ring-primary">
                                        <span class="text-sm text-foreground"><?= e($label) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <?php if ($isReminder): ?>
                            <div>
                                <label for="hari_<?= e($safeId) ?>" class="label">Jadwal Pengingat (H-n)</label>
                                <div class="mt-1.5 flex items-center gap-2">
                                    <span class="text-sm text-[var(--color-muted-foreground)]">H -</span>
                                    <input id="hari_<?= e($safeId) ?>" type="number" name="hari_sebelum" min="0" max="30" value="<?= e((string) ($tpl['hari_sebelum'] ?? 1)) ?>" class="input w-24">
                                    <span class="text-xs text-[var(--color-muted-foreground)]">hari sebelumnya</span>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <label for="isi_<?= e($safeId) ?>" class="label mb-0">Isi Pesan (maks. 1.000 karakter)</label>
                            <span class="text-xs text-[var(--color-muted-foreground)] js-char-count" data-for="isi_<?= e($safeId) ?>">0 / 1000</span>
                        </div>

                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <span class="self-center text-xs text-[var(--color-muted-foreground)]">Sisipkan:</span>
                            <?php foreach ($placeholders as $ph): ?>
                                <button type="button"
                                    class="js-insert-ph min-h-touch rounded-md border border-border bg-muted px-2.5 py-1 font-mono text-xs text-foreground hover:border-primary"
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
                            class="js-wa-textarea input mt-2"><?= e((string) $tpl['isi']) ?></textarea>
                    </div>

                    <div class="rounded-lg border border-border bg-muted p-3">
                        <span class="label">Pratinjau (Data Contoh)</span>
                        <p id="prev_<?= e($safeId) ?>" class="mt-1 whitespace-pre-wrap text-sm text-foreground"></p>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary">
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
                cancelButtonText: 'Batal'
            }).then((res) => {
                if (res.isConfirmed) {
                    form.submit();
                }
            });
        });
    });
})();
</script>
