<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateEventFormFields extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `event_form_fields` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `event_id` INT UNSIGNED NOT NULL,
    `tipe` ENUM('link','teks','pilihan') NOT NULL,
    `label` VARCHAR(150) NOT NULL,
    `nilai` TEXT NULL,
    `wajib` TINYINT(1) NOT NULL DEFAULT 0,
    `urutan` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_event_form_fields_event` (`event_id`),
    CONSTRAINT `fk_event_form_fields_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `event_form_fields`');
    }
}
