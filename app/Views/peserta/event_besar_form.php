<?php

declare(strict_types=1);

/** @var array<string, mixed> $event */
/** @var bool $bisaEdit */
/** @var bool $qrisTersedia */
/** @var array<string, string> $errors */
/** @var string|null $pesanGalat */

$eventId = (int) $event['id'];
$sesiList = $event['sesi_list'] ?? [];
$fields = $event['form_fields'] ?? [];
$resp = is_array($event['response'] ?? null) ? $event['response'] : null;

$kehadiran = (string) ($resp['kehadiran'] ?? 'hadir');
$alasanIzin = (string) ($resp['alasan_izin'] ?? '');
$nominalMin = (int) ($event['nominal_shodaqoh_min'] ?? 0);
$nominalVal = $resp !== null && $kehadiran === 'hadir' ? (int) ($resp['nominal_shodaqoh'] ?? $nominalMin) : $nominalMin;
$metodeVal = (string) ($resp['metode_shodaqoh'] ?? 'tunai');
$jawabanMap = [];
if (!empty($resp['jawaban_tambahan'])) {
    $dec = json_decode((string) $resp['jawaban_tambahan'], true);
    if (is_array($dec)) {
        $jawabanMap = $dec;
    }
}

$fieldsByBagian = ['semua' => [], 'hadir' => [], 'izin' => []];
foreach ($fields as $ff) {
    $b = (string) ($ff['bagian'] ?? 'semua');
    if (!isset($fieldsByBagian[$b])) {
        $b = 'semua';
    }
    $fieldsByBagian[$b][] = $ff;
}
$namaPenerimaVal = (string) ($jawabanMap['_nama_penerima'] ?? '');
$buktiTransferPath = (string) ($jawabanMap['_bukti_transfer'] ?? '');
$respId = $resp !== null && isset($resp['id']) ? (int) $resp['id'] : 0;

