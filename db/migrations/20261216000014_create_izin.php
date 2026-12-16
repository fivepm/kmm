<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateIzin extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `izin` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `event_id` INT UNSIGNED NOT NULL,
    `peserta_id` INT UNSIGNED NOT NULL,
    `alasan` VARCHAR(255) NOT NULL,
    `status` ENUM('menunggu','disetujui','ditolak') NOT NULL DEFAULT 'menunggu',
    `diproses_oleh` INT UNSIGNED NULL,
    `diproses_at` DATETIME NULL,
    `alasan_penolakan` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_izin_event_peserta` (`event_id`, `peserta_id`),
    KEY `idx_izin_peserta` (`peserta_id`),
    CONSTRAINT `fk_izin_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_izin_peserta` FOREIGN KEY (`peserta_id`) REFERENCES `peserta` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_izin_diproses_oleh` FOREIGN KEY (`diproses_oleh`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `izin`');
    }
}
