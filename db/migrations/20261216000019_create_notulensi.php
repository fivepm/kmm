<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateNotulensi extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `notulensi` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `desa_id` INT UNSIGNED NOT NULL,
    `judul` VARCHAR(150) NOT NULL,
    `tanggal` DATE NOT NULL,
    `tempat` VARCHAR(150) NULL,
    `peserta_rapat` TEXT NULL,
    `agenda` TEXT NULL,
    `hasil` MEDIUMTEXT NULL,
    `created_by` INT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `idx_notulensi_tanggal` (`tanggal`),
    CONSTRAINT `fk_notulensi_desa` FOREIGN KEY (`desa_id`) REFERENCES `desa` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_notulensi_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `notulensi`');
    }
}
