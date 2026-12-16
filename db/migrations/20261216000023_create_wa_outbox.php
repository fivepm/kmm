<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateWaOutbox extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `wa_outbox` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `jenis` VARCHAR(60) NOT NULL,
    `penerima_tipe` ENUM('peserta','ayah','ibu','user') NOT NULL,
    `penerima_id` INT UNSIGNED NOT NULL,
    `tujuan` VARCHAR(20) NOT NULL,
    `pesan` TEXT NOT NULL,
    `entitas` VARCHAR(60) NULL,
    `entitas_id` BIGINT UNSIGNED NULL,
    `status` ENUM('antri','diproses','terkirim','gagal','dibatalkan') NOT NULL DEFAULT 'antri',
    `percobaan` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `jadwal_kirim` DATETIME NOT NULL,
    `terkirim_at` DATETIME NULL,
    `provider_message_id` VARCHAR(100) NULL,
    `error` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_wa_outbox_kejadian` (`jenis`, `entitas`, `entitas_id`, `penerima_tipe`, `penerima_id`),
    KEY `idx_wa_outbox_status_jadwal` (`status`, `jadwal_kirim`),
    KEY `idx_wa_outbox_penerima` (`penerima_tipe`, `penerima_id`),
    KEY `idx_wa_outbox_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `wa_outbox`');
    }
}
