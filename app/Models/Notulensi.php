<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Notulensi
{
    /**
     * @param array<string, string> $filters
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public static function paginate(int $desaId, array $filters, int $page = 1, int $perPage = 15): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $where = ['n.desa_id = ?'];
        $params = [$desaId];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(n.judul LIKE ? OR n.tempat LIKE ? OR n.agenda LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if (($filters['dari'] ?? '') !== '') {
            $where[] = 'n.tanggal >= ?';
            $params[] = $filters['dari'];
        }
        if (($filters['sampai'] ?? '') !== '') {
            $where[] = 'n.tanggal <= ?';
            $params[] = $filters['sampai'];
        }

        $whereSql = implode(' AND ', $where);
        $countStmt = Database::pdo()->prepare("SELECT COUNT(*) FROM notulensi n WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $stmt = Database::pdo()->prepare(
            "SELECT n.*, u.nama AS created_by_nama,
                    (SELECT COUNT(*) FROM notulensi_lampiran nl WHERE nl.notulensi_id = n.id) AS jumlah_lampiran,
                    (SELECT COUNT(*) FROM notulensi_hadir nh WHERE nh.notulensi_id = n.id AND nh.status = 'hadir') AS jumlah_hadir
             FROM notulensi n
             LEFT JOIN users u ON u.id = n.created_by
             WHERE {$whereSql}
             ORDER BY n.tanggal DESC, n.id DESC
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
     * @return array<string, mixed>|null
     */
    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT n.*, u.nama AS created_by_nama, d.nama AS desa_nama
             FROM notulensi n
             JOIN desa d ON d.id = n.desa_id
             LEFT JOIN users u ON u.id = n.created_by
             WHERE n.id = ?
             LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function create(array $data): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO notulensi
                (desa_id, judul, tanggal, tempat, peserta_rapat, agenda, hasil, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $data['desa_id'],
            (string) $data['judul'],
            (string) $data['tanggal'],
            $data['tempat'] ?? null,
            $data['peserta_rapat'] ?? null,
            $data['agenda'] ?? null,
            $data['hasil'] ?? null,
            (int) $data['created_by'],
            (string) $data['now'],
            (string) $data['now'],
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function update(int $id, array $data): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE notulensi
             SET judul = ?, tanggal = ?, tempat = ?, peserta_rapat = ?, agenda = ?, hasil = ?, updated_at = ?
             WHERE id = ?'
        );
        $stmt->execute([
            (string) $data['judul'],
            (string) $data['tanggal'],
            $data['tempat'] ?? null,
            $data['peserta_rapat'] ?? null,
            $data['agenda'] ?? null,
            $data['hasil'] ?? null,
            (string) $data['now'],
            $id,
        ]);
    }

    public static function delete(int $id): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM notulensi WHERE id = ?');
        $stmt->execute([$id]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function daftarHadir(int $notulensiId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM notulensi_hadir WHERE notulensi_id = ? ORDER BY urutan ASC, id ASC'
        );
        $stmt->execute([$notulensiId]);
        return $stmt->fetchAll();
    }

    /**
     * @param list<array{nama: string, jabatan: ?string, status: string, keterangan: ?string}> $rows
     */
    public static function gantiDaftarHadir(int $notulensiId, array $rows): void
    {
        $del = Database::pdo()->prepare('DELETE FROM notulensi_hadir WHERE notulensi_id = ?');
        $del->execute([$notulensiId]);

        if ($rows === []) {
            return;
        }

        $ins = Database::pdo()->prepare(
            'INSERT INTO notulensi_hadir (notulensi_id, nama, jabatan, status, keterangan, urutan)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $urutan = 1;
        foreach ($rows as $row) {
            $ins->execute([
                $notulensiId,
                $row['nama'],
                $row['jabatan'],
                $row['status'],
                $row['keterangan'],
                $urutan++,
            ]);
        }
    }

    /**
     * Mengambil nama Ketua KMM Desa aktif untuk blok tanda tangan PDF.
     */
    public static function namaKetuaDesa(int $desaId): ?string
    {
        $stmt = Database::pdo()->prepare(
            "SELECT nama FROM users WHERE desa_id = ? AND role = 'ketua_desa' AND aktif = 1 ORDER BY id ASC LIMIT 1"
        );
        $stmt->execute([$desaId]);
        $nama = $stmt->fetchColumn();
        return $nama !== false ? (string) $nama : null;
    }
}
