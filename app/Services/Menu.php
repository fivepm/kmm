<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;

final class Menu
{
    /**
     * Menu yang boleh dilihat role tersebut, mengikuti matriks akses.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forRole(string $role): array
    {
        return self::filter(Config::get('menu', []), $role);
    }

    /**
     * Daftar tautan daun (tanpa submenu) yang dapat diakses role.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array{label: string, route: string}>
     */
    public static function leafLinks(array $items): array
    {
        $result = [];

        foreach ($items as $item) {
            if (isset($item['children']) && is_array($item['children'])) {
                foreach (self::leafLinks($item['children']) as $leaf) {
                    $result[] = $leaf;
                }
                continue;
            }

            $route = $item['route'] ?? null;
            if (is_string($route) && $route !== '') {
                $result[] = [
                    'label' => (string) ($item['label'] ?? $route),
                    'route' => $route,
                ];
            }
        }

        return $result;
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    private static function filter(array $items, string $role): array
    {
        $result = [];

        foreach ($items as $item) {
            $resource = $item['resource'] ?? null;
            $ability = $item['ability'] ?? 'R';

            if ($resource !== null && !Access::can($role, (string) $resource, (string) $ability)) {
                continue;
            }

            if (isset($item['children']) && is_array($item['children'])) {
                $children = self::filter($item['children'], $role);
                if ($children === []) {
                    continue;
                }
                $item['children'] = $children;
            }

            $result[] = $item;
        }

        return $result;
    }
}
