<?php

declare(strict_types=1);

/** @var string $mode */
/** @var array<string, mixed> $row */
/** @var array<string, string> $errors */
/** @var string|null $pesanGalat */
/** @var array<string, string> $roleOpsi */
/** @var array<int, array{id: int, nama: string}> $kelompokOpsi */
$isEdit = $mode === 'edit';
$action = $isEdit ? '/akun/' . (int) $row['id'] : '/akun';
$role = (string) ($row['role'] ?? '');
$aktif = (int) ($row['aktif'] ?? 1) === 1;
$roleKelompok = ['pembina_kelompok', 'ketua_kelompok'];
$butuhKelompok = in_array($role, $roleKelompok, true) || isset($errors['kelompok_id']);
?>
<div class="mx-auto max-w-2xl space-y-6">
    <section class="card">
        <div class="flex items-start gap-4">
            <span class="icon-tile"><?= icon_svg('user-cog') ?></span>
            <div class="min-w-0 flex-1">
                <p class="eyebrow">Data master</p>
                <h2 class="mt-0.5 font-heading text-xl font-bold"><?= $isEdit ? 'Ubah Akun' : 'Tambah Akun' ?></h2>
                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">
                    <?= $isEdit
                        ? 'Peran menentukan hak akses. Anda tidak dapat mengubah peran akun sendiri.'
                        : 'Setelah akun dibuat, serahkan QR kepada pengguna. Pengguna membuat PIN sendiri saat login pertama.' ?>
                </p>
            </div>
        </div>
    </section>

    <?php if (!empty($pesanGalat)): ?>
        <div class="callout-danger" role="alert">
            <?= icon_svg('info', 'mt-0.5 h-5 w-5 shrink-0') ?>
            <span><?= e((string) $pesanGalat) ?></span>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e($action) ?>" class="card space-y-5" novalidate data-akun-form>
        <?= csrf_field() ?>

        <div>
            <label for="nama" class="label">Nama lengkap</label>
            <input id="nama" name="nama" type="text" class="input" maxlength="100" required value="<?= e((string) ($row['nama'] ?? '')) ?>">
            <?php if (isset($errors['nama'])): ?>
                <p class="mt-1 text-sm text-destructive"><?= e($errors['nama']) ?></p>
            <?php endif; ?>
        </div>

        <div>
            <label for="role" class="label">Peran</label>
            <select id="role" name="role" class="input" required data-akun-role>
                <option value="">Pilih peran</option>
                <?php foreach ($roleOpsi as $nilai => $label): ?>
                    <option value="<?= e($nilai) ?>" <?= $role === $nilai ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (isset($errors['role'])): ?>
                <p class="mt-1 text-sm text-destructive"><?= e($errors['role']) ?></p>
            <?php endif; ?>
        </div>

        <div data-akun-kelompok class="<?= $butuhKelompok ? '' : 'hidden' ?>">
            <label for="kelompok_id" class="label">Kelompok</label>
            <select id="kelompok_id" name="kelompok_id" class="input">
                <option value="">Pilih kelompok</option>
                <?php foreach ($kelompokOpsi as $opsi): ?>
                    <option value="<?= e((string) $opsi['id']) ?>" <?= (string) ($row['kelompok_id'] ?? '') === (string) $opsi['id'] ? 'selected' : '' ?>>
                        <?= e($opsi['nama']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Wajib untuk Pembina Kelompok dan Ketua KMM Kelompok.</p>
            <?php if (isset($errors['kelompok_id'])): ?>
                <p class="mt-1 text-sm text-destructive"><?= e($errors['kelompok_id']) ?></p>
            <?php endif; ?>
        </div>

        <?php if ($isEdit): ?>
            <div>
                <label for="aktif" class="label">Status</label>
                <select id="aktif" name="aktif" class="input">
                    <option value="1" <?= $aktif ? 'selected' : '' ?>>Aktif</option>
                    <option value="0" <?= $aktif ? '' : 'selected' ?>>Nonaktif</option>
                </select>
                <p class="mt-1 text-sm text-[var(--color-muted-foreground)]">Minimal satu Ketua KMM Desa harus tetap aktif.</p>
            </div>
        <?php endif; ?>

        <?php if ($isEdit): ?>
            <div class="callout">
                <?= icon_svg('key-round', 'mt-0.5 h-5 w-5 shrink-0') ?>
                <span>Gunakan tombol <span class="font-semibold">Reset PIN</span> di daftar akun bila pengguna lupa PIN. PIN tidak pernah ditampilkan di halaman ini.</span>
            </div>
        <?php endif; ?>

        <div class="flex flex-col-reverse gap-3 pt-1 sm:flex-row sm:justify-end">
            <a href="/akun" class="btn-secondary justify-center">Batal</a>
            <button type="submit" class="btn-primary justify-center">
                <?= icon_svg('check', 'h-4 w-4') ?>
                <?= $isEdit ? 'Simpan Perubahan' : 'Buat Akun &amp; QR' ?>
            </button>
        </div>
    </form>
</div>

<script>
    (function () {
        var role = document.querySelector('[data-akun-role]');
        var kelompok = document.querySelector('[data-akun-kelompok]');
        if (!role || !kelompok) {
            return;
        }
        var butuh = ['pembina_kelompok', 'ketua_kelompok'];
        function perbarui() {
            var perlu = butuh.indexOf(role.value) !== -1;
            kelompok.classList.toggle('hidden', !perlu);
            var select = kelompok.querySelector('select');
            if (select) {
                select.required = perlu;
            }
        }
        role.addEventListener('change', perbarui);
        perbarui();
    })();
</script>
