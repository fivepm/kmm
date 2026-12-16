<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateAuditLogs extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `audit_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `actor_type` ENUM('user','peserta','sistem') NOT NULL,
    `actor_id` INT UNSIGNED NULL,
    `modul` VARCHAR(40) NOT NULL,
    `aksi` VARCHAR(60) NOT NULL,
    `entitas` VARCHAR(60) NULL,
    `entitas_id` BIGINT UNSIGNED NULL,
    `data_lama` JSON NULL,
    `data_baru` JSON NULL,
    `keterangan` VARCHAR(255) NULL,
    `ip` VARCHAR(45) NULL,
    `user_agent` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_audit_actor` (`actor_type`, `actor_id`),
    KEY `idx_audit_modul_aksi` (`modul`, `aksi`),
    KEY `idx_audit_entitas` (`entitas`, `entitas_id`),
    KEY `idx_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `audit_logs`');
    }
}
