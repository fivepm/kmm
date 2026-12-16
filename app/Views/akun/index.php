<?php

declare(strict_types=1);

use App\Services\Access;

/** @var array<int, array<string, mixed>> $rows */
/** @var array<string, mixed> $filter */
/** @var array<string, string> $roleOpsi */
?>
<div class="space-y-6">
    <section class="card">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-4">
                <span class="icon-tile"><?= icon_svg('user-cog') ?></span>
                <div>
                    <p class="eyebrow">Data master</p>
                    <h2 class="mt-0.5 font-heading text-xl font-bold">Akun Pengurus &amp; Pembina</h2>
                    <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                        Akun non-peserta masuk dengan QR lalu membuat PIN sendiri saat login pertama.
                    </p>
                </div>
            </div>
            <a href="/akun/tambah" class="btn-primary shrink-0">
                <?= icon_svg('user-cog', 'h-4 w-4') ?>
                Tambah Akun
            </a>
        </div>
    </section>

    <form method="get" action="/akun" class="card">
        <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_240px]">
            <div>
                <label for="q" class="label">Cari nama</label>
                <input id="q" name="q" type="search" class="input" value="<?= e((string) ($filter['q'] ?? '')) ?>" placeholder="Nama pengguna">
            </div>
            <div>
                <label for="role" class="label">Peran</label>
                <select id="role" name="role" class="input">
                    <option value="">Semua peran</option>
                    <?php foreach ($roleOpsi as $nilai => $label): ?>
                        <option value="<?= e($nilai) ?>" <?= (string) ($filter['role'] ?? '') === $nilai ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="mt-4 flex flex-wrap justify-end gap-2">
            <a href="/akun" class="btn-ghost">Reset</a>
            <button type="submit" class="btn-secondary">Terapkan Filter</button>
        </div>
    </form>

    <section class="card overflow-hidden p-0" aria-labelledby="daftar-akun-title">
        <div class="border-b border-border p-4">
            <h3 id="daftar-akun-title" class="font-heading text-base font-semibold">Daftar akun</h3>
        </div>

        <?php if ($rows === []): ?>
            <div class="p-6">
                <div class="callout">
                    <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
                    <span>Tidak ada akun yang cocok dengan filter ini.</span>
                </div>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[820px] text-left text-sm">
                    <thead class="bg-muted text-[var(--color-muted-foreground)]">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-semibold">Nama</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Peran</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Kelompok</th>
                            <th scope="col" class="px-4 py-3 font-semibold">PIN</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Status</th>
                            <th scope="col" class="px-4 py-3 text-right font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <?php foreach ($rows as $row): ?>
                            <?php $aktif = (int) ($row['aktif'] ?? 0) === 1; ?>
                            <tr>
                                <td class="px-4 py-3">
                                    <a href="/akun/<?= e((string) $row['id']) ?>/ubah" class="font-semibold text-primary hover:underline"><?= e((string) $row['nama']) ?></a>
                                </td>
                                <td class="px-4 py-3"><?= e(Access::roleLabel((string) $row['role'])) ?></td>
                                <td class="px-4 py-3"><?= e((string) ($row['kelompok_nama'] ?? '-')) ?></td>
                                <td class="px-4 py-3">
                                    <?php if (($row['pin_hash'] ?? null) === null || (string) $row['pin_hash'] === ''): ?>
                                        <span class="badge text-[var(--color-muted-foreground)]">Belum dibuat</span>
                                    <?php else: ?>
                                        <span class="badge text-primary">Sudah dibuat</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="badge <?= $aktif ? 'text-primary' : '' ?>">
                                        <span class="status-dot mr-1.5 <?= $aktif ? '' : 'bg-[var(--color-muted-foreground)]' ?>"></span>
                                        <?= $aktif ? 'Aktif' : 'Nonaktif' ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap items-center justify-end gap-2">
                                        <a href="/akun/<?= e((string) $row['id']) ?>/ubah" class="btn-secondary min-h-touch px-3 py-1.5 text-sm">Ubah</a>

                                        <form method="post" action="/akun/<?= e((string) $row['id']) ?>/reset-pin"
                                              data-confirm="1"
                                              data-confirm-title="Reset PIN?"
                                              data-confirm-text="PIN akun ini akan dikosongkan. Pengguna wajib membuat PIN baru saat login berikutnya dengan QR."
                                              data-confirm-button="Ya, reset PIN">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn-ghost min-h-touch px-3 py-1.5 text-sm">Reset PIN</button>
                                        </form>

                                        <form method="post" action="/akun/<?= e((string) $row['id']) ?>/qr"
                                              data-confirm="1"
                                              data-confirm-title="Buat QR baru?"
                                              data-confirm-text="QR lama langsung tidak berlaku. QR baru hanya ditampilkan sekali setelah dibuat."
                                              data-confirm-button="Ya, buat QR baru">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn-ghost min-h-touch px-3 py-1.5 text-sm">QR Baru</button>
                                        </form>

                                        <form method="post" action="/akun/<?= e((string) $row['id']) ?>/aktif"
                                              data-confirm="1"
                                              data-confirm-title="<?= $aktif ? 'Nonaktifkan akun?' : 'Aktifkan akun?' ?>"
                                              data-confirm-text="<?= $aktif ? 'Akun tidak bisa login sampai diaktifkan kembali.' : 'Akun akan bisa login kembali dengan QR dan PIN.' ?>"
                                              data-confirm-button="<?= $aktif ? 'Ya, nonaktifkan' : 'Ya, aktifkan' ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="aktif" value="<?= $aktif ? '0' : '1' ?>">
                                            <button type="submit" class="<?= $aktif ? 'btn-danger' : 'btn-secondary' ?> min-h-touch px-3 py-1.5 text-sm">
                                                <?= $aktif ? 'Nonaktifkan' : 'Aktifkan' ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
