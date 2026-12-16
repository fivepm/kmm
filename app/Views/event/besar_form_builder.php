<?php

declare(strict_types=1);

/** @var array<string, mixed> $event */
/** @var bool $sudahAdaRespons */

$eventId = (int) $event['id'];
$formFields = $event['form_fields'] ?? [];
$toLocalDt = static function (?string $val): string {
    if ($val === null || trim($val) === '') {
        return '';
    }
    $ts = strtotime($val);

    return $ts !== false ? date('Y-m-d\TH:i', $ts) : $val;
};
?>
<div class="mx-auto max-w-4xl space-y-6">
    <section class="card">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="eyebrow">Form Builder (Ala Google Form)</p>
                <h2 class="mt-0.5 font-heading text-xl font-bold"><?= e((string) $event['judul']) ?></h2>
                <p class="mt-1 text-xs text-[var(--color-muted-foreground)]">
                    Atur batas waktu, nominal minimum shodaqoh, serta pertanyaan bercabang untuk bagian <strong>Umum</strong>, <strong>Hadir</strong>, dan <strong>Izin</strong>.
                </p>
            </div>
            <a href="/event/besar/<?= e((string) $eventId) ?>" class="btn-secondary shrink-0">Kembali ke Detail</a>
        </div>
    </section>

    <?php if ($sudahAdaRespons): ?>
        <div class="callout border-amber-300 bg-amber-50 text-amber-900">
            <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
            <span>Form event ini dikunci karena sudah ada peserta yang mengisi respons.</span>
        </div>
    <?php endif; ?>

    <form method="post" action="/event/besar/<?= e((string) $eventId) ?>/form-builder" class="space-y-6">
        <?= csrf_field() ?>
        <fieldset <?= $sudahAdaRespons ? 'disabled' : '' ?> class="space-y-6">
            <!-- Pengaturan Inti Form -->
            <section class="card space-y-4 border-t-4 border-t-primary">
                <div>
                    <h3 class="font-heading text-base font-semibold">Pengaturan Utama & Shodaqoh</h3>
                    <p class="text-xs text-[var(--color-muted-foreground)]">
                        Bagian inti form otomatis menyertakan pilihan <strong>Konfirmasi Kehadiran (Hadir / Izin)</strong>,
                        <strong>Shodaqoh (jika Hadir: Nama Penerima untuk Tunai, atau QRIS + Upload Bukti Transfer untuk QRIS)</strong>,
                        dan <strong>Alasan Tidak Hadir (jika Izin)</strong>.
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="deadline_form" class="label">Batas Waktu Pengisian Form (Deadline)</label>
                        <input id="deadline_form" name="deadline_form" type="datetime-local" class="input"
                               value="<?= e($toLocalDt((string) ($event['deadline_form'] ?? ''))) ?>">
                    </div>
                    <div>
                        <label for="nominal_shodaqoh_min" class="label">Nominal Shodaqoh Minimum (Rp, untuk yang Hadir)</label>
                        <input id="nominal_shodaqoh_min" name="nominal_shodaqoh_min" type="number" min="0" step="1000" required class="input"
                               value="<?= e((string) ((int) ($event['nominal_shodaqoh_min'] ?? 0))) ?>">
                    </div>
                </div>
            </section>

            <!-- Daftar Pertanyaan / Bagian -->
            <section class="card space-y-4">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h3 class="font-heading text-base font-semibold">Pertanyaan & Elemen Tambahan</h3>
                        <p class="text-xs text-[var(--color-muted-foreground)]">
                            Pilih <strong>Bagian</strong> untuk menentukan kapan pertanyaan muncul (mirip bagian/section di Google Form).
                        </p>
                    </div>
                    <?php if (!$sudahAdaRespons): ?>
                        <button type="button" id="btn-tambah-q" class="btn-primary shrink-0 px-3 py-1.5 text-xs">
                            + Tambah Pertanyaan
                        </button>
                    <?php endif; ?>
                </div>

                <?php if (!$sudahAdaRespons): ?>
                    <div class="flex flex-wrap gap-2 rounded-lg bg-muted p-2.5 text-xs">
                        <span class="self-center font-medium text-[var(--color-muted-foreground)]">Template cepat:</span>
                        <button type="button" class="btn-secondary px-2.5 py-1 text-xs" onclick="tambahPreset('hadir', 'radio', 'Ukuran Jersey', 'S\nM\nL\nXL\nXXL', 1)">+ Ukuran Jersey (Hadir)</button>
                        <button type="button" class="btn-secondary px-2.5 py-1 text-xs" onclick="tambahPreset('izin', 'file', 'Upload Surat Izin', '', 0)">+ Upload Surat Izin (Izin)</button>
                        <button type="button" class="btn-secondary px-2.5 py-1 text-xs" onclick="tambahPreset('izin', 'link', 'Unduh Format Surat Izin', 'https://example.com/format-surat-izin.pdf', 0)">+ Unduh Format Surat (Izin)</button>
                    </div>
                <?php endif; ?>

                <div id="builder-container" class="space-y-4">
                    <?php if ($formFields === []): ?>
                        <p id="builder-empty" class="text-sm text-[var(--color-muted-foreground)]">
                            Belum ada pertanyaan tambahan. Klik "+ Tambah Pertanyaan" atau gunakan template cepat di atas.
                        </p>
                    <?php endif; ?>
                    <?php foreach ($formFields as $idx => $ff): ?>
                        <div class="q-card space-y-3 rounded-xl border border-border p-4">
                            <div class="grid gap-3 sm:grid-cols-12">
                                <div class="sm:col-span-4">
                                    <label class="label text-xs">Muncul Pada Bagian</label>
                                    <select name="fields[<?= e((string) $idx) ?>][bagian]" class="input">
                                        <option value="semua" <?= ($ff['bagian'] ?? 'semua') === 'semua' ? 'selected' : '' ?>>Umum (Selalu Tampil)</option>
                                        <option value="hadir" <?= ($ff['bagian'] ?? '') === 'hadir' ? 'selected' : '' ?>>Jika Memilih Hadir</option>
                                        <option value="izin" <?= ($ff['bagian'] ?? '') === 'izin' ? 'selected' : '' ?>>Jika Memilih Izin</option>
                                    </select>
                                </div>
                                <div class="sm:col-span-4">
                                    <label class="label text-xs">Tipe Jawaban</label>
                                    <select name="fields[<?= e((string) $idx) ?>][tipe]" class="input q-tipe" onchange="toggleNilaiHint(this)">
                                        <option value="teks" <?= ($ff['tipe'] ?? '') === 'teks' ? 'selected' : '' ?>>Isian Teks</option>
                                        <option value="radio" <?= ($ff['tipe'] ?? '') === 'radio' ? 'selected' : '' ?>>Pilihan Ganda (Radio Button)</option>
                                        <option value="pilihan" <?= ($ff['tipe'] ?? '') === 'pilihan' ? 'selected' : '' ?>>Dropdown Pilihan</option>
                                        <option value="file" <?= ($ff['tipe'] ?? '') === 'file' ? 'selected' : '' ?>>Upload File (JPG/PNG/PDF)</option>
                                        <option value="link" <?= ($ff['tipe'] ?? '') === 'link' ? 'selected' : '' ?>>Tautan / Unduh Format (URL)</option>
                                    </select>
                                </div>
                                <div class="flex items-end justify-between gap-2 sm:col-span-4">
                                    <label class="inline-flex items-center gap-2 text-xs font-medium">
                                        <input type="checkbox" name="fields[<?= e((string) $idx) ?>][wajib]" value="1" <?= !empty($ff['wajib']) ? 'checked' : '' ?>>
                                        <span>Wajib diisi</span>
                                    </label>
                                    <button type="button" class="btn-secondary px-2.5 py-1 text-xs text-red-600" onclick="this.closest('.q-card').remove()">Hapus</button>
                                </div>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="label text-xs">Pertanyaan / Label</label>
                                    <input type="text" name="fields[<?= e((string) $idx) ?>][label]" required maxlength="150" class="input"
                                           value="<?= e((string) $ff['label']) ?>" placeholder="Contoh: Ukuran Jersey">
                                </div>
                                <div>
                                    <label class="label text-xs">Keterangan Tambahan (Opsional)</label>
                                    <input type="text" name="fields[<?= e((string) $idx) ?>][deskripsi]" maxlength="255" class="input"
                                           value="<?= e((string) ($ff['deskripsi'] ?? '')) ?>" placeholder="Contoh: Pilih ukuran sesuai kebutuhan">
                                </div>
                            </div>
                            <div class="q-nilai-wrap">
                                <label class="label text-xs q-nilai-label">Opsi (1 per baris) / URL Tautan</label>
                                <textarea name="fields[<?= e((string) $idx) ?>][nilai]" rows="2" class="input"><?= e((string) ($ff['nilai'] ?? '')) ?></textarea>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <?php if (!$sudahAdaRespons): ?>
                <div class="flex justify-end gap-2">
                    <a href="/event/besar/<?= e((string) $eventId) ?>" class="btn-secondary">Batal</a>
                    <button type="submit" class="btn-primary">Simpan Form Event</button>
                </div>
            <?php endif; ?>
        </fieldset>
    </form>
