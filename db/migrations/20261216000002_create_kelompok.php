<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateKelompok extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `kelompok` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `desa_id` INT UNSIGNED NOT NULL,
    `nama` VARCHAR(100) NOT NULL,
    `kode` VARCHAR(20) NOT NULL,
    `aktif` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_kelompok_kode` (`kode`),
    KEY `idx_kelompok_desa` (`desa_id`),
    CONSTRAINT `fk_kelompok_desa` FOREIGN KEY (`desa_id`) REFERENCES `desa` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `kelompok`');
    }
}
