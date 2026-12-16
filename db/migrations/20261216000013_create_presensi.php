<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreatePresensi extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `presensi` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `event_id` INT UNSIGNED NOT NULL,
    `sesi_id` INT UNSIGNED NOT NULL,
    `peserta_id` INT UNSIGNED NOT NULL,
    `status` ENUM('hadir','terlambat','izin','alpa') NOT NULL,
    `metode` ENUM('qr','manual','izin','otomatis') NOT NULL,
    `dicatat_oleh` INT UNSIGNED NULL,
    `waktu` DATETIME NOT NULL,
    `catatan` VARCHAR(255) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_presensi_sesi_peserta` (`sesi_id`, `peserta_id`),
    KEY `idx_presensi_event` (`event_id`),
    KEY `idx_presensi_peserta` (`peserta_id`),
    CONSTRAINT `fk_presensi_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_presensi_sesi` FOREIGN KEY (`sesi_id`) REFERENCES `event_sesi` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_presensi_peserta` FOREIGN KEY (`peserta_id`) REFERENCES `peserta` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_presensi_dicatat_oleh` FOREIGN KEY (`dicatat_oleh`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `presensi`');
    }
}
