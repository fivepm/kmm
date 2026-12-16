<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Models\Event;
use App\Models\EventFormField;
use App\Models\EventResponse;

final class EventRekapExportService
{
    /**
     * Menghasilkan isi CSV UTF-8 dengan BOM yang aman dari CSV injection
     * dan tanpa menyertakan kontak orang tua maupun nomor WA peserta.
     *
     * @param array<string, mixed> $principal
     */
    public function buatCsv(int $eventId, Scope $scope, array $principal, Request $request): string
    {
        $event = Event::findBesarById($eventId);
        if ($event === null) {
            throw ValidasiException::satu('Event besar tidak ditemukan.');
        }

        $responses = EventResponse::daftarByEvent($eventId, $scope);
        $fields = array_values(array_filter(
            EventFormField::findByEventId($eventId),
            static fn (array $f): bool => ($f['tipe'] ?? '') !== 'link'
        ));

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new \RuntimeException('Gagal membuat buffer CSV.');
        }

        fwrite($stream, "\xEF\xBB\xBF");

        $headers = [
            'No',
            'Nama Peserta',
            'Kelompok',
            'Kehadiran',
            'Alasan Izin',
            'Nominal Shodaqoh (Rp)',
            'Metode Shodaqoh',
            'Penerima / Bukti TF',
            'Status Konfirmasi',
            'Dikonfirmasi Oleh',
            'Waktu Konfirmasi',
            'Waktu Respons',
        ];
        foreach ($fields as $field) {
            $headers[] = self::sanitizeCell((string) $field['label']);
        }
        fputcsv($stream, $headers);

        $no = 1;
        foreach ($responses as $row) {
            $jawaban = [];
            if (!empty($row['jawaban_tambahan'])) {
                $decoded = json_decode((string) $row['jawaban_tambahan'], true);
                if (is_array($decoded)) {
                    $jawaban = $decoded;
                }
            }

            $infoMetode = '';
            if (($row['metode_shodaqoh'] ?? '') === 'tunai' && !empty($jawaban['_nama_penerima'])) {
                $infoMetode = 'Penerima: ' . (string) $jawaban['_nama_penerima'];
            } elseif (($row['metode_shodaqoh'] ?? '') === 'qris' && !empty($jawaban['_bukti_transfer'])) {
                $infoMetode = 'Bukti TF terunggah (' . basename((string) $jawaban['_bukti_transfer']) . ')';
            }

            $csvRow = [
                (string) ($no++),
                self::sanitizeCell((string) ($row['peserta_nama'] ?? '')),
                self::sanitizeCell((string) ($row['kelompok_nama'] ?? '')),
                self::sanitizeCell((string) ($row['kehadiran'] ?? '')),
                self::sanitizeCell((string) ($row['alasan_izin'] ?? '')),
                (string) ((int) ($row['nominal_shodaqoh'] ?? 0)),
                self::sanitizeCell((string) ($row['metode_shodaqoh'] ?? '')),
                self::sanitizeCell($infoMetode),
                self::sanitizeCell((string) ($row['status_konfirmasi'] ?? '')),
                self::sanitizeCell((string) ($row['dikonfirmasi_oleh_nama'] ?? '')),
                self::sanitizeCell((string) ($row['dikonfirmasi_at'] ?? '')),
                self::sanitizeCell((string) ($row['updated_at'] ?? $row['created_at'] ?? '')),
            ];

            foreach ($fields as $field) {
                $fid = (string) $field['id'];
                $val = (string) ($jawaban[$fid] ?? '');
                if (($field['tipe'] ?? '') === 'file' && $val !== '') {
                    $val = 'Berkas terunggah (' . basename($val) . ')';
                }
                $csvRow[] = self::sanitizeCell($val);
            }

            fputcsv($stream, $csvRow);
        }

        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        Database::transaction(function () use ($eventId, $event, $responses, $principal, $request): void {
            AuditLog::catat(
                'user',
                (int) $principal['id'],
                'event_responses',
                'export_csv',
                'events',
                $eventId,
                null,
                ['jumlah_baris' => count($responses)],
                'Ekspor CSV rekap event besar: ' . $event['judul'],
                $request->ip(),
                $request->userAgent()
            );
        });

        return $csv;
    }

    public static function sanitizeCell(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $first = $value[0];
        if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }
}
