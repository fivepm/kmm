<?php

declare(strict_types=1);

/** @var array<int, array<string, mixed>> $rows */
/** @var bool $bisaProses */

$tanggal = static function (mixed $nilai): string {
    if ($nilai === null || (string) $nilai === '') {
        return '-';
    }
    $ts = strtotime((string) $nilai);

    return $ts !== false ? date('d-m-Y H:i', $ts) : (string) $nilai;
};
?>
<div class="space-y-6">
    <section class="card">
        <div class="flex items-start gap-4">
            <span class="icon-tile"><?= icon_svg('camera') ?></span>
            <div class="min-w-0 flex-1">
                <p class="eyebrow">Foto muda-mudi</p>
                <h2 class="mt-0.5 font-heading text-xl font-bold">Permohonan Ganti Foto</h2>
                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                    Setujui atau tolak permohonan muda-mudi. Foto lama tetap berlaku sampai permohonan disetujui. Setiap keputusan tercatat di log aktivitas.
                </p>
            </div>
        </div>
    </section>

    <?php if ($rows === []): ?>
        <section class="card">
            <div class="callout">
                <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                <span>Tidak ada permohonan foto yang menunggu persetujuan.</span>
            </div>
        </section>
    <?php else: ?>
        <section class="space-y-4" aria-label="Daftar permohonan foto">
            <?php foreach ($rows as $row): ?>
                <article class="card">
                    <div class="flex flex-col gap-5 lg:flex-row lg:items-start">
                        <div class="flex gap-3">
                            <figure class="text-center">
                                <img src="/muda-mudi/<?= e((string) $row['peserta_id']) ?>/foto" alt="Foto lama <?= e((string) $row['peserta_nama']) ?>"
                                     class="h-40 w-[120px] rounded-xl border border-border object-cover" width="120" height="160">
                                <figcaption class="mt-1 text-xs text-[var(--color-muted-foreground)]">Foto lama</figcaption>
                            </figure>
                            <figure class="text-center">
                                <img src="/foto/<?= e((string) $row['id']) ?>/berkas" alt="Foto baru <?= e((string) $row['peserta_nama']) ?>"
                                     class="h-40 w-[120px] rounded-xl border-2 border-primary object-cover" width="120" height="160">
                                <figcaption class="mt-1 text-xs text-primary">Foto baru</figcaption>
                            </figure>
                        </div>

                        <div class="min-w-0 flex-1">
                            <h3 class="font-heading text-lg font-bold"><?= e((string) $row['peserta_nama']) ?></h3>
                            <p class="text-sm text-[var(--color-muted-foreground)]"><?= e((string) $row['kelompok_nama']) ?></p>
                            <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Diajukan <?= e($tanggal($row['created_at'] ?? null)) ?></p>

                            <?php if ($bisaProses): ?>
                                <div class="mt-4 flex flex-wrap gap-2">
                                    <form method="post" action="/foto/<?= e((string) $row['id']) ?>/setujui"
                                          data-confirm="1"
                                          data-confirm-title="Setujui pergantian foto?"
                                          data-confirm-text="Foto baru akan langsung dipakai dan foto lama dihapus dari penyimpanan."
                                          data-confirm-button="Ya, setujui">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn-primary"><?= icon_svg('check', 'h-4 w-4') ?>Setujui</button>
                                    </form>
                                </div>

                                <form method="post" action="/foto/<?= e((string) $row['id']) ?>/tolak"
                                      class="mt-4 space-y-2 border-t border-border pt-4"
                                      data-confirm="1"
                                      data-confirm-title="Tolak permohonan foto?"
                                      data-confirm-text="Alasan penolakan akan disimpan dan foto baru dihapus."
                                      data-confirm-button="Ya, tolak">
                                    <?= csrf_field() ?>
                                    <label for="alasan-<?= e((string) $row['id']) ?>" class="label">Alasan penolakan</label>
                                    <input id="alasan-<?= e((string) $row['id']) ?>" name="alasan" type="text" class="input" maxlength="255" required
                                           placeholder="Contoh: foto buram atau wajah tidak terlihat jelas">
                                    <button type="submit" class="btn-danger"><?= icon_svg('x', 'h-4 w-4') ?>Tolak Permohonan</button>
                                </form>
                            <?php else: ?>
                                <div class="callout mt-4">
                                    <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                                    <span>Hanya Ketua KMM Desa atau Divisi Administrasi yang dapat menyetujui atau menolak permohonan ini.</span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
</div>
