<?php

declare(strict_types=1);

use App\Core\Config;
use App\Core\Database;
use App\Services\WaTemplateDefaults;
use Phinx\Seed\AbstractSeed;

final class WaTemplateSeeder extends AbstractSeed
{
    public function run(): void
    {
        $root = dirname(__DIR__, 2);
        Config::load($root);
        date_default_timezone_set((string) Config::get('app.timezone', 'Asia/Jakarta'));

        $pdo = Database::pdo();
        $now = date('Y-m-d H:i:s');

        // Saklar global wa_aktif bawaannya 0 (nonaktif) jika belum ada
        $pdo->prepare(
            'INSERT IGNORE INTO settings (kunci, nilai, updated_by, updated_at) VALUES (?, ?, NULL, ?)'
        )->execute(['wa_aktif', '0', $now]);

        $check = $pdo->prepare('SELECT id FROM wa_template WHERE jenis = ? LIMIT 1');
        $insert = $pdo->prepare(
            'INSERT INTO wa_template (jenis, nama, deskripsi, penerima, isi, aktif, hari_sebelum, updated_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?, ?)'
        );

        foreach (WaTemplateDefaults::all() as $jenis => $def) {
            $check->execute([$jenis]);
            if ($check->fetchColumn() !== false) {
                continue;
            }

            $insert->execute([
                $jenis,
                $def['nama'],
                $def['deskripsi'],
                implode(',', $def['penerima']),
                $def['isi'],
                $def['aktif'],
                $def['hari_sebelum'],
                $now,
                $now,
            ]);
        }
    }
}
