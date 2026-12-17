<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Setting;
use App\Models\WaTemplate;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class WaPengingatService
{
    /**
     * Memasukkan pengingat event dan pengingat deadline form H-n ke wa_outbox.
     *
     * @return array{event_antre: int, form_antre: int}
     */
    public function prosesHarian(?DateTimeImmutable $now = null): array
    {
        $tz = new DateTimeZone('Asia/Jakarta');
        $now = $now ?? new DateTimeImmutable('now', $tz);

        if (Setting::get('wa_aktif', '0') !== '1') {
            return ['event_antre' => 0, 'form_antre' => 0];
        }

        $eventAntre = $this->prosesPengingatEvent($now);
        $formAntre = $this->prosesPengingatDeadlineForm($now);

        return [
            'event_antre' => $eventAntre,
            'form_antre' => $formAntre,
        ];
    }

    private function prosesPengingatEvent(DateTimeImmutable $now): int
    {
        $tpl = WaTemplate::findByJenis('event.pengingat');
        if ($tpl === null || (int) $tpl['aktif'] !== 1) {
            return 0;
        }

        $hariSebelum = max(0, (int) ($tpl['hari_sebelum'] ?? 1));
        $targetDate = $now->modify('+' . $hariSebelum . ' days')->format('Y-m-d');

        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            "SELECT id, jenis, judul, mulai_at, lokasi, target
             FROM events
             WHERE status = 'terbuka' AND DATE(mulai_at) = ?"
        );
        $stmt->execute([$targetDate]);
        $events = $stmt->fetchAll();

        $total = 0;
        foreach ($events as $event) {
            $eventId = (int) $event['id'];
            $pesertaIds = $this->cariPesertaTarget($eventId, (string) $event['target'], false);
            foreach ($pesertaIds as $pid) {
                $total += WaQueue::antreUntukPeserta(
                    'event.pengingat',
                    $pid,
                    [
                        'nama_event' => (string) $event['judul'],
                        'jenis_event' => (string) $event['jenis'],
                        'tanggal_event' => (string) $event['mulai_at'],
                        'lokasi' => (string) ($event['lokasi'] ?? ''),
                    ],
                    'events',
                    $eventId
                );
            }
        }

        return $total;
    }

    private function prosesPengingatDeadlineForm(DateTimeImmutable $now): int
    {
        $tpl = WaTemplate::findByJenis('form.pengingat_deadline');
        if ($tpl === null || (int) $tpl['aktif'] !== 1) {
            return 0;
        }

        $hariSebelum = max(0, (int) ($tpl['hari_sebelum'] ?? 1));
        $targetDate = $now->modify('+' . $hariSebelum . ' days')->format('Y-m-d');

        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            "SELECT id, judul, deadline_form, target
             FROM events
             WHERE jenis = 'besar'
               AND status = 'terbuka'
               AND deadline_form IS NOT NULL
               AND DATE(deadline_form) = ?"
        );
        $stmt->execute([$targetDate]);
        $events = $stmt->fetchAll();

        $total = 0;
        foreach ($events as $event) {
            $eventId = (int) $event['id'];
            $pesertaIds = $this->cariPesertaTarget($eventId, (string) $event['target'], true);
            foreach ($pesertaIds as $pid) {
                $total += WaQueue::antreUntukPeserta(
                    'form.pengingat_deadline',
                    $pid,
                    [
                        'nama_event' => (string) $event['judul'],
                        'deadline_form' => (string) $event['deadline_form'],
                    ],
                    'events',
                    $eventId
                );
            }
        }

        return $total;
    }

    /** @return array<int, int> */
    private function cariPesertaTarget(int $eventId, string $target, bool $hanyaBelumIsiForm): array
    {
        $where = ['p.aktif = 1'];
        $params = [];

        if ($target === 'kelompok_tertentu') {
            $where[] = 'EXISTS (SELECT 1 FROM event_kelompok ek WHERE ek.event_id = ? AND ek.kelompok_id = p.kelompok_id)';
            $params[] = $eventId;
        }

        if ($hanyaBelumIsiForm) {
            $where[] = 'NOT EXISTS (SELECT 1 FROM event_responses er WHERE er.event_id = ? AND er.peserta_id = p.id)';
            $params[] = $eventId;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT p.id FROM peserta p WHERE ' . implode(' AND ', $where)
        );
        $stmt->execute($params);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }
}
