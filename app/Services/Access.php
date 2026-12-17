<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;

final class Access
{
    public static function permission(string $role, string $resource): string
    {
        $matrix = Config::get('permissions.matrix', []);
        $code = $matrix[$role][$resource] ?? '-';

        return is_string($code) ? $code : '-';
    }

    public static function can(string $role, string $resource, string $action): bool
    {
        $code = self::permission($role, $resource);
        if ($code === '-' || $code === '') {
            return false;
        }

        $action = strtoupper(substr($action, 0, 1));
        $parts = explode(' ', $code);
        $letters = str_split($parts[0] ?? '');

        return in_array($action, $letters, true);
    }

    /** @param array<string, mixed>|null $principal */
    public static function canPrincipal(?array $principal, string $resource, string $action): bool
    {
        if ($principal === null) {
            return false;
        }

        $role = (string) ($principal['role'] ?? '');

        return $role !== '' && self::can($role, $resource, $action);
    }

    public static function isOwnOnly(string $role, string $resource): bool
    {
        return str_contains(strtolower(self::permission($role, $resource)), 'own');
    }

    public static function isPembinaRole(string $role): bool
    {
        return in_array($role, ['pembina_desa', 'pembina_kelompok'], true);
    }

    public static function roleLabel(string $role): string
    {
        return match ($role) {
            'pembina_desa' => 'Pembina Desa',
            'pembina_kelompok' => 'Pembina Kelompok',
            'ketua_desa' => 'Ketua KMM Desa',
            'sekretaris_desa' => 'Sekretaris KMM Desa',
            'bendahara_desa' => 'Bendahara KMM Desa',
            'divisi_administrasi' => 'Divisi Administrasi KMM Desa',
            'divisi_presensi' => 'Divisi Presensi',
            'ketua_kelompok' => 'Ketua KMM Kelompok',
            'peserta' => 'Muda-Mudi',
            default => $role,
        };
    }
}
