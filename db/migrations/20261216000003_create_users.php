<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateUsers extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nama` VARCHAR(100) NOT NULL,
    `role` ENUM('pembina_desa','pembina_kelompok','ketua_desa','sekretaris_desa','bendahara_desa','divisi_administrasi','divisi_presensi','ketua_kelompok') NOT NULL,
    `desa_id` INT UNSIGNED NOT NULL,
    `kelompok_id` INT UNSIGNED NULL,
    `pin_hash` VARCHAR(255) NOT NULL,
    `qr_token_hash` CHAR(64) NOT NULL,
    `qr_version` INT UNSIGNED NOT NULL DEFAULT 1,
    `aktif` TINYINT(1) NOT NULL DEFAULT 1,
    `failed_pin_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `locked_until` DATETIME NULL,
    `last_login_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_qr_token_hash` (`qr_token_hash`),
    KEY `idx_users_role` (`role`),
    KEY `idx_users_kelompok` (`kelompok_id`),
    CONSTRAINT `fk_users_desa` FOREIGN KEY (`desa_id`) REFERENCES `desa` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_users_kelompok` FOREIGN KEY (`kelompok_id`) REFERENCES `kelompok` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `users`');
    }
}
