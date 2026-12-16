<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateEventResponses extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `event_responses` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `event_id` INT UNSIGNED NOT NULL,
    `peserta_id` INT UNSIGNED NOT NULL,
    `kehadiran` ENUM('hadir','izin') NOT NULL,
    `alasan_izin` VARCHAR(255) NULL,
    `nominal_shodaqoh` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `metode_shodaqoh` ENUM('tunai','qris') NULL,
    `jawaban_tambahan` JSON NULL,
    `status_konfirmasi` ENUM('belum','dikonfirmasi','ditolak') NOT NULL DEFAULT 'belum',
    `dikonfirmasi_oleh` INT UNSIGNED NULL,
    `dikonfirmasi_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_event_responses_event_peserta` (`event_id`, `peserta_id`),
    KEY `idx_event_responses_peserta` (`peserta_id`),
    CONSTRAINT `fk_event_responses_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_event_responses_peserta` FOREIGN KEY (`peserta_id`) REFERENCES `peserta` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_event_responses_dikonfirmasi_oleh` FOREIGN KEY (`dikonfirmasi_oleh`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `event_responses`');
    }
}
