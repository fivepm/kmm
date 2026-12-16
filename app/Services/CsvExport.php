<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Helper ekspor CSV UTF-8 dengan BOM dan perlindungan CSV injection.
 */
final class CsvExport
{
    /**
     * @param list<string> $headers
     * @param iterable<int, list<string|int|float|null>> $rows
     */
    public static function build(array $headers, iterable $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new \RuntimeException('Gagal membuat buffer CSV.');
        }

        fwrite($stream, "\xEF\xBB\xBF");

        $safeHeaders = [];
        foreach ($headers as $h) {
            $safeHeaders[] = self::sanitizeCell((string) $h);
        }
        fputcsv($stream, $safeHeaders);

        foreach ($rows as $row) {
            $safeRow = [];
            foreach ($row as $cell) {
                $safeRow[] = self::sanitizeCell((string) ($cell ?? ''));
            }
            fputcsv($stream, $safeRow);
        }

        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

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
