<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateKasTransaksi extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `kas_transaksi` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `desa_id` INT UNSIGNED NOT NULL,
    `tanggal` DATE NOT NULL,
    `jenis` ENUM('masuk','keluar') NOT NULL,
    `bentuk` ENUM('cash','saldo') NOT NULL,
    `kategori` VARCHAR(80) NOT NULL,
    `nominal` BIGINT UNSIGNED NOT NULL,
    `keterangan` VARCHAR(255) NULL,
    `bukti_path` VARCHAR(255) NULL,
    `sumber` ENUM('manual','shodaqoh_kas') NOT NULL DEFAULT 'manual',
    `shodaqoh_kas_id` INT UNSIGNED NULL,
    `created_by` INT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NULL,
    `dihapus_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_kas_transaksi_shodaqoh` (`shodaqoh_kas_id`),
    KEY `idx_kas_transaksi_tanggal` (`tanggal`),
    KEY `idx_kas_transaksi_desa` (`desa_id`),
    CONSTRAINT `fk_kas_transaksi_desa` FOREIGN KEY (`desa_id`) REFERENCES `desa` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_kas_transaksi_shodaqoh` FOREIGN KEY (`shodaqoh_kas_id`) REFERENCES `shodaqoh_kas` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_kas_transaksi_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `kas_transaksi`');
    }
}
