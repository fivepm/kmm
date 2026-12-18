<?php

declare(strict_types=1);

use App\Services\Access;

/** @var string $content */
/** @var array<string, mixed>|null $principal */
/** @var array<string, mixed> $settings */
/** @var array<int, array{type: string, message: string}> $flashes */
/** @var string $pageTitle */
$pageTitle = $pageTitle ?? 'Dashboard';
$appName = (string) ($settings['nama_web'] ?? 'KMM');
$role = (string) ($principal['role'] ?? '');
$roleLabel = Access::roleLabel($role);
$userName = (string) ($principal['nama'] ?? '');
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
    <meta name="pin-reverify-required" content="<?= \App\Services\Auth::needsPinReverification() ? '1' : '0' ?>">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#F5F7FB">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/png" href="<?= e($iconHref) ?>">
    <link rel="apple-touch-icon" href="<?= e($iconHref) ?>">
    <title><?= e($pageTitle) ?> — <?= e($appName) ?></title>
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('kmm-theme');
                var isDark = saved ? saved === 'dark' : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.classList.toggle('dark', isDark);
                var meta = document.querySelector('meta[name="theme-color"]');
                if (meta) meta.setAttribute('content', isDark ? '#0C1B33' : '#F5F7FB');
            } catch (e) {}
        })();
    </script>
    <link rel="stylesheet" href="<?= e(asset('vendor/sweetalert2/sweetalert2.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="bg-background text-foreground" data-layout="sidebar">
    <a href="#main-content" class="skip-link">Lewati ke konten utama</a>
    <?php require dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <div class="min-h-screen lg:pl-72">
        <header class="sticky top-0 z-20 border-b border-border bg-card">
            <div class="mx-auto flex min-h-[68px] max-w-7xl items-center gap-3 px-4 py-2.5 md:px-6 lg:px-8">
                <button type="button" class="btn-ghost min-h-touch min-w-touch px-2 lg:hidden" data-sidebar-toggle aria-label="Buka menu" aria-expanded="false">
                    <?= icon_svg('menu') ?>
                </button>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-xs font-medium text-muted-foreground"><?= e($roleLabel) ?></p>
                    <h1 class="truncate font-heading text-lg font-bold md:text-xl"><?= e($pageTitle) ?></h1>
                </div>
                <button type="button" class="btn-ghost min-h-touch min-w-touch px-2" data-theme-toggle aria-label="Ganti tema terang atau gelap" aria-pressed="false" title="Ganti tema terang/gelap">
                    <span class="dark:hidden"><?= icon_svg('moon') ?></span>
                    <span class="hidden dark:inline"><?= icon_svg('sun') ?></span>
                </button>
                <a href="/profil" class="hidden min-h-touch items-center gap-2 rounded-full border border-border bg-background py-1 pl-1 pr-3 text-sm font-semibold transition-colors duration-200 hover:border-accent sm:flex" title="Buka profil">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-accent font-heading text-xs font-bold text-on-accent" aria-hidden="true"><?= e(inisial($userName)) ?></span>
                    <span class="max-w-[10rem] truncate"><?= e($userName) ?></span>
                </a>
            </div>
        </header>

        <main id="main-content" class="mx-auto w-full max-w-7xl p-4 md:p-6 lg:p-8">
            <?= $content ?>
        </main>
    </div>

    <?php require dirname(__DIR__) . '/partials/flash.php'; ?>
    <script src="<?= e(asset('vendor/sweetalert2/sweetalert2.min.js')) ?>"></script>
    <script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
