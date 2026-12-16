<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateTabunganTransaksi extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `tabungan_transaksi` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `peserta_id` INT UNSIGNED NOT NULL,
    `tanggal` DATE NOT NULL,
    `jenis` ENUM('setor','tarik') NOT NULL,
    `nominal` BIGINT UNSIGNED NOT NULL,
    `keterangan` VARCHAR(255) NULL,
    `created_by` INT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NULL,
    `dihapus_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `idx_tabungan_peserta_tanggal` (`peserta_id`, `tanggal`),
    CONSTRAINT `fk_tabungan_peserta` FOREIGN KEY (`peserta_id`) REFERENCES `peserta` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_tabungan_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `tabungan_transaksi`');
    }
}
