<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateEventKelompok extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `event_kelompok` (
    `event_id` INT UNSIGNED NOT NULL,
    `kelompok_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`event_id`, `kelompok_id`),
    KEY `idx_event_kelompok_kelompok` (`kelompok_id`),
    CONSTRAINT `fk_event_kelompok_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_event_kelompok_kelompok` FOREIGN KEY (`kelompok_id`) REFERENCES `kelompok` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `event_kelompok`');
    }
}
