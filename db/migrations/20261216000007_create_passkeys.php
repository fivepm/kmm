<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreatePasskeys extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `passkeys` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `owner_type` ENUM('user','peserta') NOT NULL,
    `owner_id` INT UNSIGNED NOT NULL,
    `credential_id` VARBINARY(255) NOT NULL,
    `public_key` BLOB NOT NULL,
    `sign_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `transports` VARCHAR(100) NULL,
    `nama_perangkat` VARCHAR(100) NULL,
    `created_at` DATETIME NOT NULL,
    `last_used_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_passkeys_credential_id` (`credential_id`),
    KEY `idx_passkeys_owner` (`owner_type`, `owner_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `passkeys`');
    }
}
