<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateEventSesi extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `event_sesi` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `event_id` INT UNSIGNED NOT NULL,
    `urutan` SMALLINT UNSIGNED NOT NULL,
    `nama` VARCHAR(100) NOT NULL,
    `mulai_at` DATETIME NOT NULL,
    `selesai_at` DATETIME NOT NULL,
    `alpa_diproses_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_event_sesi_urutan` (`event_id`, `urutan`),
    CONSTRAINT `fk_event_sesi_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `event_sesi`');
    }
}
