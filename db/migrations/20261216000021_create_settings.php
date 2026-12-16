<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateSettings extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `settings` (
    `kunci` VARCHAR(50) NOT NULL,
    `nilai` TEXT NULL,
    `updated_by` INT UNSIGNED NULL,
    `updated_at` DATETIME NULL,
    PRIMARY KEY (`kunci`),
    CONSTRAINT `fk_settings_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `settings`');
    }
}
