<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreatePesertaFotoRequest extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `peserta_foto_request` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `peserta_id` INT UNSIGNED NOT NULL,
    `foto_baru_path` VARCHAR(255) NOT NULL,
    `status` ENUM('menunggu','disetujui','ditolak') NOT NULL DEFAULT 'menunggu',
    `diproses_oleh` INT UNSIGNED NULL,
    `diproses_at` DATETIME NULL,
    `alasan_penolakan` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `idx_pfr_peserta_status` (`peserta_id`, `status`),
    CONSTRAINT `fk_pfr_peserta` FOREIGN KEY (`peserta_id`) REFERENCES `peserta` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_pfr_diproses_oleh` FOREIGN KEY (`diproses_oleh`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `peserta_foto_request`');
    }
}
