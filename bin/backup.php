<?php

declare(strict_types=1);

use App\Core\Config;
use App\Core\Database;

require dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);
Config::load($root);
date_default_timezone_set((string) Config::get('app.timezone', 'Asia/Jakarta'));

$backupDir = $root . '/storage/backups';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0750, true);
}

$keepCount = 14;
$timestamp = date('Ymd_His');
$useGzip = function_exists('gzopen');
$filename = 'kmm_backup_' . $timestamp . ($useGzip ? '.sql.gz' : '.sql');
$filepath = $backupDir . '/' . $filename;

$pdo = Database::pdo();
$dbName = (string) Config::get('database.name', 'kmm');

$write = static function ($handle, string $chunk) use ($useGzip): void {
    if ($useGzip) {
        gzwrite($handle, $chunk);
    } else {
        fwrite($handle, $chunk);
    }
};

$handle = $useGzip ? gzopen($filepath, 'wb9') : fopen($filepath, 'wb');
if ($handle === false) {
    fwrite(STDERR, "Gagal membuat berkas cadangan: {$filepath}\n");
    exit(1);
}

$write($handle, "-- Cadangan Database Aplikasi KMM ({$dbName})\n");
$write($handle, "-- Waktu: " . date('Y-m-d H:i:s') . " (Asia/Jakarta)\n\n");
$write($handle, "SET NAMES utf8mb4;\n");
$write($handle, "SET FOREIGN_KEY_CHECKS = 0;\n\n");

$tables = $pdo->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_NUM);

foreach ($tables as $tableRow) {
    $table = (string) $tableRow[0];
    $createStmt = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '``', $table) . '`')->fetch(PDO::FETCH_NUM);
    if (!is_array($createStmt) || !isset($createStmt[1])) {
        continue;
    }

    $write($handle, "DROP TABLE IF EXISTS `{$table}`;\n");
    $write($handle, $createStmt[1] . ";\n\n");

    $rows = $pdo->query('SELECT * FROM `' . str_replace('`', '``', $table) . '`', PDO::FETCH_ASSOC);
    if ($rows === false) {
        continue;
    }

    $colMeta = [];
    $colCount = $rows->columnCount();
    for ($i = 0; $i < $colCount; $i++) {
        $meta = $rows->getColumnMeta($i);
        $colMeta[$i] = strtoupper((string) ($meta['native_type'] ?? ''));
    }

    while ($row = $rows->fetch(PDO::FETCH_NUM)) {
        $values = [];
        foreach ($row as $idx => $val) {
            if ($val === null) {
                $values[] = 'NULL';
            } elseif (is_int($val) || is_float($val)) {
                $values[] = (string) $val;
            } else {
                $strVal = (string) $val;
                $nativeType = $colMeta[$idx] ?? '';
                if (str_contains($nativeType, 'BLOB') || str_contains($nativeType, 'BINARY') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $strVal)) {
                    $values[] = '0x' . bin2hex($strVal);
                } else {
                    $values[] = $pdo->quote($strVal);
                }
            }
        }
        $write($handle, "INSERT INTO `{$table}` VALUES (" . implode(', ', $values) . ");\n");
    }
    $write($handle, "\n");
}

$write($handle, "SET FOREIGN_KEY_CHECKS = 1;\n");

if ($useGzip) {
    gzclose($handle);
} else {
    fclose($handle);
}

// Retensi: simpan maksimal $keepCount cadangan terbaru
$files = glob($backupDir . '/kmm_backup_*.sql*') ?: [];
rsort($files, SORT_STRING);
$deleted = 0;
foreach (array_slice($files, $keepCount) as $oldFile) {
    if (is_file($oldFile) && @unlink($oldFile)) {
        $deleted++;
    }
}

echo sprintf(
    "[%s] Cadangan tersimpan: %s (%d byte), file lama dihapus: %d\n",
    date('Y-m-d H:i:s'),
    $filename,
    (int) @filesize($filepath),
    $deleted
);
