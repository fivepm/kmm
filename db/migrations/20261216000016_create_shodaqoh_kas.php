<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateShodaqohKas extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `shodaqoh_kas` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `peserta_id` INT UNSIGNED NOT NULL,
    `nominal` BIGINT UNSIGNED NOT NULL,
    `metode` ENUM('tunai','qris') NOT NULL,
    `status_konfirmasi` ENUM('belum','dikonfirmasi','ditolak') NOT NULL DEFAULT 'belum',
    `dibuat_oleh` INT UNSIGNED NULL,
    `dikonfirmasi_oleh` INT UNSIGNED NULL,
    `dikonfirmasi_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_shodaqoh_kas_peserta` (`peserta_id`),
    CONSTRAINT `fk_shodaqoh_kas_peserta` FOREIGN KEY (`peserta_id`) REFERENCES `peserta` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_shodaqoh_kas_dibuat_oleh` FOREIGN KEY (`dibuat_oleh`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_shodaqoh_kas_dikonfirmasi_oleh` FOREIGN KEY (`dikonfirmasi_oleh`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `shodaqoh_kas`');
    }
}
