<?php

declare(strict_types=1);

use App\Core\Config;
use App\Models\TabunganPengajuan;
use App\Services\Access;
use App\Services\Menu;

/** @var array<string, mixed>|null $principal */
/** @var array<string, mixed> $settings */
/** @var string $currentPath */

$role = (string) ($principal['role'] ?? '');
$visibleMenu = Menu::forRole($role);
$modules = Config::get('modules', []);
$tabunganMenungguBadge = ($role === 'bendahara_desa' || $role === 'ketua_desa')
    ? TabunganPengajuan::countMenunggu((int) ($principal['desa_id'] ?? 1))
    : 0;

$isActive = static function (string $route) use ($currentPath): bool {
    return $currentPath === $route;
};

$itemContainsActive = static function (array $item) use (&$itemContainsActive, $isActive): bool {
    if (isset($item['route']) && $isActive((string) $item['route'])) {
        return true;
    }
    foreach ($item['children'] ?? [] as $child) {
        if (is_array($child) && $itemContainsActive($child)) {
            return true;
        }
    }
    return false;
};

$appName = (string) ($settings['nama_web'] ?? 'KMM');
$initial = mb_strtoupper(mb_substr($appName, 0, 1));
$roleLabel = Access::roleLabel($role);
$kelompokLabel = $principal['kelompok_nama'] ?? null;
$desaLabel = $principal['desa_nama'] ?? null;
?>
<aside id="app-sidebar" class="fixed inset-y-0 left-0 z-40 flex w-72 -translate-x-full transform flex-col border-r border-border bg-card transition-transform duration-300 ease-out-expo lg:translate-x-0" aria-label="Navigasi utama">
    <div class="brand-surface relative overflow-hidden border-b border-white/10">
        <div class="relative flex min-h-[76px] items-center gap-3 px-4 py-3">
            <?php if (!empty($settings['logo_path'])): ?>
                <span class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-white/15 ring-1 ring-white/25">
                    <img src="/logo?v=<?= e(substr(sha1((string) $settings['logo_path']), 0, 8)) ?>" alt="Logo <?= e($appName) ?>" class="h-full w-full object-contain p-1">
                </span>
            <?php else: ?>
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-white/15 font-heading text-lg font-bold text-white ring-1 ring-white/25" aria-hidden="true"><?= e($initial) ?></span>
            <?php endif; ?>
            <div class="min-w-0">
                <p class="truncate font-heading text-base font-bold leading-tight text-white"><?= e($appName) ?></p>
                <p class="truncate text-xs text-white/70">Sistem Manajemen KMM</p>
            </div>
            <button type="button" class="btn-ghost ml-auto min-h-touch min-w-touch px-2 text-white hover:bg-white/15 lg:hidden" data-sidebar-toggle aria-label="Tutup menu" aria-expanded="true">
                <?= icon_svg('x') ?>
            </button>
        </div>
    </div>

    <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4" aria-label="Menu aplikasi">
        <p class="sidebar-section-label">Menu utama</p>
        <?php foreach ($visibleMenu as $item): ?>
            <?php $active = $itemContainsActive($item); ?>
            <?php if (!isset($item['children'])): ?>
                <a href="<?= e((string) $item['route']) ?>" class="sidebar-link <?= $active ? 'sidebar-link-active' : '' ?>" <?= $active ? 'aria-current="page"' : '' ?>>
                    <?= icon_svg((string) ($item['icon'] ?? 'file-text')) ?>
                    <span><?= e((string) $item['label']) ?></span>
                </a>
            <?php else: ?>
                <?php $panelId = 'menu-' . preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $item['label'])); ?>
                <div>
                    <button type="button" class="sidebar-link w-full <?= $active ? 'bg-muted text-foreground' : '' ?>" data-accordion-toggle aria-expanded="<?= $active ? 'true' : 'false' ?>" aria-controls="<?= e($panelId) ?>">
                        <?= icon_svg((string) ($item['icon'] ?? 'file-text')) ?>
                        <span class="flex-1 text-left"><?= e((string) $item['label']) ?></span>
                        <span data-chevron class="<?= $active ? 'rotate-180' : '' ?> transition-transform duration-200">
                            <?= icon_svg('chevron-down', 'h-4 w-4') ?>
                        </span>
                    </button>
                    <div id="<?= e($panelId) ?>" class="<?= $active ? '' : 'hidden' ?> mt-1 space-y-0.5 border-l border-border pl-4 ml-5">
                        <?php foreach ($item['children'] as $child): ?>
                            <?php if (isset($child['children'])): ?>
                                <?php $childActive = $itemContainsActive($child); ?>
                                <?php $childPanelId = $panelId . '-' . preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $child['label'])); ?>
                                <div>
                                    <button type="button" class="sidebar-sublink w-full <?= $childActive ? 'text-foreground' : '' ?>" data-accordion-toggle aria-expanded="<?= $childActive ? 'true' : 'false' ?>" aria-controls="<?= e($childPanelId) ?>">
                                        <span class="flex-1 text-left"><?= e((string) $child['label']) ?></span>
                                        <span data-chevron class="<?= $childActive ? 'rotate-180' : '' ?> transition-transform duration-200">
                                            <?= icon_svg('chevron-down', 'h-4 w-4') ?>
                                        </span>
                                    </button>
                                    <div id="<?= e($childPanelId) ?>" class="<?= $childActive ? '' : 'hidden' ?> mt-0.5 space-y-0.5 pl-3">
                                        <?php foreach ($child['children'] as $grandchild): ?>
                                            <?php $grandActive = $isActive((string) $grandchild['route']); ?>
                                            <a href="<?= e((string) $grandchild['route']) ?>" class="sidebar-sublink <?= $grandActive ? 'sidebar-sublink-active' : '' ?>" <?= $grandActive ? 'aria-current="page"' : '' ?>>
                                                <?= e((string) $grandchild['label']) ?>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php else: ?>
                                <?php
                                $childActive = $isActive((string) $child['route']);
                                $childModule = $modules[(string) $child['route']] ?? [];
                                ?>
                                <a href="<?= e((string) $child['route']) ?>" class="sidebar-sublink gap-2 <?= $childActive ? 'sidebar-sublink-active' : '' ?>" <?= $childActive ? 'aria-current="page"' : '' ?>>
                                    <?php if (!empty($childModule['icon'])): ?>
                                        <?= icon_svg((string) $childModule['icon'], 'h-4 w-4 shrink-0') ?>
                                    <?php endif; ?>
                                    <span class="flex-1"><?= e((string) $child['label']) ?></span>
                                    <?php if ((string) $child['route'] === '/tabungan' && $tabunganMenungguBadge > 0): ?>
                                        <span class="rounded-full bg-amber-500/20 px-2 py-0.5 text-[11px] font-semibold text-amber-700 dark:text-amber-300" title="<?= $tabunganMenungguBadge ?> pengajuan tabungan menunggu">
                                            <?= $tabunganMenungguBadge ?>
                                        </span>
                                    <?php endif; ?>
                                </a>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>

    <?php $accountActive = $currentPath === '/profil'; ?>
    <div class="border-t border-border p-3">
        <div id="sidebar-account-menu" class="<?= $accountActive ? '' : 'hidden' ?> mb-2 space-y-1">
            <a href="/profil" class="sidebar-sublink gap-2 <?= $accountActive ? 'sidebar-sublink-active' : '' ?>" <?= $accountActive ? 'aria-current="page"' : '' ?>>
                <?= icon_svg('user', 'h-4 w-4 shrink-0') ?>
                <span>Profil</span>
            </a>
            <form method="post" action="/auth/logout" data-confirm-logout>
                <?= csrf_field() ?>
                <button type="submit" class="sidebar-sublink w-full gap-2 text-destructive hover:bg-destructive-soft hover:text-destructive">
                    <?= icon_svg('logout', 'h-4 w-4 shrink-0') ?>
                    <span>Keluar</span>
                </button>
            </form>
        </div>
        <button type="button" class="flex min-h-touch w-full cursor-pointer items-center gap-3 rounded-xl bg-muted px-3 py-2.5 text-left transition-colors duration-200 hover:bg-muted/80" data-accordion-toggle aria-expanded="<?= $accountActive ? 'true' : 'false' ?>" aria-controls="sidebar-account-menu">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary font-heading text-xs font-bold text-[var(--color-on-primary)]" aria-hidden="true"><?= e(inisial((string) ($principal['nama'] ?? ''))) ?></span>
            <span class="min-w-0 flex-1">
                <span class="block truncate text-sm font-semibold text-foreground"><?= e((string) ($principal['nama'] ?? '')) ?></span>
                <span class="block truncate text-xs text-[var(--color-muted-foreground)]"><?= e($roleLabel) ?></span>
                <?php if ($kelompokLabel): ?>
                    <span class="block truncate text-xs text-[var(--color-muted-foreground)]"><?= e((string) $kelompokLabel) ?></span>
                <?php elseif ($desaLabel): ?>
                    <span class="block truncate text-xs text-[var(--color-muted-foreground)]"><?= e((string) $desaLabel) ?></span>
                <?php endif; ?>
            </span>
            <span data-chevron class="<?= $accountActive ? 'rotate-180' : '' ?> shrink-0 text-[var(--color-muted-foreground)] transition-transform duration-200">
                <?= icon_svg('chevron-down', 'h-4 w-4 rotate-180') ?>
            </span>
        </button>
    </div>
</aside>
<div class="fixed inset-0 z-30 hidden bg-black/40 lg:hidden" data-sidebar-overlay aria-hidden="true"></div>
