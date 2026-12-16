<?php

declare(strict_types=1);

/** @var string $currentPath */

$items = [
    ['label' => 'Beranda', 'route' => '/beranda', 'icon' => 'home'],
    ['label' => 'Event', 'route' => '/event', 'icon' => 'calendar'],
    ['label' => 'Izin', 'route' => '/izin', 'icon' => 'file-text'],
    ['label' => 'Tabungan', 'route' => '/tabungan', 'icon' => 'piggy-bank'],
    ['label' => 'Profil/QR', 'route' => '/profil', 'icon' => 'qr-code'],
];
?>
<nav class="fixed inset-x-0 bottom-0 z-30 border-t border-border bg-card pb-[env(safe-area-inset-bottom)] shadow-[0_-4px_20px_rgba(76,29,149,0.08)]" aria-label="Navigasi bawah">
    <div class="mx-auto flex max-w-xl items-stretch justify-between gap-1 px-2 py-1.5">
        <?php foreach ($items as $item): ?>
            <?php $active = $currentPath === $item['route']; ?>
            <a href="<?= e($item['route']) ?>" class="bottom-nav-link <?= $active ? 'bottom-nav-link-active' : '' ?>" <?= $active ? 'aria-current="page"' : '' ?>>
                <?= icon_svg($item['icon'], 'h-5 w-5') ?>
                <span><?= e((string) $item['label']) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</nav>
