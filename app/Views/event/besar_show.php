<?php

declare(strict_types=1);

/** @var array<string, mixed> $event */
/** @var array<int, array{id: int, nama: string}> $kelompokList */
/** @var array<int, array<string, mixed>> $sesiRekap */
/** @var array<string, int>|null $rekapRespons */
/** @var array<int, array<string, mixed>> $responses */
/** @var array<string, string> $filterResp */
/** @var bool $sudahAdaRespons */
/** @var bool $bisaUbah */
/** @var bool $bisaHapus */
/** @var bool $bisaAturFormFields */
/** @var bool $adalahPembuat */
/** @var bool $bisaLihatRespons */
/** @var bool $bisaKonfirmasiShodaqoh */
/** @var bool $bisaPresensi */

$eventId = (int) $event['id'];
$sesiList = $event['sesi_list'] ?? [];
$formFields = $event['form_fields'] ?? [];
$sesiRekapMap = [];
foreach ($sesiRekap as $sr) {
    $sesiRekapMap[(int) $sr['sesi_id']] = $sr;
}
?>
<div class="space-y-6">
    <section class="card">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <p class="eyebrow">Detail Event Besar</p>
                <h2 class="mt-0.5 font-heading text-xl font-bold"><?= e((string) $event['judul']) ?></h2>
                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                    <?= e(date('d M Y H:i', strtotime((string) $event['mulai_at']))) ?> –
                    <?= !empty($event['selesai_at']) ? e(date('d M Y H:i', strtotime((string) $event['selesai_at']))) : '-' ?> WIB
                    <?php if (!empty($event['lokasi'])): ?>
                        · <?= e((string) $event['lokasi']) ?>
                    <?php endif; ?>
                </p>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                    <span class="badge-info">Status: <?= e(strtoupper((string) $event['status'])) ?></span>
                    <span class="badge-muted">Deadline Form: <?= !empty($event['deadline_form']) ? e(date('d M Y H:i', strtotime((string) $event['deadline_form']))) : '-' ?></span>
                    <span class="badge-muted">Shodaqoh Min: Rp <?= e(number_format((int) ($event['nominal_shodaqoh_min'] ?? 0), 0, ',', '.')) ?></span>
                    <span class="badge-muted">
                        Target: <?= ($event['target'] ?? 'semua') === 'semua'
                            ? 'Semua kelompok'
                            : e(implode(', ', array_column($kelompokList, 'nama'))) ?>
                    </span>
                </div>
                <?php if (!empty($event['deskripsi'])): ?>
                    <p class="mt-3 text-sm"><?= nl2br(e((string) $event['deskripsi'])) ?></p>
                <?php endif; ?>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="/event/besar" class="btn-secondary">Kembali</a>
                <?php if ($adalahPembuat && ($bisaUbah ?? false)): ?>
                    <a href="/event/besar/<?= e((string) $eventId) ?>/form-builder" class="btn-primary">
                        Buat / Atur Form
                    </a>
                <?php endif; ?>
                <?php if ($bisaUbah): ?>
                    <a href="/event/besar/<?= e((string) $eventId) ?>/ubah" class="btn-secondary">Ubah</a>
                    <?php if (($event['status'] ?? '') !== 'terbuka'): ?>
                        <form method="post" action="/event/besar/<?= e((string) $eventId) ?>/status" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="status" value="terbuka">
                            <button type="submit" class="btn-primary">Buka Event</button>
                        </form>
                    <?php endif; ?>
                    <?php if (($event['status'] ?? '') === 'terbuka'): ?>
                        <form method="post" action="/event/besar/<?= e((string) $eventId) ?>/status" class="inline"
                              onsubmit="return confirmSwalForm(event, 'Tutup event ini?', 'Muda-Mudi tidak lagi bisa mengisi form atau melakukan presensi.');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="status" value="ditutup">
                            <button type="submit" class="btn-secondary">Tutup Event</button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($bisaHapus): ?>
                    <form method="post" action="/event/besar/<?= e((string) $eventId) ?>/hapus" class="inline"
                          onsubmit="return confirmSwalForm(event, 'Hapus event besar?', 'Event draft ini akan dihapus permanen.');">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn-secondary text-red-600">Hapus</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- Sesi Presensi -->
    <section class="card space-y-4">
        <div class="flex items-center justify-between gap-2">
            <div>
                <h3 class="font-heading text-base font-semibold">Sesi Presensi (<?= e((string) count($sesiList)) ?>)</h3>
                <p class="text-xs text-[var(--color-muted-foreground)]">
                    Presensi QR dan manual berjalan per sesi melalui menu Presensi. Sesi yang sudah memiliki presensi tidak dapat dihapus.
                </p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[680px] text-left text-sm">
                <thead class="bg-muted text-[var(--color-muted-foreground)]">
                    <tr>
                        <th scope="col" class="px-3 py-2 font-semibold">#</th>
                        <th scope="col" class="px-3 py-2 font-semibold">Nama Sesi</th>
                        <th scope="col" class="px-3 py-2 font-semibold">Waktu</th>
                        <th scope="col" class="px-3 py-2 text-center font-semibold">Hadir</th>
                        <th scope="col" class="px-3 py-2 text-center font-semibold">Terlambat</th>
                        <th scope="col" class="px-3 py-2 text-center font-semibold">Izin</th>
                        <th scope="col" class="px-3 py-2 text-center font-semibold">Alpa</th>
                        <th scope="col" class="px-3 py-2 text-right font-semibold">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <?php foreach ($sesiList as $sesi): ?>
                        <?php
                        $sid = (int) $sesi['id'];
                        $sr = $sesiRekapMap[$sid] ?? ['hadir' => 0, 'terlambat' => 0, 'izin' => 0, 'alpa' => 0, 'total' => 0];
                        ?>
                        <tr>
                            <td class="px-3 py-2 text-xs"><?= e((string) $sesi['urutan']) ?></td>
                            <td class="px-3 py-2 font-medium"><?= e((string) $sesi['nama']) ?></td>
                            <td class="px-3 py-2 text-xs">
                                <?= e(date('d M Y H:i', strtotime((string) $sesi['mulai_at']))) ?> –
                                <?= e(date('H:i', strtotime((string) $sesi['selesai_at']))) ?> WIB
                            </td>
                            <td class="px-3 py-2 text-center"><span class="badge-success"><?= e((string) $sr['hadir']) ?></span></td>
                            <td class="px-3 py-2 text-center"><span class="badge-warning"><?= e((string) $sr['terlambat']) ?></span></td>
                            <td class="px-3 py-2 text-center"><span class="badge-info"><?= e((string) $sr['izin']) ?></span></td>
                            <td class="px-3 py-2 text-center"><span class="badge-danger"><?= e((string) $sr['alpa']) ?></span></td>
                            <td class="px-3 py-2 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <?php if ($bisaPresensi): ?>
                                        <a href="/presensi/rekap?event_id=<?= e((string) $eventId) ?>&sesi_id=<?= e((string) $sid) ?>"
                                           class="btn-secondary px-2.5 py-1 text-xs">Rekap Sesi</a>
                                    <?php endif; ?>
                                    <?php if ($bisaUbah && count($sesiList) > 1 && (int) ($sr['total'] ?? 0) === 0): ?>
                                        <form method="post" action="/event/besar/<?= e((string) $eventId) ?>/sesi/<?= e((string) $sid) ?>/hapus" class="inline"
                                              onsubmit="return confirmSwalForm(event, 'Hapus sesi ini?', 'Sesi <?= e((string) $sesi['nama']) ?> akan dihapus.');">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn-secondary px-2.5 py-1 text-xs text-red-600">Hapus</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($bisaUbah): ?>
            <form method="post" action="/event/besar/<?= e((string) $eventId) ?>/sesi" class="grid gap-3 rounded-lg border border-border p-3 sm:grid-cols-12">
                <?= csrf_field() ?>
                <div class="sm:col-span-4">
                    <label for="sesi_nama" class="label text-xs">Tambah Sesi Baru</label>
                    <input id="sesi_nama" name="nama" type="text" required maxlength="100" class="input" placeholder="Contoh: Sesi Siang">
                </div>
                <div class="sm:col-span-3">
                    <label for="sesi_mulai" class="label text-xs">Mulai</label>
                    <input id="sesi_mulai" name="mulai_at" type="datetime-local" required class="input">
                </div>
                <div class="sm:col-span-3">
                    <label for="sesi_selesai" class="label text-xs">Selesai</label>
                    <input id="sesi_selesai" name="selesai_at" type="datetime-local" required class="input">
                </div>
                <div class="flex items-end sm:col-span-2">
                    <button type="submit" class="btn-primary w-full text-xs">Tambah Sesi</button>
                </div>
            </form>
        <?php endif; ?>
    </section>

    <!-- Form Event Besar (Google Form Style) -->
    <section class="card space-y-4">
        <div class="flex items-center justify-between gap-2">
            <div>
                <h3 class="font-heading text-base font-semibold">Susunan Form Muda-Mudi (<?= e((string) count($formFields)) ?> pertanyaan tambahan)</h3>
                <p class="text-xs text-[var(--color-muted-foreground)]">
                    Hanya pembuat event yang dapat mengatur form (bagian Umum, Hadir, QRIS, Izin).
                    <?php if ($sudahAdaRespons): ?>
                        <strong>Form dikunci karena sudah ada respons muda-mudi.</strong>
                    <?php endif; ?>
                </p>
            </div>
            <?php if ($adalahPembuat && $bisaUbah): ?>
                <a href="/event/besar/<?= e((string) $eventId) ?>/form-builder" class="btn-primary shrink-0 px-3 py-1.5 text-xs">
                    <?= $sudahAdaRespons ? 'Lihat Form Builder' : 'Buat / Atur Form' ?>
                </a>
            <?php endif; ?>
        </div>

        <?php if ($formFields === []): ?>
            <p class="text-sm text-[var(--color-muted-foreground)]">
                Form hanya berisi konfirmasi hadir/izin dan shodaqoh. Klik <strong>Buat / Atur Form</strong> untuk menambahkan pertanyaan atau upload berkas.
            </p>
        <?php else: ?>
            <ul class="space-y-2 text-sm">
                <?php foreach ($formFields as $ff): ?>
                    <?php
                    $bagianLabel = match ($ff['bagian'] ?? 'semua') {
                        'hadir' => 'Bagian Hadir',
                        'izin' => 'Bagian Izin',
                        default => 'Umum',
                    };
                    ?>
                    <li class="rounded-lg border border-border p-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="badge-info"><?= e($bagianLabel) ?></span>
                            <span class="badge-muted uppercase"><?= e((string) $ff['tipe']) ?></span>
                            <strong><?= e((string) $ff['label']) ?></strong>
                            <?php if (!empty($ff['wajib'])): ?>
                                <span class="text-xs text-red-600">*Wajib</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($ff['deskripsi'])): ?>
                            <p class="mt-1 text-xs text-[var(--color-muted-foreground)]"><?= e((string) $ff['deskripsi']) ?></p>
                        <?php endif; ?>
                        <?php if (!empty($ff['nilai'])): ?>
                            <div class="mt-1 text-xs text-[var(--color-muted-foreground)]"><?= nl2br(e((string) $ff['nilai'])) ?></div>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <!-- Rekap Respons & Konfirmasi Shodaqoh -->
    <?php if ($bisaLihatRespons && $rekapRespons !== null): ?>
        <section class="card space-y-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h3 class="font-heading text-base font-semibold">Rekap Respons & Shodaqoh Event</h3>
                    <p class="text-xs text-[var(--color-muted-foreground)]">
                        Shodaqoh event dicatat terpisah per event dan tidak otomatis masuk ke kas desa.
                    </p>
                </div>
                <a href="/event/besar/<?= e((string) $eventId) ?>/ekspor" class="btn-secondary shrink-0 text-xs">
                    Ekspor CSV
                </a>
            </div>

            <div class="grid gap-3 sm:grid-cols-4">
                <div class="rounded-lg border border-border p-3">
                    <p class="text-xs text-[var(--color-muted-foreground)]">Target / Sudah Respons</p>
                    <p class="mt-1 font-heading text-lg font-bold">
                        <?= e((string) $rekapRespons['sudah_respons']) ?> / <?= e((string) $rekapRespons['target_peserta']) ?>
                    </p>
                    <p class="text-xs text-[var(--color-muted-foreground)]">Belum respons: <?= e((string) $rekapRespons['belum_respons']) ?></p>
                </div>
                <div class="rounded-lg border border-border p-3">
                    <p class="text-xs text-[var(--color-muted-foreground)]">Hadir / Izin</p>
                    <p class="mt-1 font-heading text-lg font-bold">
                        <span class="text-emerald-700"><?= e((string) $rekapRespons['hadir']) ?></span> /
                        <span class="text-amber-700"><?= e((string) $rekapRespons['izin']) ?></span>
                    </p>
                </div>
                <div class="rounded-lg border border-border p-3">
                    <p class="text-xs text-[var(--color-muted-foreground)]">Shodaqoh Dikonfirmasi</p>
                    <p class="mt-1 font-heading text-lg font-bold text-emerald-700">
                        Rp <?= e(number_format($rekapRespons['nominal_dikonfirmasi'], 0, ',', '.')) ?>
                    </p>
                </div>
                <div class="rounded-lg border border-border p-3">
                    <p class="text-xs text-[var(--color-muted-foreground)]">Shodaqoh Belum Dikonfirmasi</p>
                    <p class="mt-1 font-heading text-lg font-bold text-amber-700">
                        Rp <?= e(number_format($rekapRespons['nominal_belum'], 0, ',', '.')) ?>
                    </p>
                </div>
            </div>

            <form method="get" action="/event/besar/<?= e((string) $eventId) ?>" class="grid gap-3 sm:grid-cols-4">
                <input name="q" type="text" class="input" placeholder="Cari muda-mudi / kelompok..." value="<?= e($filterResp['q'] ?? '') ?>">
                <select name="kehadiran" class="input">
                    <option value="">Semua kehadiran</option>
                    <option value="hadir" <?= ($filterResp['kehadiran'] ?? '') === 'hadir' ? 'selected' : '' ?>>Hadir</option>
                    <option value="izin" <?= ($filterResp['kehadiran'] ?? '') === 'izin' ? 'selected' : '' ?>>Izin</option>
                </select>
                <select name="status_konfirmasi" class="input">
                    <option value="">Semua status shodaqoh</option>
                    <option value="belum" <?= ($filterResp['status_konfirmasi'] ?? '') === 'belum' ? 'selected' : '' ?>>Belum dikonfirmasi</option>
                    <option value="dikonfirmasi" <?= ($filterResp['status_konfirmasi'] ?? '') === 'dikonfirmasi' ? 'selected' : '' ?>>Dikonfirmasi</option>
                    <option value="ditolak" <?= ($filterResp['status_konfirmasi'] ?? '') === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                </select>
                <div class="flex gap-2">
                    <button type="submit" class="btn-secondary">Filter</button>
                    <a href="/event/besar/<?= e((string) $eventId) ?>" class="btn-secondary">Reset</a>
                </div>
            </form>

            <?php if ($responses === []): ?>
                <div class="callout">
                    <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                    <span>Belum ada respons muda-mudi yang sesuai filter.</span>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[820px] text-left text-sm">
                        <thead class="bg-muted text-[var(--color-muted-foreground)]">
                            <tr>
                                <th scope="col" class="px-3 py-2 font-semibold">Muda-Mudi</th>
                                <th scope="col" class="px-3 py-2 font-semibold">Kehadiran</th>
                                <th scope="col" class="px-3 py-2 font-semibold">Shodaqoh</th>
                                <th scope="col" class="px-3 py-2 font-semibold">Status Shodaqoh</th>
                                <?php if ($bisaKonfirmasiShodaqoh): ?>
                                    <th scope="col" class="px-3 py-2 text-right font-semibold">Konfirmasi</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <?php foreach ($responses as $resp): ?>
                                <?php $rid = (int) $resp['id']; ?>
                                <tr>
                                    <td class="px-3 py-2">
                                        <div class="font-medium"><?= e((string) $resp['peserta_nama']) ?></div>
                                        <div class="text-xs text-[var(--color-muted-foreground)]"><?= e((string) $resp['kelompok_nama']) ?></div>
                                    </td>
                                    <td class="px-3 py-2">
                                        <?php if (($resp['kehadiran'] ?? '') === 'hadir'): ?>
                                            <span class="badge-success">Hadir</span>
                                        <?php else: ?>
                                            <span class="badge-warning">Izin</span>
                                            <div class="mt-0.5 text-xs text-[var(--color-muted-foreground)]"><?= e((string) ($resp['alasan_izin'] ?? '')) ?></div>
                                        <?php endif; ?>
                                        <?php
                                        $jawabanRow = json_decode((string) ($resp['jawaban_tambahan'] ?? '{}'), true);
                                        if (is_array($jawabanRow) && $jawabanRow !== []):
                                        ?>
                                            <div class="mt-1 space-y-0.5 text-xs text-[var(--color-muted-foreground)]">
                                                <?php foreach ($formFields as $ff): ?>
                                                    <?php
                                                    $fid = (string) $ff['id'];
                                                    if (!isset($jawabanRow[$fid]) || $jawabanRow[$fid] === '') {
                                                        continue;
                                                    }
                                                    ?>
                                                    <div>
                                                        <strong><?= e((string) $ff['label']) ?>:</strong>
                                                        <?php if (($ff['tipe'] ?? '') === 'file'): ?>
                                                            <a href="/event/besar/<?= e((string) $eventId) ?>/berkas/<?= e((string) $rid) ?>/<?= e($fid) ?>"
                                                               target="_blank" rel="noopener noreferrer" class="underline text-primary">Lihat Berkas</a>
                                                        <?php else: ?>
                                                            <?= e((string) $jawabanRow[$fid]) ?>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-3 py-2">
                                        <?php if (($resp['kehadiran'] ?? '') === 'hadir'): ?>
                                            <div class="font-medium">Rp <?= e(number_format((int) ($resp['nominal_shodaqoh'] ?? 0), 0, ',', '.')) ?></div>
                                            <div class="text-xs uppercase text-[var(--color-muted-foreground)]"><?= e((string) ($resp['metode_shodaqoh'] ?? '-')) ?></div>
                                            <?php
                                            $jwShodaqoh = json_decode((string) ($resp['jawaban_tambahan'] ?? '{}'), true);
                                            if (is_array($jwShodaqoh)):
                                                if (($resp['metode_shodaqoh'] ?? '') === 'tunai' && !empty($jwShodaqoh['_nama_penerima'])):
                                            ?>
                                                    <div class="text-xs text-[var(--color-muted-foreground)]">
                                                        Penerima: <?= e((string) $jwShodaqoh['_nama_penerima']) ?>
                                                    </div>
                                                <?php elseif (($resp['metode_shodaqoh'] ?? '') === 'qris' && !empty($jwShodaqoh['_bukti_transfer'])): ?>
                                                    <div class="text-xs">
                                                        <a href="/event/besar/<?= e((string) $eventId) ?>/berkas/<?= e((string) $rid) ?>/_bukti_transfer"
                                                           target="_blank" rel="noopener noreferrer" class="underline text-primary">Lihat Bukti TF</a>
                                                    </div>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-xs text-[var(--color-muted-foreground)]">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-3 py-2 text-xs">
                                        <?php if (($resp['kehadiran'] ?? '') !== 'hadir'): ?>
                                            <span class="text-[var(--color-muted-foreground)]">-</span>
                                        <?php else: ?>
                                            <?php
                                            $st = (string) ($resp['status_konfirmasi'] ?? 'belum');
                                            $badge = match ($st) {
                                                'dikonfirmasi' => 'badge-success',
                                                'ditolak' => 'badge-danger',
                                                default => 'badge-warning',
                                            };
                                            ?>
                                            <span class="<?= e($badge) ?> uppercase"><?= e($st) ?></span>
                                            <?php if (!empty($resp['dikonfirmasi_oleh_nama'])): ?>
                                                <div class="mt-0.5 text-[var(--color-muted-foreground)]">
                                                    oleh <?= e((string) $resp['dikonfirmasi_oleh_nama']) ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($bisaKonfirmasiShodaqoh): ?>
                                        <td class="px-3 py-2 text-right">
                                            <?php if (($resp['kehadiran'] ?? '') === 'hadir'): ?>
                                                <div class="inline-flex gap-1">
                                                    <form method="post" action="/event/besar/<?= e((string) $eventId) ?>/shodaqoh/<?= e((string) $rid) ?>/konfirmasi" class="inline"
                                                          onsubmit="return confirmSwalForm(event, 'Konfirmasi shodaqoh?', 'Shodaqoh dari <?= e((string) $resp['peserta_nama']) ?> akan ditandai dikonfirmasi.');">
                                                        <?= csrf_field() ?>
                                                        <button type="submit" class="btn-primary px-2.5 py-1 text-xs">Konfirmasi</button>
                                                    </form>
                                                    <form method="post" action="/event/besar/<?= e((string) $eventId) ?>/shodaqoh/<?= e((string) $rid) ?>/tolak" class="inline"
                                                          onsubmit="return confirmSwalForm(event, 'Tolak shodaqoh?', 'Shodaqoh dari <?= e((string) $resp['peserta_nama']) ?> akan ditandai ditolak.');">
                                                        <?= csrf_field() ?>
                                                        <button type="submit" class="btn-secondary px-2.5 py-1 text-xs text-red-600">Tolak</button>
                                                    </form>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-xs text-[var(--color-muted-foreground)]">-</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>

