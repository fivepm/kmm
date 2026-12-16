<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class FotoRequest
{
    private const SELECT = 'SELECT f.*, p.nama AS peserta_nama, p.kelompok_id, p.foto_path AS foto_lama,
            k.nama AS kelompok_nama, u.nama AS pemroses_nama
        FROM peserta_foto_request f
        JOIN peserta p ON p.id = f.peserta_id
        JOIN kelompok k ON k.id = p.kelompok_id
        LEFT JOIN users u ON u.id = f.diproses_oleh';

    /** @return array<string, mixed>|null */
    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(self::SELECT . ' WHERE f.id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public static function menungguPeserta(int $pesertaId): ?array
    {
        $stmt = Database::pdo()->prepare(
            self::SELECT . " WHERE f.peserta_id = ? AND f.status = 'menunggu' ORDER BY f.id DESC LIMIT 1"
        );
        $stmt->execute([$pesertaId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param array<int, int>|null $kelompokIds null = semua kelompok
     * @return array<int, array<string, mixed>>
     */
    public static function daftarMenunggu(?array $kelompokIds): array
    {
        $sql = self::SELECT . " WHERE f.status = 'menunggu'";
        $params = [];

        if ($kelompokIds !== null) {
            if ($kelompokIds === []) {
                return [];
            }
            $placeholders = implode(', ', array_fill(0, count($kelompokIds), '?'));
            $sql .= ' AND p.kelompok_id IN (' . $placeholders . ')';
            $params = $kelompokIds;
        }

        $stmt = Database::pdo()->prepare($sql . ' ORDER BY f.created_at ASC, f.id ASC');
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public static function riwayatPeserta(int $pesertaId): array
    {
        $stmt = Database::pdo()->prepare(
            self::SELECT . ' WHERE f.peserta_id = ? ORDER BY f.id DESC LIMIT 20'
        );
        $stmt->execute([$pesertaId]);

        return $stmt->fetchAll();
    }

    public static function buat(int $pesertaId, string $fotoBaruPath): int
    {
        $now = date('Y-m-d H:i:s');
        $stmt = Database::pdo()->prepare(
            "INSERT INTO peserta_foto_request
                (peserta_id, foto_baru_path, status, diproses_oleh, diproses_at, alasan_penolakan, created_at, updated_at)
             VALUES (?, ?, 'menunggu', NULL, NULL, NULL, ?, ?)"
        );
        $stmt->execute([$pesertaId, $fotoBaruPath, $now, $now]);

        return (int) Database::pdo()->lastInsertId();
    }

    public static function setujui(int $id, int $pesertaId, int $oleh, string $fotoBaruPath): void
    {
        $now = date('Y-m-d H:i:s');
        $stmt = Database::pdo()->prepare(
            "UPDATE peserta_foto_request
             SET status = 'disetujui', diproses_oleh = ?, diproses_at = ?, updated_at = ?
             WHERE id = ?"
        );
        $stmt->execute([$oleh, $now, $now, $id]);

        Peserta::ubahFoto($pesertaId, $fotoBaruPath);
    }

    public static function tolak(int $id, int $oleh, string $alasan): void
    {
        $now = date('Y-m-d H:i:s');
        $stmt = Database::pdo()->prepare(
            "UPDATE peserta_foto_request
             SET status = 'ditolak', diproses_oleh = ?, diproses_at = ?, alasan_penolakan = ?, updated_at = ?
             WHERE id = ?"
        );
        $stmt->execute([$oleh, $now, $alasan, $now, $id]);
    }
}
