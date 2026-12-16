<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateWaTemplate extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `wa_template` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `jenis` VARCHAR(60) NOT NULL,
    `nama` VARCHAR(100) NOT NULL,
    `deskripsi` VARCHAR(255) NOT NULL,
    `penerima` SET('peserta','ayah','ibu') NOT NULL,
    `isi` TEXT NOT NULL,
    `aktif` TINYINT(1) NOT NULL DEFAULT 1,
    `hari_sebelum` TINYINT UNSIGNED NULL,
    `updated_by` INT UNSIGNED NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_wa_template_jenis` (`jenis`),
    CONSTRAINT `fk_wa_template_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `wa_template`');
    }
}
