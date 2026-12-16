<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Session;

final class Auth
{
    /** @var array<string, mixed>|null */
    private static ?array $principal = null;

    private static bool $loaded = false;

    /** @return array<string, mixed>|null */
    public static function principal(): ?array
    {
        if (self::$loaded) {
            return self::$principal;
        }

        self::$loaded = true;
        self::$principal = null;

        $key = (string) Config::get('auth.session_key', '_auth_principal');
        $stored = Session::get($key);

        if (!is_array($stored) || !isset($stored['type'], $stored['id'])) {
            return null;
        }

        $type = (string) $stored['type'];
        $id = (int) $stored['id'];

        if ($type === 'user') {
            $row = \App\Models\User::findById($id);
            if ($row === null || (int) $row['aktif'] !== 1 || !\App\Models\User::hasValidScope($row)) {
                Session::forget($key);
                return null;
            }
            self::$principal = self::fromUserRow($row);
            return self::$principal;
        }

        if ($type === 'peserta') {
            $row = \App\Models\Peserta::findById($id);
            if ($row === null || (int) $row['aktif'] !== 1) {
                Session::forget($key);
                return null;
            }
            self::$principal = self::fromPesertaRow($row);
            return self::$principal;
        }

        return null;
    }

    /** @param array<string, mixed> $row */
    public static function fromUserRow(array $row): array
    {
        return [
            'type' => 'user',
            'id' => (int) $row['id'],
            'nama' => (string) $row['nama'],
            'role' => (string) $row['role'],
            'desa_id' => (int) $row['desa_id'],
            'kelompok_id' => $row['kelompok_id'] !== null ? (int) $row['kelompok_id'] : null,
            'kelompok_nama' => $row['kelompok_nama'] ?? null,
            'desa_nama' => $row['desa_nama'] ?? null,
        ];
    }

    /** @param array<string, mixed> $row */
    public static function fromPesertaRow(array $row): array
    {
        return [
            'type' => 'peserta',
            'id' => (int) $row['id'],
            'nama' => (string) $row['nama'],
            'role' => 'peserta',
            'desa_id' => null,
            'kelompok_id' => (int) $row['kelompok_id'],
            'kelompok_nama' => $row['kelompok_nama'] ?? null,
            'desa_nama' => null,
        ];
    }

    public static function check(): bool
    {
        return self::principal() !== null;
    }

    public static function isUser(): bool
    {
        $p = self::principal();
        return $p !== null && $p['type'] === 'user';
    }

    public static function isPeserta(): bool
    {
        $p = self::principal();
        return $p !== null && $p['type'] === 'peserta';
    }

    public static function role(): ?string
    {
        $p = self::principal();
        return $p !== null ? (string) $p['role'] : null;
    }

    public static function homePath(): string
    {
        $p = self::principal();
        if ($p === null) {
            return '/login';
        }

        return $p['type'] === 'peserta' ? '/beranda' : '/dashboard';
    }

    /** @param array<string, mixed> $principal */
    public static function start(array $principal): void
    {
        $key = (string) Config::get('auth.session_key', '_auth_principal');
        Session::put($key, ['type' => $principal['type'], 'id' => (int) $principal['id']]);
        Session::regenerate();
        Csrf::regenerate();
        self::$principal = $principal;
        self::$loaded = true;
    }

    public static function logout(): void
    {
        $key = (string) Config::get('auth.session_key', '_auth_principal');
        $pendingKey = (string) Config::get('auth.pending_key', '_auth_pending');
        Session::forget($key);
        Session::forget($pendingKey);
        Session::regenerate();
        Session::clear();
        self::$principal = null;
        self::$loaded = true;
    }

    public static function resetCache(): void
    {
        self::$principal = null;
        self::$loaded = false;
    }
}
