<?php

declare(strict_types=1);

/** @var string $content */
/** @var array<string, mixed>|null $principal */
/** @var array<string, mixed> $settings */
/** @var array<int, array{type: string, message: string}> $flashes */
/** @var string $pageTitle */
$pageTitle = $pageTitle ?? 'Beranda';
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="<?= e($csrfToken ?? '') ?>">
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
<body class="bg-background text-foreground" data-layout="bottom-nav">
    <a href="#main-content" class="skip-link">Lewati ke konten utama</a>
    <div class="sticky top-0 z-20 overflow-hidden border-b border-border bg-surface">
        <header class="relative mx-auto flex min-h-[68px] max-w-xl items-center gap-3 px-4 py-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-surface-hover text-base font-bold text-foreground ring-1 ring-border-accent" aria-hidden="true">
                <?php if (!empty($settings['logo_path'])): ?>
                    <img src="/logo?v=<?= e(substr(sha1((string) $settings['logo_path']), 0, 8)) ?>" alt="" class="h-full w-full object-contain p-1">
                <?php else: ?>
                    <?= e($initial) ?>
                <?php endif; ?>
            </span>
            <div class="min-w-0 flex-1">
                <p class="truncate text-xs text-muted-foreground"><?= e($appName) ?></p>
                <h1 class="truncate font-heading text-lg font-bold text-foreground"><?= e($pageTitle) ?></h1>
            </div>
            <button type="button" class="btn-ghost min-h-touch min-w-touch px-2" data-theme-toggle aria-label="Ganti tema terang atau gelap" aria-pressed="false" title="Ganti tema terang/gelap">
                <span class="dark:hidden"><?= icon_svg('moon') ?></span>
                <span class="hidden dark:inline"><?= icon_svg('sun') ?></span>
            </button>
        </header>
    </div>

    <div class="mx-auto min-h-[calc(100vh-68px)] max-w-xl pb-28">
        <main id="main-content" class="p-4">
            <?= $content ?>
        </main>
    </div>

    <?php require dirname(__DIR__) . '/partials/bottom_nav.php'; ?>
    <?php require dirname(__DIR__) . '/partials/flash.php'; ?>
    <script src="<?= e(asset('vendor/sweetalert2/sweetalert2.min.js')) ?>"></script>
    <script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
