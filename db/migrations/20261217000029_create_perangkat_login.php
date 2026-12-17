<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreatePerangkatLogin extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `perangkat_login` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `owner_type` ENUM('user','peserta') NOT NULL,
    `owner_id` INT UNSIGNED NOT NULL,
    `selector` CHAR(32) NOT NULL,
    `validator_hash` CHAR(64) NOT NULL,
    `prev_validator_hash` CHAR(64) NULL,
    `rotated_at` DATETIME NULL,
    `user_agent` VARCHAR(255) NULL,
    `ip_singkat` VARCHAR(45) NULL,
    `created_at` DATETIME NOT NULL,
    `last_used_at` DATETIME NULL,
    `expires_at` DATETIME NOT NULL,
    `absolute_expires_at` DATETIME NOT NULL,
    `revoked_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_perangkat_login_selector` (`selector`),
    KEY `idx_perangkat_login_owner` (`owner_type`, `owner_id`),
    KEY `idx_perangkat_login_expires` (`expires_at`),
    KEY `idx_perangkat_login_revoked` (`revoked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->execute(<<<'SQL'
INSERT IGNORE INTO `settings` (`kunci`, `nilai`, `updated_by`, `updated_at`) VALUES
('ingat_perangkat_peserta_hari', '90', NULL, NOW()),
('ingat_perangkat_user_hari', '30', NULL, NOW())
SQL);
    }

    public function down(): void
    {
        $this->execute("DELETE FROM `settings` WHERE `kunci` IN ('ingat_perangkat_peserta_hari', 'ingat_perangkat_user_hari')");
        $this->execute('DROP TABLE IF EXISTS `perangkat_login`');
    }
}