$renderField = static function (array $ff) use ($jawabanMap, $errors, $eventId, $resp): void {
    $fid = (string) $ff['id'];
    $tipe = (string) $ff['tipe'];
    $valSekarang = (string) ($jawabanMap[$fid] ?? '');
    $respId = $resp !== null && isset($resp['id']) ? (int) $resp['id'] : 0;
    ?>
    <div class="space-y-1.5 rounded-lg border border-border p-3">
        <?php if ($tipe === 'link'): ?>
            <div class="flex items-center justify-between gap-2">
                <div>
                    <p class="text-sm font-medium"><?= e((string) $ff['label']) ?></p>
                    <?php if (!empty($ff['deskripsi'])): ?>
                        <p class="text-xs text-[var(--color-muted-foreground)]"><?= e((string) $ff['deskripsi']) ?></p>
                    <?php endif; ?>
                </div>
                <a href="<?= e((string) ($ff['nilai'] ?? '#')) ?>" target="_blank" rel="noopener noreferrer"
                   class="btn-secondary shrink-0 px-3 py-1.5 text-xs">Buka / Unduh</a>
            </div>
        <?php else: ?>
            <label for="field_<?= e($fid) ?>" class="label mb-0">
                <?= e((string) $ff['label']) ?>
                <?php if (!empty($ff['wajib'])): ?><span class="text-red-600">*</span><?php endif; ?>
            </label>
            <?php if (!empty($ff['deskripsi'])): ?>
                <p class="text-xs text-[var(--color-muted-foreground)]"><?= e((string) $ff['deskripsi']) ?></p>
            <?php endif; ?>

            <?php if ($tipe === 'teks'): ?>
                <input id="field_<?= e($fid) ?>" name="jawaban[<?= e($fid) ?>]" type="text" class="input"
                       value="<?= e($valSekarang) ?>">
            <?php elseif ($tipe === 'radio'): ?>
                <?php
                $opsi = array_values(array_filter(
                    array_map('trim', preg_split('/\r\n|\r|\n/', (string) ($ff['nilai'] ?? '')) ?: []),
                    static fn (string $v): bool => $v !== ''
                ));
                ?>
                <div class="space-y-1.5 pt-1">
                    <?php foreach ($opsi as $op): ?>
                        <label class="flex cursor-pointer items-center gap-2 text-sm">
                            <input type="radio" name="jawaban[<?= e($fid) ?>]" value="<?= e($op) ?>" <?= $valSekarang === $op ? 'checked' : '' ?>>
                            <span><?= e($op) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php elseif ($tipe === 'pilihan'): ?>
                <?php
                $opsi = array_values(array_filter(
                    array_map('trim', preg_split('/\r\n|\r|\n/', (string) ($ff['nilai'] ?? '')) ?: []),
                    static fn (string $v): bool => $v !== ''
                ));
                ?>
                <select id="field_<?= e($fid) ?>" name="jawaban[<?= e($fid) ?>]" class="input">
                    <option value="">-- Pilih --</option>
                    <?php foreach ($opsi as $op): ?>
                        <option value="<?= e($op) ?>" <?= $valSekarang === $op ? 'selected' : '' ?>><?= e($op) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php elseif ($tipe === 'file'): ?>
                <input id="field_<?= e($fid) ?>" name="jawaban_file[<?= e($fid) ?>]" type="file"
                       accept=".jpg,.jpeg,.png,.webp,.pdf" class="input text-xs">
                <p class="text-[11px] text-[var(--color-muted-foreground)]">Format: JPG, PNG, WebP, atau PDF (maks. 5 MB).</p>
                <?php if ($valSekarang !== '' && $respId > 0): ?>
                    <p class="text-xs">
                        Berkas tersimpan:
                        <a href="/event/besar/<?= e((string) $eventId) ?>/berkas/<?= e((string) $respId) ?>/<?= e($fid) ?>"
                           target="_blank" rel="noopener noreferrer" class="underline text-primary">Lihat berkas saat ini</a>
                    </p>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (!empty($errors['jawaban.' . $fid])): ?>
            <p class="text-xs text-red-600"><?= e($errors['jawaban.' . $fid]) ?></p>
        <?php endif; ?>
    </div>
    <?php
};
?>
<div class="mx-auto max-w-2xl space-y-6">
    <section class="card space-y-2 border-t-4 border-t-primary">
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="eyebrow">Event Besar</p>
                <h2 class="mt-0.5 font-heading text-xl font-bold"><?= e((string) $event['judul']) ?></h2>
                <p class="mt-1 text-xs text-[var(--color-muted-foreground)]">
                    <?= e(date('d M Y H:i', strtotime((string) $event['mulai_at']))) ?> –
                    <?= !empty($event['selesai_at']) ? e(date('d M Y H:i', strtotime((string) $event['selesai_at']))) : '-' ?> WIB
                    <?php if (!empty($event['lokasi'])): ?>
                        · <?= e((string) $event['lokasi']) ?>
                    <?php endif; ?>
                </p>
            </div>
            <a href="/event" class="btn-secondary shrink-0 px-3 py-1.5 text-xs">Kembali</a>
        </div>

        <?php if (!empty($event['deskripsi'])): ?>
            <p class="text-sm text-[var(--color-muted-foreground)]"><?= nl2br(e((string) $event['deskripsi'])) ?></p>
        <?php endif; ?>

        <?php if (!empty($event['deadline_form'])): ?>
            <div class="rounded-lg bg-muted px-3 py-2 text-xs">
                <strong>Batas Pengisian Form:</strong>
                <?= e(date('d M Y H:i', strtotime((string) $event['deadline_form']))) ?> WIB
                <span class="ml-2 font-semibold text-primary" data-countdown="<?= e((string) $event['deadline_form']) ?>"></span>
            </div>
        <?php endif; ?>

        <?php if ($sesiList !== []): ?>
            <div class="pt-1">
                <p class="text-xs font-semibold text-[var(--color-muted-foreground)]">Daftar Sesi:</p>
                <ul class="mt-1 space-y-1 text-xs">
                    <?php foreach ($sesiList as $s): ?>
                        <li>
                            <strong><?= e((string) $s['nama']) ?>:</strong>
                            <?= e(date('d M Y H:i', strtotime((string) $s['mulai_at']))) ?> – <?= e(date('H:i', strtotime((string) $s['selesai_at']))) ?> WIB
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </section>

    <?php if (!empty($pesanGalat)): ?>
        <div class="callout border-red-300 bg-red-50 text-red-800">
            <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
            <span><?= e($pesanGalat) ?></span>
        </div>
    <?php endif; ?>

    <?php if (!$bisaEdit): ?>
        <div class="callout border-amber-300 bg-amber-50 text-amber-900">
            <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
            <span>Pengisian dan perubahan form sudah ditutup (melewati deadline atau event ditutup).</span>
        </div>
    <?php endif; ?>

    <?php if ($resp !== null && isset($resp['status_konfirmasi']) && $kehadiran === 'hadir'): ?>
        <div class="callout">
            <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
            <span>Status konfirmasi shodaqoh Anda: <strong class="uppercase"><?= e((string) $resp['status_konfirmasi']) ?></strong></span>
        </div>
    <?php endif; ?>

    <form method="post" action="/event/besar/<?= e((string) $eventId) ?>/form" enctype="multipart/form-data" class="space-y-5">
        <?= csrf_field() ?>
        <fieldset <?= !$bisaEdit ? 'disabled' : '' ?> class="space-y-5">
            <!-- Bagian 1: Konfirmasi Kehadiran & Umum -->
            <section class="card space-y-4">
                <h3 class="font-heading text-base font-semibold">Bagian 1: Konfirmasi Kehadiran</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-border p-3 text-sm">
                        <input type="radio" name="kehadiran" value="hadir" <?= $kehadiran === 'hadir' ? 'checked' : '' ?> onchange="toggleKehadiran()">
                        <span class="font-medium">Hadir</span>
                    </label>
                    <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-border p-3 text-sm">
                        <input type="radio" name="kehadiran" value="izin" <?= $kehadiran === 'izin' ? 'checked' : '' ?> onchange="toggleKehadiran()">
                        <span class="font-medium">Izin (Berlaku semua sesi)</span>
                    </label>
                </div>

                <?php foreach ($fieldsByBagian['semua'] as $ff): ?>
                    <?php $renderField($ff); ?>
                <?php endforeach; ?>
            </section>

            <!-- Bagian 2: Khusus Hadir (Shodaqoh + Pertanyaan Hadir + Sub-bagian QRIS) -->
            <section id="box-shodaqoh" class="card space-y-4 <?= $kehadiran === 'hadir' ? '' : 'hidden' ?>">
                <h3 class="font-heading text-base font-semibold">Bagian 2: Kehadiran &amp; Shodaqoh Event</h3>

                <div>
                    <label for="nominal_shodaqoh" class="label">
                        Nominal Shodaqoh (Minimal Rp <?= e(number_format($nominalMin, 0, ',', '.')) ?>)
                    </label>
                    <input id="nominal_shodaqoh" name="nominal_shodaqoh" type="number" min="<?= e((string) $nominalMin) ?>" step="1000" class="input"
                           value="<?= e((string) $nominalVal) ?>">
                    <?php if (!empty($errors['nominal_shodaqoh'])): ?>
                        <p class="mt-1 text-xs text-red-600"><?= e($errors['nominal_shodaqoh']) ?></p>
                    <?php endif; ?>
                </div>

                <div class="space-y-2">
                    <label class="label">Metode Shodaqoh</label>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-border p-3 text-sm">
                            <input type="radio" name="metode_shodaqoh" value="tunai" <?= $metodeVal === 'tunai' ? 'checked' : '' ?> onchange="toggleMetode()">
                            <span>Tunai (Cash)</span>
                        </label>
                        <label class="flex items-center gap-2 rounded-lg border border-border p-3 text-sm <?= !$qrisTersedia ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer' ?>">
                            <input type="radio" name="metode_shodaqoh" value="qris"
                                   <?= $metodeVal === 'qris' && $qrisTersedia ? 'checked' : '' ?>
                                   <?= !$qrisTersedia ? 'disabled' : '' ?>
                                   onchange="toggleMetode()">
                            <span>QRIS <?= !$qrisTersedia ? '(Belum diunggah)' : '' ?></span>
                        </label>
                    </div>
                    <?php if (!empty($errors['metode_shodaqoh'])): ?>
                        <p class="mt-1 text-xs text-red-600"><?= e($errors['metode_shodaqoh']) ?></p>
                    <?php endif; ?>

                    <div id="box-tunai" class="rounded-lg border border-border p-3 <?= $metodeVal === 'tunai' ? '' : 'hidden' ?>">
                        <label for="nama_penerima" class="label">Nama Penerima Shodaqoh <span class="text-red-600">*</span></label>
                        <input id="nama_penerima" name="nama_penerima" type="text" maxlength="100" class="input"
                               value="<?= e($namaPenerimaVal) ?>" placeholder="Tuliskan nama petugas/penerima tunai">
                        <?php if (!empty($errors['nama_penerima'])): ?>
                            <p class="mt-1 text-xs text-red-600"><?= e($errors['nama_penerima']) ?></p>
                        <?php endif; ?>
                    </div>

                    <?php if ($qrisTersedia): ?>
                        <div id="box-qris" class="space-y-3 rounded-lg border border-border p-4 <?= $metodeVal === 'qris' ? '' : 'hidden' ?>">
                            <p class="text-center text-xs font-medium text-[var(--color-muted-foreground)]">Pindai QRIS berikut untuk melakukan pembayaran shodaqoh:</p>
                            <img src="/qris/gambar" alt="QRIS Pembayaran" class="mx-auto max-h-64 rounded-lg border border-border object-contain">
                            <div class="space-y-1.5 border-t border-border pt-3">
                                <label for="bukti_transfer" class="label mb-0">Upload Bukti Transfer QRIS <span class="text-red-600">*</span></label>
                                <input id="bukti_transfer" name="bukti_transfer" type="file" accept=".jpg,.jpeg,.png,.webp,.pdf" class="input text-xs">
                                <p class="text-[11px] text-[var(--color-muted-foreground)]">Format: JPG, PNG, WebP, atau PDF (maks. 5 MB).</p>
                                <?php if ($buktiTransferPath !== '' && $respId > 0): ?>
                                    <p class="text-xs">
                                        Bukti tersimpan:
                                        <a href="/event/besar/<?= e((string) $eventId) ?>/berkas/<?= e((string) $respId) ?>/_bukti_transfer"
                                           target="_blank" rel="noopener noreferrer" class="underline text-primary">Lihat bukti saat ini</a>
                                    </p>
                                <?php endif; ?>
                                <?php if (!empty($errors['bukti_transfer'])): ?>
                                    <p class="text-xs text-red-600"><?= e($errors['bukti_transfer']) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <?php foreach ($fieldsByBagian['hadir'] as $ff): ?>
                    <?php $renderField($ff); ?>
                <?php endforeach; ?>
            </section>

            <!-- Bagian 3: Khusus Izin -->
            <section id="box-izin" class="card space-y-4 <?= $kehadiran === 'izin' ? '' : 'hidden' ?>">
                <h3 class="font-heading text-base font-semibold">Bagian 2: Keterangan Izin</h3>

                <div>
                    <label for="alasan_izin" class="label">Alasan Tidak Hadir <span class="text-red-600">*</span></label>
                    <textarea id="alasan_izin" name="alasan_izin" rows="2" maxlength="255" class="input"
                              placeholder="Tuliskan alasan izin..."><?= e($alasanIzin) ?></textarea>
                    <?php if (!empty($errors['alasan_izin'])): ?>
                        <p class="mt-1 text-xs text-red-600"><?= e($errors['alasan_izin']) ?></p>
                    <?php endif; ?>
                </div>

                <?php foreach ($fieldsByBagian['izin'] as $ff): ?>
                    <?php $renderField($ff); ?>
                <?php endforeach; ?>
            </section>

            <?php if ($bisaEdit): ?>
                <div class="flex justify-end">
                    <button type="submit" class="btn-primary w-full sm:w-auto">
                        <?= $resp !== null ? 'Perbarui Respons' : 'Kirim Respons' ?>
                    </button>
                </div>
            <?php endif; ?>
        </fieldset>
    </form>
