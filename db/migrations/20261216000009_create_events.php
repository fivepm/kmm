<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateEvents extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `events` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `desa_id` INT UNSIGNED NOT NULL,
    `jenis` ENUM('rutin','besar') NOT NULL,
    `judul` VARCHAR(150) NOT NULL,
    `deskripsi` TEXT NULL,
    `mulai_at` DATETIME NOT NULL,
    `selesai_at` DATETIME NULL,
    `lokasi` VARCHAR(150) NULL,
    `target` ENUM('semua','kelompok_tertentu') NOT NULL DEFAULT 'semua',
    `status` ENUM('draft','terbuka','ditutup') NOT NULL DEFAULT 'draft',
    `deadline_form` DATETIME NULL,
    `nominal_shodaqoh_min` BIGINT UNSIGNED NULL,
    `created_by` INT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `idx_events_jenis_mulai` (`jenis`, `mulai_at`),
    KEY `idx_events_status` (`status`),
    CONSTRAINT `fk_events_desa` FOREIGN KEY (`desa_id`) REFERENCES `desa` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_events_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `events`');
    }
}
