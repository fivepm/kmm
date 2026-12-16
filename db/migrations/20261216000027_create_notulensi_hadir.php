<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateNotulensiHadir extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `notulensi_hadir` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `notulensi_id` INT UNSIGNED NOT NULL,
    `nama` VARCHAR(120) NOT NULL,
    `jabatan` VARCHAR(80) NULL,
    `status` ENUM('hadir','izin','tidak_hadir') NOT NULL DEFAULT 'hadir',
    `keterangan` VARCHAR(255) NULL,
    `urutan` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    KEY `idx_notulensi_hadir_notulensi` (`notulensi_id`),
    CONSTRAINT `fk_notulensi_hadir_notulensi` FOREIGN KEY (`notulensi_id`) REFERENCES `notulensi` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `notulensi_hadir`');
    }
}
