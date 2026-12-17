<?php

declare(strict_types=1);

/** @var string $content */
/** @var array<string, mixed> $settings */
/** @var array<int, array{type: string, message: string}> $flashes */
/** @var string $pageTitle */
$pageTitle = $pageTitle ?? 'Masuk';
$appName = (string) ($settings['nama_web'] ?? 'KMM');
$initial = mb_strtoupper(mb_substr($appName, 0, 1));
$iconHref = !empty($settings['logo_path'])
    ? '/logo?v=' . substr(sha1((string) $settings['logo_path']), 0, 8)
    : asset('icons/icon-192.png');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e($csrfToken ?? '') ?>">
    <meta name="theme-color" content="#7C3AED">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/png" href="<?= e($iconHref) ?>">
    <link rel="apple-touch-icon" href="<?= e($iconHref) ?>">
    <title><?= e($pageTitle) ?> — <?= e($appName) ?></title>
    <script>
        (function () {
            try {
                if (localStorage.getItem('kmm-theme') === 'dark') {
                    document.documentElement.classList.add('dark');
                }
            } catch (e) {}
        })();
    </script>
    <link rel="stylesheet" href="<?= e(asset('vendor/sweetalert2/sweetalert2.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="bg-background text-foreground" data-layout="auth">
    <div class="grid min-h-screen lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)]">
        <section class="brand-surface relative hidden overflow-hidden p-10 lg:flex lg:flex-col lg:justify-between xl:p-14" aria-label="Tentang aplikasi">
            <div class="brand-pattern pointer-events-none absolute inset-0 opacity-50" aria-hidden="true"></div>
            <div class="pointer-events-none absolute -right-24 top-1/4 h-72 w-72 rounded-full bg-white/10 blur-3xl" aria-hidden="true"></div>

            <div class="relative flex items-center gap-3">
                <?php if (!empty($settings['logo_path'])): ?>
                    <span class="flex h-12 w-12 items-center justify-center overflow-hidden rounded-2xl bg-white/15 ring-1 ring-white/25">
                        <img src="/logo?v=<?= e(substr(sha1((string) $settings['logo_path']), 0, 8)) ?>" alt="Logo <?= e($appName) ?>" class="h-full w-full object-contain p-1">
                    </span>
                <?php else: ?>
                    <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-white/15 font-heading text-xl font-bold text-white ring-1 ring-white/25" aria-hidden="true"><?= e($initial) ?></span>
                <?php endif; ?>
                <div>
                    <p class="font-heading text-lg font-bold text-white"><?= e($appName) ?></p>
                    <p class="text-sm text-white/70">Sistem Manajemen KMM</p>
                </div>
            </div>

            <div class="relative max-w-lg">
                <p class="eyebrow text-amber-200">Aplikasi Manajemen KMM Desa &amp; Kelompok</p>
                <h2 class="mt-3 font-heading text-3xl font-bold leading-tight text-white xl:text-4xl">Satu pintu untuk data peserta, jadwal pengajian, dan kas KMM.</h2>
                <p class="mt-4 text-base leading-relaxed text-white/75">
                    Masuk cukup dengan memindai QR pribadi. Pengurus dan pembina melanjutkan dengan PIN 6 digit yang aman.
                </p>

                <ul class="mt-8 space-y-4">
                    <li class="flex items-start gap-3">
                        <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white/15 text-white ring-1 ring-white/20"><?= icon_svg('qr-code', 'h-4 w-4') ?></span>
                        <span>
                            <span class="block text-sm font-semibold text-white">Login QR pribadi</span>
                            <span class="block text-sm text-white/70">Setiap peserta memiliki QR unik yang tersimpan dalam bentuk hash.</span>
                        </span>
                    </li>
                    <li class="flex items-start gap-3">
                        <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white/15 text-white ring-1 ring-white/20"><?= icon_svg('shield-check', 'h-4 w-4') ?></span>
                        <span>
                            <span class="block text-sm font-semibold text-white">Hak akses berlapis</span>
                            <span class="block text-sm text-white/70">Setiap peran hanya melihat data sesuai cakupan desa atau kelompoknya.</span>
                        </span>
                    </li>
                    <li class="flex items-start gap-3">
                        <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white/15 text-white ring-1 ring-white/20"><?= icon_svg('lock', 'h-4 w-4') ?></span>
                        <span>
                            <span class="block text-sm font-semibold text-white">Sesi terlindungi</span>
                            <span class="block text-sm text-white/70">PIN di-hash, percobaan dibatasi, dan setiap perubahan tercatat di log aktivitas.</span>
                        </span>
                    </li>
                </ul>
            </div>

            <p class="relative text-xs text-white/55">&copy; <?= e((string) current_year()) ?> <?= e($appName) ?>. Data peserta bersifat pribadi dan tidak dibagikan.</p>
        </section>

        <main class="flex min-h-screen flex-col px-4 py-6 sm:px-8">
            <div class="flex items-center gap-3 lg:hidden">
                <?php if (!empty($settings['logo_path'])): ?>
                    <span class="flex h-12 w-12 items-center justify-center overflow-hidden rounded-2xl border border-border bg-card">
                        <img src="/logo?v=<?= e(substr(sha1((string) $settings['logo_path']), 0, 8)) ?>" alt="Logo <?= e($appName) ?>" class="h-full w-full object-contain p-1">
                    </span>
                <?php else: ?>
                    <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-primary font-heading text-xl font-bold text-[var(--color-on-primary)]" aria-hidden="true"><?= e($initial) ?></span>
                <?php endif; ?>
                <div class="min-w-0">
                    <p class="truncate font-heading text-lg font-bold"><?= e($appName) ?></p>
                    <p class="truncate text-sm text-[var(--color-muted-foreground)]">Sistem Manajemen KMM</p>
                </div>
            </div>

            <div class="flex flex-1 items-center justify-center py-8">
                <div class="w-full max-w-md">
                    <?= $content ?>
                </div>
            </div>

            <div class="flex items-center justify-between gap-3">
                <button type="button" class="btn-ghost px-3" data-theme-toggle aria-label="Ganti mode terang atau gelap">
                    <span class="dark:hidden"><?= icon_svg('moon') ?></span>
                    <span class="hidden dark:inline"><?= icon_svg('sun') ?></span>
                    <span class="text-sm">Mode terang/gelap</span>
                </button>
                <span class="text-xs text-[var(--color-muted-foreground)]">Fase 1 · Fondasi</span>
            </div>
        </main>
    </div>

    <?php require dirname(__DIR__) . '/partials/flash.php'; ?>
    <script src="<?= e(asset('vendor/sweetalert2/sweetalert2.min.js')) ?>"></script>
    <script src="<?= e(asset('js/app.js')) ?>"></script>
    <script src="<?= e(asset('vendor/html5-qrcode/html5-qrcode.min.js')) ?>"></script>
    <script src="<?= e(asset('js/login.js')) ?>"></script>
</body>
</html>
