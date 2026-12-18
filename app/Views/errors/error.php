<?php

declare(strict_types=1);

/** @var int $status */
/** @var string $title */
/** @var string $message */
/** @var string $appName */
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#F5F7FB">
    <title><?= e($status) ?> — <?= e($title) ?></title>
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
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="flex min-h-screen items-center justify-center bg-background p-4 text-foreground">
    <main class="w-full max-w-lg overflow-hidden rounded-2xl border border-border bg-card">
        <div class="border-b border-border bg-surface-hover px-6 py-8 text-center">
            <div class="relative">
                <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-accent-soft text-accent ring-1 ring-border-accent">
                    <?= icon_svg('info', 'h-7 w-7') ?>
                </span>
                <p class="mt-4 font-heading text-5xl font-bold text-foreground"><?= e((string) $status) ?></p>
                <h1 class="mt-2 font-heading text-xl font-bold text-foreground"><?= e($title) ?></h1>
            </div>
        </div>
        <div class="p-6 text-center">
            <p class="text-base text-[var(--color-muted-foreground)]"><?= e($message) ?></p>
            <a href="/" class="btn-primary mt-6">
                <?= icon_svg('home') ?>
                Kembali ke Aplikasi
            </a>
            <p class="mt-5 text-xs text-[var(--color-muted-foreground)]"><?= e($appName) ?></p>
        </div>
    </main>
</body>
</html>