<script>
function confirmSwalForm(e, title, text) {
    if (!window.Swal) return true;
    e.preventDefault();
    const form = e.target;
    Swal.fire({
        icon: 'question',
        title: title,
        text: text,
        showCancelButton: true,
        confirmButtonText: 'Ya, lanjutkan',
        cancelButtonText: 'Batal'
    }).then((res) => {
        if (res.isConfirmed) {
            form.submit();
        }
    });
    return false;
}

(function () {
    const container = document.getElementById('fields-container');
    const btnAdd = document.getElementById('btn-tambah-field');
    if (!container || !btnAdd) return;

    let counter = container.querySelectorAll('.field-row').length;
    btnAdd.addEventListener('click', () => {
        const empty = document.getElementById('fields-empty');
        if (empty) empty.remove();
        const idx = counter++;
        const div = document.createElement('div');
        div.className = 'field-row grid gap-3 rounded-lg border border-border p-3 sm:grid-cols-12';
        div.innerHTML = `
            <div class="sm:col-span-2">
                <label class="label text-xs">Tipe</label>
                <select name="fields[${idx}][tipe]" class="input">
                    <option value="link">Tautan (Link)</option>
                    <option value="teks">Isian Teks</option>
                    <option value="pilihan">Pilihan</option>
                </select>
            </div>
            <div class="sm:col-span-4">
                <label class="label text-xs">Label</label>
                <input type="text" name="fields[${idx}][label]" required maxlength="150" class="input" placeholder="Label kolom">
            </div>
            <div class="sm:col-span-4">
                <label class="label text-xs">URL (Link) / Opsi per baris (Pilihan)</label>
                <textarea name="fields[${idx}][nilai]" rows="2" class="input" placeholder="https://... atau opsi per baris"></textarea>
            </div>
            <div class="flex flex-col justify-between sm:col-span-2">
                <label class="inline-flex items-center gap-1.5 text-xs">
                    <input type="checkbox" name="fields[${idx}][wajib]" value="1">
                    <span>Wajib</span>
                </label>
                <button type="button" class="btn-secondary text-xs text-red-600" onclick="this.closest('.field-row').remove()">Hapus</button>
            </div>
        `;
        container.appendChild(div);
    });
})();
</script>
