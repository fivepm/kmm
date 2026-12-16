<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\Scope;

final class Event
{
    /**
     * @param array<string, mixed> $filter
     * @return array<int, array<string, mixed>>
     */
    public static function semuaRutin(Scope $scope, array $filter = []): array
    {
        $where = ["e.jenis = 'rutin'"];
        $params = [];

        if ($scope->isKelompokScoped()) {
            $kid = $scope->kelompokId();
            if ($kid === null) {
                return [];
            }
            $where[] = "(e.target = 'semua' OR EXISTS (SELECT 1 FROM event_kelompok ek WHERE ek.event_id = e.id AND ek.kelompok_id = ?))";
            $params[] = $kid;
        }

        $status = trim((string) ($filter['status'] ?? ''));
        if (in_array($status, ['draft', 'terbuka', 'ditutup'], true)) {
            $where[] = 'e.status = ?';
            $params[] = $status;
        }

        $q = trim((string) ($filter['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(e.judul LIKE ? OR e.lokasi LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
        }

        $sql = "SELECT e.*,
                s.id AS sesi_id,
                s.alpa_diproses_at,
                u.nama AS created_by_nama,
                (SELECT GROUP_CONCAT(k.nama ORDER BY k.nama SEPARATOR ', ')
                 FROM event_kelompok ek
                 INNER JOIN kelompok k ON k.id = ek.kelompok_id
                 WHERE ek.event_id = e.id) AS kelompok_nama_list
            FROM events e
            LEFT JOIN event_sesi s ON s.event_id = e.id AND s.urutan = 1
            LEFT JOIN users u ON u.id = e.created_by
            WHERE " . implode(' AND ', $where) . '
            ORDER BY e.mulai_at DESC, e.id DESC';

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function findRutinById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT e.*,
                    s.id AS sesi_id,
                    s.alpa_diproses_at,
                    u.nama AS created_by_nama
             FROM events e
             LEFT JOIN event_sesi s ON s.event_id = e.id AND s.urutan = 1
             LEFT JOIN users u ON u.id = e.created_by
             WHERE e.id = ? AND e.jenis = 'rutin'
             LIMIT 1"
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        $row['kelompok_ids'] = self::kelompokIds($id);

        return $row;
    }

    /** @return array<int, int> */
    public static function kelompokIds(int $eventId): array
    {
        $stmt = Database::pdo()->prepare('SELECT kelompok_id FROM event_kelompok WHERE event_id = ? ORDER BY kelompok_id ASC');
        $stmt->execute([$eventId]);

        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** @return array<int, array{id: int, nama: string}> */
    public static function kelompokList(int $eventId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT k.id, k.nama
             FROM event_kelompok ek
             INNER JOIN kelompok k ON k.id = ek.kelompok_id
             WHERE ek.event_id = ?
             ORDER BY k.nama ASC'
        );
        $stmt->execute([$eventId]);

        return array_map(
            static fn (array $r): array => ['id' => (int) $r['id'], 'nama' => (string) $r['nama']],
            $stmt->fetchAll()
        );
    }

    /** @param array<string, mixed> $event */
    public static function bolehDiaksesScope(array $event, Scope $scope): bool
    {
        if ($scope->isDesa()) {
            return true;
        }

        if (!$scope->isKelompokScoped()) {
            return false;
        }

        if (($event['target'] ?? '') === 'semua') {
            return true;
        }

        $kid = $scope->kelompokId();
        if ($kid === null) {
            return false;
        }

        $ids = isset($event['kelompok_ids']) && is_array($event['kelompok_ids'])
            ? array_map('intval', $event['kelompok_ids'])
            : self::kelompokIds((int) $event['id']);

        return in_array($kid, $ids, true);
    }

    public static function isTargetKelompok(int $eventId, string $target, int $kelompokId): bool
    {
        if ($target === 'semua') {
            return true;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT 1 FROM event_kelompok WHERE event_id = ? AND kelompok_id = ? LIMIT 1'
        );
        $stmt->execute([$eventId, $kelompokId]);

        return $stmt->fetchColumn() !== false;
    }

    public static function sudahAdaPresensiAtauIzin(int $eventId): bool
    {
        $stmt = Database::pdo()->prepare(
            'SELECT (
                EXISTS (SELECT 1 FROM presensi WHERE event_id = ?)
                OR EXISTS (SELECT 1 FROM izin WHERE event_id = ?)
            )'
        );
        $stmt->execute([$eventId, $eventId]);

        return (int) $stmt->fetchColumn() === 1;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<int, int> $kelompokIds
     */
    public static function buatRutin(array $data, array $kelompokIds): int
    {
        $now = date('Y-m-d H:i:s');
        $pdo = Database::pdo();

        $stmt = $pdo->prepare(
            "INSERT INTO events
                (desa_id, jenis, judul, deskripsi, mulai_at, selesai_at, lokasi, target, status,
                 deadline_form, nominal_shodaqoh_min, created_by, created_at, updated_at)
             VALUES (?, 'rutin', ?, ?, ?, ?, ?, ?, ?, NULL, NULL, ?, ?, ?)"
        );
        $stmt->execute([
            (int) $data['desa_id'],
            (string) $data['judul'],
            $data['deskripsi'] !== '' ? (string) $data['deskripsi'] : null,
            (string) $data['mulai_at'],
            (string) $data['selesai_at'],
            $data['lokasi'] !== '' ? (string) $data['lokasi'] : null,
            (string) $data['target'],
            (string) ($data['status'] ?? 'draft'),
            (int) $data['created_by'],
            $now,
            $now,
        ]);

        $eventId = (int) $pdo->lastInsertId();

        $sesiStmt = $pdo->prepare(
            "INSERT INTO event_sesi (event_id, urutan, nama, mulai_at, selesai_at, alpa_diproses_at, created_at, updated_at)
             VALUES (?, 1, 'Sesi 1', ?, ?, NULL, ?, ?)"
        );
        $sesiStmt->execute([
            $eventId,
            (string) $data['mulai_at'],
            (string) $data['selesai_at'],
            $now,
            $now,
        ]);

        self::syncKelompok($eventId, (string) $data['target'], $kelompokIds);

        return $eventId;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<int, int> $kelompokIds
     */
    public static function ubahRutin(int $id, array $data, array $kelompokIds): void
    {
        $now = date('Y-m-d H:i:s');
        $pdo = Database::pdo();

        $stmt = $pdo->prepare(
            'UPDATE events
             SET judul = ?, deskripsi = ?, mulai_at = ?, selesai_at = ?, lokasi = ?, target = ?, updated_at = ?
             WHERE id = ?'
        );
        $stmt->execute([
            (string) $data['judul'],
            $data['deskripsi'] !== '' ? (string) $data['deskripsi'] : null,
            (string) $data['mulai_at'],
            (string) $data['selesai_at'],
            $data['lokasi'] !== '' ? (string) $data['lokasi'] : null,
            (string) $data['target'],
            $now,
            $id,
        ]);

        $sesiStmt = $pdo->prepare(
            'UPDATE event_sesi SET mulai_at = ?, selesai_at = ?, updated_at = ? WHERE event_id = ? AND urutan = 1'
        );
        $sesiStmt->execute([
            (string) $data['mulai_at'],
            (string) $data['selesai_at'],
            $now,
            $id,
        ]);

        self::syncKelompok($id, (string) $data['target'], $kelompokIds);
    }

    public static function ubahStatus(int $id, string $status): void
    {
        $stmt = Database::pdo()->prepare('UPDATE events SET status = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$status, date('Y-m-d H:i:s'), $id]);
    }

    /** @return array<int, array<string, mixed>> */
    public static function mendatangUntukPeserta(int $kelompokId, int $pesertaId, int $limit = 5): array
    {
        $now = date('Y-m-d H:i:s');
        $stmt = Database::pdo()->prepare(
            "SELECT e.*,
                    s.id AS sesi_id,
                    p.status AS presensi_status,
                    i.status AS izin_status
             FROM events e
             LEFT JOIN event_sesi s ON s.event_id = e.id AND s.urutan = 1
             LEFT JOIN presensi p ON p.sesi_id = s.id AND p.peserta_id = ?
             LEFT JOIN izin i ON i.event_id = e.id AND i.peserta_id = ?
             WHERE e.jenis = 'rutin'
               AND e.status = 'terbuka'
               AND e.selesai_at >= ?
               AND (e.target = 'semua' OR EXISTS (
                   SELECT 1 FROM event_kelompok ek WHERE ek.event_id = e.id AND ek.kelompok_id = ?
               ))
             ORDER BY e.mulai_at ASC
             LIMIT ?"
        );
        $stmt->bindValue(1, $pesertaId, \PDO::PARAM_INT);
        $stmt->bindValue(2, $pesertaId, \PDO::PARAM_INT);
        $stmt->bindValue(3, $now);
        $stmt->bindValue(4, $kelompokId, \PDO::PARAM_INT);
        $stmt->bindValue(5, $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /** @return array<int, array<string, mixed>> */
    public static function daftarUntukPeserta(int $kelompokId, int $pesertaId): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT e.*,
                    s.id AS sesi_id,
                    p.status AS presensi_status,
                    p.waktu AS presensi_waktu,
                    i.id AS izin_id,
                    i.status AS izin_status,
                    i.alasan AS izin_alasan,
                    i.alasan_penolakan AS izin_alasan_penolakan
             FROM events e
             LEFT JOIN event_sesi s ON s.event_id = e.id AND s.urutan = 1
             LEFT JOIN presensi p ON p.sesi_id = s.id AND p.peserta_id = ?
             LEFT JOIN izin i ON i.event_id = e.id AND i.peserta_id = ?
             WHERE e.jenis = 'rutin'
               AND e.status IN ('terbuka', 'ditutup')
               AND (e.target = 'semua' OR EXISTS (
                   SELECT 1 FROM event_kelompok ek WHERE ek.event_id = e.id AND ek.kelompok_id = ?
               ))
             ORDER BY e.mulai_at DESC, e.id DESC"
        );
        $stmt->execute([$pesertaId, $pesertaId, $kelompokId]);

        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $filter
     * @return array<int, array<string, mixed>>
     */
    public static function semuaBesar(Scope $scope, array $filter = []): array
    {
        $where = ["e.jenis = 'besar'"];
        $params = [];

        if ($scope->isKelompokScoped()) {
            $kid = $scope->kelompokId();
            if ($kid === null) {
                return [];
            }
            $where[] = "(e.target = 'semua' OR EXISTS (SELECT 1 FROM event_kelompok ek WHERE ek.event_id = e.id AND ek.kelompok_id = ?))";
            $params[] = $kid;
        }

        $status = trim((string) ($filter['status'] ?? ''));
        if (in_array($status, ['draft', 'terbuka', 'ditutup'], true)) {
            $where[] = 'e.status = ?';
            $params[] = $status;
        }

        $q = trim((string) ($filter['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(e.judul LIKE ? OR e.lokasi LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
        }

        $sql = "SELECT e.*,
                u.nama AS created_by_nama,
                (SELECT COUNT(*) FROM event_sesi s WHERE s.event_id = e.id) AS jumlah_sesi,
                (SELECT GROUP_CONCAT(k.nama ORDER BY k.nama SEPARATOR ', ')
                 FROM event_kelompok ek
                 INNER JOIN kelompok k ON k.id = ek.kelompok_id
                 WHERE ek.event_id = e.id) AS kelompok_nama_list
            FROM events e
            LEFT JOIN users u ON u.id = e.created_by
            WHERE " . implode(' AND ', $where) . '
            ORDER BY e.mulai_at DESC, e.id DESC';

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * Daftar seluruh event non-draft (rutin & besar) untuk ringkasan presensi.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function semuaNonDraft(Scope $scope): array
    {
        $where = ["e.status IN ('terbuka', 'ditutup')"];
        $params = [];

        if ($scope->isKelompokScoped()) {
            $kid = $scope->kelompokId();
            if ($kid === null) {
                return [];
            }
            $where[] = "(e.target = 'semua' OR EXISTS (SELECT 1 FROM event_kelompok ek WHERE ek.event_id = e.id AND ek.kelompok_id = ?))";
            $params[] = $kid;
        }

        $sql = "SELECT e.*,
                s.id AS sesi_id,
                s.alpa_diproses_at,
                (SELECT COUNT(*) FROM event_sesi es WHERE es.event_id = e.id) AS jumlah_sesi
            FROM events e
            LEFT JOIN event_sesi s ON s.event_id = e.id AND s.urutan = 1
            WHERE " . implode(' AND ', $where) . '
            ORDER BY e.mulai_at DESC, e.id DESC';

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function findBesarById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT e.*, u.nama AS created_by_nama
             FROM events e
             LEFT JOIN users u ON u.id = e.created_by
             WHERE e.id = ? AND e.jenis = 'besar'
             LIMIT 1"
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        $row['kelompok_ids'] = self::kelompokIds($id);
        $row['sesi_list'] = EventSesi::findByEventId($id);
        $row['form_fields'] = EventFormField::findByEventId($id);

        return $row;
    }

    public static function sudahAdaRespons(int $eventId): bool
    {
        $stmt = Database::pdo()->prepare('SELECT 1 FROM event_responses WHERE event_id = ? LIMIT 1');
        $stmt->execute([$eventId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<int, int> $kelompokIds
     * @param array<int, array{nama: string, mulai_at: string, selesai_at: string}> $sesiList
     */
    public static function buatBesar(array $data, array $kelompokIds, array $sesiList): int
    {
        $now = date('Y-m-d H:i:s');
        $pdo = Database::pdo();

        $mulaiList = array_column($sesiList, 'mulai_at');
        $selesaiList = array_column($sesiList, 'selesai_at');
        sort($mulaiList);
        rsort($selesaiList);

        $stmt = $pdo->prepare(
            "INSERT INTO events
                (desa_id, jenis, judul, deskripsi, mulai_at, selesai_at, lokasi, target, status,
                 deadline_form, nominal_shodaqoh_min, created_by, created_at, updated_at)
             VALUES (?, 'besar', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            (int) $data['desa_id'],
            (string) $data['judul'],
            $data['deskripsi'] !== '' ? (string) $data['deskripsi'] : null,
            $mulaiList[0],
            $selesaiList[0],
            $data['lokasi'] !== '' ? (string) $data['lokasi'] : null,
            (string) $data['target'],
            (string) ($data['status'] ?? 'draft'),
            !empty($data['deadline_form']) ? (string) $data['deadline_form'] : null,
            isset($data['nominal_shodaqoh_min']) ? (int) $data['nominal_shodaqoh_min'] : 0,
            (int) $data['created_by'],
            $now,
            $now,
        ]);

        $eventId = (int) $pdo->lastInsertId();

        $sesiStmt = $pdo->prepare(
            'INSERT INTO event_sesi (event_id, urutan, nama, mulai_at, selesai_at, alpa_diproses_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, NULL, ?, ?)'
        );
        $urutan = 1;
        foreach ($sesiList as $sesi) {
            $sesiStmt->execute([
                $eventId,
                $urutan++,
                $sesi['nama'],
                $sesi['mulai_at'],
                $sesi['selesai_at'],
                $now,
                $now,
            ]);
        }

        self::syncKelompok($eventId, (string) $data['target'], $kelompokIds);

        return $eventId;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<int, int> $kelompokIds
     */
    public static function ubahBesar(int $id, array $data, array $kelompokIds): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE events
             SET judul = ?, deskripsi = ?, lokasi = ?, target = ?, updated_at = ?
             WHERE id = ?'
        );
        $stmt->execute([
            (string) $data['judul'],
            $data['deskripsi'] !== '' ? (string) $data['deskripsi'] : null,
            $data['lokasi'] !== '' ? (string) $data['lokasi'] : null,
            (string) $data['target'],
            date('Y-m-d H:i:s'),
            $id,
        ]);

        self::syncKelompok($id, (string) $data['target'], $kelompokIds);
    }

    public static function simpanPengaturanForm(int $id, ?string $deadlineForm, int $nominalMin): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE events
             SET deadline_form = ?, nominal_shodaqoh_min = ?, updated_at = ?
             WHERE id = ?'
        );
        $stmt->execute([
            $deadlineForm !== '' ? $deadlineForm : null,
            $nominalMin,
            date('Y-m-d H:i:s'),
            $id,
        ]);
    }

    public static function sinkronRentangWaktuDariSesi(int $eventId): void
    {
        $stmt = Database::pdo()->prepare(
            'SELECT MIN(mulai_at) AS min_mulai, MAX(selesai_at) AS max_selesai
             FROM event_sesi
             WHERE event_id = ?'
        );
        $stmt->execute([$eventId]);
        $row = $stmt->fetch();

        if ($row !== false && $row['min_mulai'] !== null && $row['max_selesai'] !== null) {
            $upd = Database::pdo()->prepare(
                'UPDATE events SET mulai_at = ?, selesai_at = ?, updated_at = ? WHERE id = ?'
            );
            $upd->execute([
                (string) $row['min_mulai'],
                (string) $row['max_selesai'],
                date('Y-m-d H:i:s'),
                $eventId,
            ]);
        }
    }

    public static function hapusBesar(int $id): void
    {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM event_kelompok WHERE event_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM event_sesi WHERE event_id = ?')->execute([$id]);
        $pdo->prepare("DELETE FROM events WHERE id = ? AND jenis = 'besar'")->execute([$id]);
    }

    /** @return array<int, array<string, mixed>> */
    public static function daftarBesarUntukPeserta(int $kelompokId, int $pesertaId): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT e.*,
                    er.id AS response_id,
                    er.kehadiran AS response_kehadiran,
                    er.alasan_izin AS response_alasan_izin,
                    er.nominal_shodaqoh AS response_nominal,
                    er.metode_shodaqoh AS response_metode,
                    er.status_konfirmasi AS response_status_konfirmasi,
                    er.updated_at AS response_updated_at,
                    (SELECT COUNT(*) FROM event_sesi s WHERE s.event_id = e.id) AS jumlah_sesi
             FROM events e
             LEFT JOIN event_responses er ON er.event_id = e.id AND er.peserta_id = ?
             WHERE e.jenis = 'besar'
               AND e.status IN ('terbuka', 'ditutup')
               AND (e.target = 'semua' OR EXISTS (
                   SELECT 1 FROM event_kelompok ek WHERE ek.event_id = e.id AND ek.kelompok_id = ?
               ))
             ORDER BY e.mulai_at DESC, e.id DESC"
        );
        $stmt->execute([$pesertaId, $kelompokId]);

        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function findBesarUntukPeserta(int $eventId, int $kelompokId, int $pesertaId): ?array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT e.*
             FROM events e
             WHERE e.id = ?
               AND e.jenis = 'besar'
               AND e.status IN ('terbuka', 'ditutup')
               AND (e.target = 'semua' OR EXISTS (
                   SELECT 1 FROM event_kelompok ek WHERE ek.event_id = e.id AND ek.kelompok_id = ?
               ))
             LIMIT 1"
        );
        $stmt->execute([$eventId, $kelompokId]);
        $event = $stmt->fetch();

        if ($event === false) {
            return null;
        }

        $event['sesi_list'] = EventSesi::findByEventId($eventId);
        $event['form_fields'] = EventFormField::findByEventId($eventId);
        $event['response'] = EventResponse::findByEventPeserta($eventId, $pesertaId);

        return $event;
    }

    /** @param array<int, int> $kelompokIds */
    private static function syncKelompok(int $eventId, string $target, array $kelompokIds): void
    {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM event_kelompok WHERE event_id = ?')->execute([$eventId]);

        if ($target !== 'kelompok_tertentu' || $kelompokIds === []) {
            return;
        }

        $insert = $pdo->prepare('INSERT INTO event_kelompok (event_id, kelompok_id) VALUES (?, ?)');
        foreach (array_values(array_unique(array_map('intval', $kelompokIds))) as $kid) {
            if ($kid > 0) {
                $insert->execute([$eventId, $kid]);
            }
        }
    }
}
