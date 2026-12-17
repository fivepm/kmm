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
<body class="bg-background text-foreground" data-layout="bottom-nav">
    <div class="brand-surface sticky top-0 z-20 overflow-hidden shadow-sm">
        <div class="brand-pattern pointer-events-none absolute inset-0 opacity-50" aria-hidden="true"></div>
        <header class="relative mx-auto flex min-h-[68px] max-w-xl items-center gap-3 px-4 py-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-white/15 text-base font-bold text-white ring-1 ring-white/25" aria-hidden="true">
                <?php if (!empty($settings['logo_path'])): ?>
                    <img src="/logo?v=<?= e(substr(sha1((string) $settings['logo_path']), 0, 8)) ?>" alt="" class="h-full w-full object-contain p-1">
                <?php else: ?>
                    <?= e($initial) ?>
                <?php endif; ?>
            </span>
            <div class="min-w-0 flex-1">
                <p class="truncate text-xs text-white/70"><?= e($appName) ?></p>
                <h1 class="truncate font-heading text-lg font-bold text-white"><?= e($pageTitle) ?></h1>
            </div>
            <button type="button" class="btn-ghost min-h-touch min-w-touch px-2 text-white hover:bg-white/15" data-theme-toggle aria-label="Ganti mode terang atau gelap" title="Ganti mode terang/gelap">
                <span class="dark:hidden"><?= icon_svg('moon') ?></span>
                <span class="hidden dark:inline"><?= icon_svg('sun') ?></span>
            </button>
        </header>
    </div>

    <div class="mx-auto min-h-[calc(100vh-68px)] max-w-xl pb-28">
        <main class="p-4">
            <?= $content ?>
        </main>
    </div>

    <?php require dirname(__DIR__) . '/partials/bottom_nav.php'; ?>
    <?php require dirname(__DIR__) . '/partials/flash.php'; ?>
    <script src="<?= e(asset('vendor/sweetalert2/sweetalert2.min.js')) ?>"></script>
    <script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