</div>

<script>
function toggleKehadiran() {
    const val = document.querySelector('input[name="kehadiran"]:checked')?.value || 'hadir';
    document.getElementById('box-izin').classList.toggle('hidden', val !== 'izin');
    document.getElementById('box-shodaqoh').classList.toggle('hidden', val !== 'hadir');
}

function toggleMetode() {
    const val = document.querySelector('input[name="metode_shodaqoh"]:checked')?.value || 'tunai';
    document.getElementById('box-tunai')?.classList.toggle('hidden', val !== 'tunai');
    document.getElementById('box-qris')?.classList.toggle('hidden', val !== 'qris');
}

(function () {
    document.querySelectorAll('[data-countdown]').forEach((el) => {
        const target = new Date(el.getAttribute('data-countdown').replace(' ', 'T') + '+07:00').getTime();
        const update = () => {
            const diff = target - Date.now();
            if (diff <= 0) {
                el.textContent = '(Batas waktu berakhir)';
                return;
            }
            const hari = Math.floor(diff / 86400000);
            const jam = Math.floor((diff % 86400000) / 3600000);
            const menit = Math.floor((diff % 3600000) / 60000);
            el.textContent = `(Sisa ${hari}h ${jam}j ${menit}m)`;
        };
        update();
        setInterval(update, 60000);
    });
})();
</script>
