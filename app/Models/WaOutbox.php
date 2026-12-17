<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use PDOException;

final class WaOutbox
{
    /** @return array<string, mixed>|null */
    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM wa_outbox WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Memasukkan pesan ke wa_outbox. Mengembalikan ID baru, atau null jika
     * melanggar kunci unik kejadian (duplikat ditangani dengan tenang).
     *
     * @param array<string, mixed> $data
     */
    public static function insert(array $data): ?int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO wa_outbox
                (jenis, penerima_tipe, penerima_id, tujuan, pesan, entitas, entitas_id, status, percobaan, jadwal_kirim, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        try {
            $stmt->execute([
                $data['jenis'],
                $data['penerima_tipe'],
                $data['penerima_id'],
                $data['tujuan'],
                $data['pesan'],
                $data['entitas'],
                $data['entitas_id'],
                $data['status'] ?? 'antri',
                $data['percobaan'] ?? 0,
                $data['jadwal_kirim'],
                $data['created_at'],
                $data['updated_at'] ?? $data['created_at'],
            ]);
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                return null;
            }
            throw $e;
        }

        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * Memulihkan baris yang macet di status 'diproses' terlalu lama kembali ke 'antri'.
     */
    public static function recoverStuck(int $stuckMinutes, string $nowStr): int
    {
        $cutoff = date('Y-m-d H:i:s', strtotime($nowStr) - ($stuckMinutes * 60));
        $stmt = Database::pdo()->prepare(
            "UPDATE wa_outbox
             SET status = 'antri', updated_at = ?
             WHERE status = 'diproses' AND COALESCE(updated_at, created_at) <= ?"
        );
        $stmt->execute([$nowStr, $cutoff]);

        return $stmt->rowCount();
    }

    /**
     * Mengklaim batch kecil pesan berstatus 'antri' secara atomik menjadi 'diproses'.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function claimBatch(int $limit, string $nowStr): array
    {
        $limit = max(1, min(50, $limit));

        return Database::transaction(function () use ($limit, $nowStr): array {
            $pdo = Database::pdo();
            $select = $pdo->prepare(
                "SELECT * FROM wa_outbox
                 WHERE status = 'antri' AND jadwal_kirim <= ?
                 ORDER BY jadwal_kirim ASC, id ASC
                 LIMIT {$limit}
                 FOR UPDATE"
            );
            $select->execute([$nowStr]);
            $rows = $select->fetchAll();

            if ($rows === []) {
                return [];
            }

            $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $update = $pdo->prepare(
                "UPDATE wa_outbox
                 SET status = 'diproses', updated_at = ?
                 WHERE id IN ({$placeholders})"
            );
            $update->execute(array_merge([$nowStr], $ids));

            return $rows;
        });
    }

    public static function markSent(int $id, ?string $providerMessageId, string $nowStr): void
    {
        $stmt = Database::pdo()->prepare(
            "UPDATE wa_outbox
             SET status = 'terkirim',
                 terkirim_at = ?,
                 provider_message_id = ?,
                 error = NULL,
                 updated_at = ?
             WHERE id = ?"
        );
        $stmt->execute([$nowStr, $providerMessageId, $nowStr, $id]);
    }

    public static function markRetry(
        int $id,
        int $percobaanBaru,
        string $jadwalKirim,
        string $error,
        string $nowStr
    ): void {
        $stmt = Database::pdo()->prepare(
            "UPDATE wa_outbox
             SET status = 'antri',
                 percobaan = ?,
                 jadwal_kirim = ?,
                 error = ?,
                 updated_at = ?
             WHERE id = ?"
        );
        $stmt->execute([$percobaanBaru, $jadwalKirim, mb_substr($error, 0, 255), $nowStr, $id]);
    }

    public static function markFailed(int $id, int $percobaanBaru, string $error, string $nowStr): void
    {
        $stmt = Database::pdo()->prepare(
            "UPDATE wa_outbox
             SET status = 'gagal',
                 percobaan = ?,
                 error = ?,
                 updated_at = ?
             WHERE id = ?"
        );
        $stmt->execute([$percobaanBaru, mb_substr($error, 0, 255), $nowStr, $id]);
    }

    public static function releaseToQueue(int $id, ?string $error, string $nowStr): void
    {
        $stmt = Database::pdo()->prepare(
            "UPDATE wa_outbox
             SET status = 'antri',
                 error = ?,
                 updated_at = ?
             WHERE id = ?"
        );
        $stmt->execute([
            $error !== null ? mb_substr($error, 0, 255) : null,
            $nowStr,
            $id,
        ]);
    }

    public static function requeueFailed(int $id, string $nowStr): bool
    {
        $stmt = Database::pdo()->prepare(
            "UPDATE wa_outbox
             SET status = 'antri',
                 percobaan = 0,
                 jadwal_kirim = ?,
                 error = NULL,
                 updated_at = ?
             WHERE id = ? AND status = 'gagal'"
        );
        $stmt->execute([$nowStr, $nowStr, $id]);

        return $stmt->rowCount() > 0;
    }

    /**
     * @param array<string, mixed> $filter
     * @return array{rows: array<int, array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public static function paginate(array $filter = [], int $page = 1, int $perPage = 20): array
    {
        $where = ['1=1'];
        $params = [];

        $status = trim((string) ($filter['status'] ?? ''));
        if (in_array($status, ['antri', 'diproses', 'terkirim', 'gagal', 'dibatalkan'], true)) {
            $where[] = 'w.status = ?';
            $params[] = $status;
        }

        $dari = trim((string) ($filter['tanggal_dari'] ?? ''));
        if ($dari !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari) === 1) {
            $where[] = 'w.created_at >= ?';
            $params[] = $dari . ' 00:00:00';
        }

        $sampai = trim((string) ($filter['tanggal_sampai'] ?? ''));
        if ($sampai !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai) === 1) {
            $where[] = 'w.created_at <= ?';
            $params[] = $sampai . ' 23:59:59';
        }

        $whereSql = implode(' AND ', $where);
        $pdo = Database::pdo();

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM wa_outbox w WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $perPage = max(1, min(100, $perPage));
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT w.*,
                       CASE
                           WHEN w.penerima_tipe IN ('peserta', 'ayah', 'ibu') THEN p.nama
                           WHEN w.penerima_tipe = 'user' THEN u.nama
                           ELSE NULL
                       END AS penerima_nama
                FROM wa_outbox w
                LEFT JOIN peserta p ON w.penerima_tipe IN ('peserta', 'ayah', 'ibu') AND p.id = w.penerima_id
                LEFT JOIN users u ON w.penerima_tipe = 'user' AND u.id = w.penerima_id
                WHERE {$whereSql}
                ORDER BY w.created_at DESC, w.id DESC
                LIMIT {$perPage} OFFSET {$offset}";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return [
            'rows' => $stmt->fetchAll(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }
}
