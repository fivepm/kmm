<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * PIN dibuat sendiri oleh pengguna saat login pertama (keputusan Fase 2).
 * NULL berarti PIN belum dibuat; ketua desa "mereset" PIN dengan mengosongkannya.
 */
final class AlterUsersPinNullable extends AbstractMigration
{
    public function up(): void
    {
        $this->execute('ALTER TABLE `users` MODIFY `pin_hash` VARCHAR(255) NULL');
    }

    public function down(): void
    {
        $this->execute("UPDATE `users` SET `pin_hash` = '' WHERE `pin_hash` IS NULL");
        $this->execute('ALTER TABLE `users` MODIFY `pin_hash` VARCHAR(255) NOT NULL');
    }
}
