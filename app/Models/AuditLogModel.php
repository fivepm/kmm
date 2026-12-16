<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class AuditLogModel
{
    /**
     * @param array<string, string> $filters
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public static function paginate(array $filters, int $page = 1, int $perPage = 25): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $where = ['1=1'];
        $params = [];

        if (($filters['modul'] ?? '') !== '') {
            $where[] = 'al.modul = ?';
            $params[] = $filters['modul'];
        }
        if (($filters['aksi'] ?? '') !== '') {
            $where[] = 'al.aksi LIKE ?';
            $params[] = '%' . $filters['aksi'] . '%';
        }
        if (($filters['pelaku'] ?? '') !== '') {
            $where[] = "(u.nama LIKE ? OR p.nama LIKE ? OR al.actor_type = ?)";
            $like = '%' . $filters['pelaku'] . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $filters['pelaku'];
        }
        if (($filters['dari'] ?? '') !== '') {
            $where[] = 'al.created_at >= ?';
            $params[] = $filters['dari'] . ' 00:00:00';
        }
        if (($filters['sampai'] ?? '') !== '') {
            $where[] = 'al.created_at <= ?';
            $params[] = $filters['sampai'] . ' 23:59:59';
        }

        $whereSql = implode(' AND ', $where);
        $fromSql = "FROM audit_logs al
                    LEFT JOIN users u ON al.actor_type = 'user' AND u.id = al.actor_id
                    LEFT JOIN peserta p ON al.actor_type = 'peserta' AND p.id = al.actor_id";

        $countStmt = Database::pdo()->prepare("SELECT COUNT(*) {$fromSql} WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $stmt = Database::pdo()->prepare(
            "SELECT al.*,
                    COALESCE(u.nama, p.nama, 'Sistem') AS actor_nama,
                    u.role AS actor_role
             {$fromSql}
             WHERE {$whereSql}
             ORDER BY al.created_at DESC, al.id DESC
             LIMIT {$perPage} OFFSET {$offset}"
        );
        $stmt->execute($params);

        return [
            'items' => $stmt->fetchAll(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * Daftar modul unik untuk dropdown filter.
     *
     * @return list<string>
     */
    public static function daftarModul(): array
    {
        $stmt = Database::pdo()->query('SELECT DISTINCT modul FROM audit_logs ORDER BY modul ASC');
        return array_map(static fn ($v): string => (string) $v, $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }
}
