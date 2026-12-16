<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AlterEventFormFieldsGoogleForm extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
ALTER TABLE `event_form_fields`
    ADD COLUMN `bagian` ENUM('semua','hadir','qris','izin') NOT NULL DEFAULT 'semua' AFTER `event_id`,
    MODIFY COLUMN `tipe` ENUM('link','teks','pilihan','radio','file') NOT NULL,
    ADD COLUMN `deskripsi` VARCHAR(255) NULL AFTER `label`
SQL);
    }

    public function down(): void
    {
        $this->execute(<<<'SQL'
ALTER TABLE `event_form_fields`
    DROP COLUMN `deskripsi`,
    MODIFY COLUMN `tipe` ENUM('link','teks','pilihan') NOT NULL,
    DROP COLUMN `bagian`
SQL);
    }
}