</div>

<script>
let qCounter = document.querySelectorAll('#builder-container .q-card').length;

function toggleNilaiHint(selectEl) {
    const card = selectEl.closest('.q-card');
    const wrap = card.querySelector('.q-nilai-wrap');
    const label = card.querySelector('.q-nilai-label');
    const val = selectEl.value;
    if (val === 'teks' || val === 'file') {
        wrap.classList.add('hidden');
    } else if (val === 'link') {
        wrap.classList.remove('hidden');
        label.textContent = 'URL Tautan (https://...)';
    } else {
        wrap.classList.remove('hidden');
        label.textContent = 'Daftar Opsi Jawaban (satu opsi per baris)';
    }
}

function tambahPreset(bagian, tipe, label, nilai, wajib) {
    const container = document.getElementById('builder-container');
    const empty = document.getElementById('builder-empty');
    if (empty) empty.remove();

    const idx = qCounter++;
    const div = document.createElement('div');
    div.className = 'q-card space-y-3 rounded-xl border border-border p-4';
    div.innerHTML = `
        <div class="grid gap-3 sm:grid-cols-12">
            <div class="sm:col-span-4">
                <label class="label text-xs">Muncul Pada Bagian</label>
                <select name="fields[${idx}][bagian]" class="input">
                    <option value="semua" ${bagian === 'semua' ? 'selected' : ''}>Umum (Selalu Tampil)</option>
                    <option value="hadir" ${bagian === 'hadir' ? 'selected' : ''}>Jika Memilih Hadir</option>
                    <option value="izin" ${bagian === 'izin' ? 'selected' : ''}>Jika Memilih Izin</option>
                </select>
            </div>
            <div class="sm:col-span-4">
                <label class="label text-xs">Tipe Jawaban</label>
                <select name="fields[${idx}][tipe]" class="input q-tipe" onchange="toggleNilaiHint(this)">
                    <option value="teks" ${tipe === 'teks' ? 'selected' : ''}>Isian Teks</option>
                    <option value="radio" ${tipe === 'radio' ? 'selected' : ''}>Pilihan Ganda (Radio Button)</option>
                    <option value="pilihan" ${tipe === 'pilihan' ? 'selected' : ''}>Dropdown Pilihan</option>
                    <option value="file" ${tipe === 'file' ? 'selected' : ''}>Upload File (JPG/PNG/PDF)</option>
                    <option value="link" ${tipe === 'link' ? 'selected' : ''}>Tautan / Unduh Format (URL)</option>
                </select>
            </div>
            <div class="flex items-end justify-between gap-2 sm:col-span-4">
                <label class="inline-flex items-center gap-2 text-xs font-medium">
                    <input type="checkbox" name="fields[${idx}][wajib]" value="1" ${wajib ? 'checked' : ''}>
                    <span>Wajib diisi</span>
                </label>
                <button type="button" class="btn-secondary px-2.5 py-1 text-xs text-red-600" onclick="this.closest('.q-card').remove()">Hapus</button>
            </div>
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <label class="label text-xs">Pertanyaan / Label</label>
                <input type="text" name="fields[${idx}][label]" required maxlength="150" class="input" value="${label}" placeholder="Contoh: Ukuran Jersey">
            </div>
            <div>
                <label class="label text-xs">Keterangan Tambahan (Opsional)</label>
                <input type="text" name="fields[${idx}][deskripsi]" maxlength="255" class="input" placeholder="Opsional">
            </div>
        </div>
        <div class="q-nilai-wrap">
            <label class="label text-xs q-nilai-label">Opsi (1 per baris) / URL Tautan</label>
            <textarea name="fields[${idx}][nilai]" rows="2" class="input">${nilai}</textarea>
        </div>
    `;
    container.appendChild(div);
    toggleNilaiHint(div.querySelector('.q-tipe'));
}

document.getElementById('btn-tambah-q')?.addEventListener('click', () => {
    tambahPreset('semua', 'teks', '', '', 0);
});

document.querySelectorAll('.q-tipe').forEach(toggleNilaiHint);
</script>
