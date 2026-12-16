<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreatePeserta extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `peserta` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `kelompok_id` INT UNSIGNED NOT NULL,
    `nama` VARCHAR(100) NOT NULL,
    `tempat_lahir` VARCHAR(100) NOT NULL,
    `tanggal_lahir` DATE NOT NULL,
    `jenis_kelamin` ENUM('L','P') NOT NULL,
    `domisili` VARCHAR(255) NOT NULL,
    `no_wa` VARCHAR(20) NULL,
    `nama_ayah` VARCHAR(100) NULL,
    `no_wa_ayah` VARCHAR(20) NULL,
    `nama_ibu` VARCHAR(100) NULL,
    `no_wa_ibu` VARCHAR(20) NULL,
    `foto_path` VARCHAR(255) NOT NULL,
    `qr_token_hash` CHAR(64) NOT NULL,
    `qr_version` INT UNSIGNED NOT NULL DEFAULT 1,
    `aktif` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` INT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_peserta_qr_token_hash` (`qr_token_hash`),
    KEY `idx_peserta_kelompok_aktif` (`kelompok_id`, `aktif`),
    KEY `idx_peserta_nama` (`nama`),
    CONSTRAINT `fk_peserta_kelompok` FOREIGN KEY (`kelompok_id`) REFERENCES `kelompok` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_peserta_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `peserta`');
    }
}
