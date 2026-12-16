<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class EventFormField
{
    /** @return array<int, array<string, mixed>> */
    public static function findByEventId(int $eventId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM event_form_fields WHERE event_id = ? ORDER BY urutan ASC, id ASC'
        );
        $stmt->execute([$eventId]);

        return $stmt->fetchAll();
    }

    /**
     * @param array<int, array{bagian: string, tipe: string, label: string, deskripsi: string|null, nilai: string|null, wajib: int}> $fields
     */
    public static function replaceForEvent(int $eventId, array $fields): void
    {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM event_form_fields WHERE event_id = ?')->execute([$eventId]);

        if ($fields === []) {
            return;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO event_form_fields (event_id, bagian, tipe, label, deskripsi, nilai, wajib, urutan)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $urutan = 1;
        foreach ($fields as $field) {
            $stmt->execute([
                $eventId,
                $field['bagian'],
                $field['tipe'],
                $field['label'],
                $field['deskripsi'],
                $field['nilai'],
                $field['wajib'],
                $urutan++,
            ]);
        }
    }
}
