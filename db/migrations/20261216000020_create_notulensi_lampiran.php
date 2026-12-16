<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateNotulensiLampiran extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `notulensi_lampiran` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `notulensi_id` INT UNSIGNED NOT NULL,
    `path` VARCHAR(255) NOT NULL,
    `nama_asli` VARCHAR(255) NOT NULL,
    `mime` VARCHAR(100) NOT NULL,
    `ukuran` INT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_notulensi_lampiran_notulensi` (`notulensi_id`),
    CONSTRAINT `fk_notulensi_lampiran_notulensi` FOREIGN KEY (`notulensi_id`) REFERENCES `notulensi` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `notulensi_lampiran`');
    }
}
