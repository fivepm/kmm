<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateTabunganPengajuan extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE `tabungan_pengajuan` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `peserta_id` INT UNSIGNED NOT NULL,
    `jenis` ENUM('setor','tarik') NOT NULL,
    `nominal` BIGINT UNSIGNED NOT NULL,
    `metode` ENUM('tunai','qris') NULL,
    `bukti_path` VARCHAR(255) NULL,
    `catatan` VARCHAR(255) NULL,
    `status` ENUM('menunggu','disetujui','ditolak','dibatalkan') NOT NULL DEFAULT 'menunggu',
    `diproses_oleh` INT UNSIGNED NULL,
    `diproses_at` DATETIME NULL,
    `alasan_penolakan` VARCHAR(255) NULL,
    `tabungan_transaksi_id` BIGINT UNSIGNED NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_tabungan_pengajuan_transaksi` (`tabungan_transaksi_id`),
    KEY `idx_tabungan_pengajuan_peserta_status` (`peserta_id`, `status`),
    KEY `idx_tabungan_pengajuan_status_jenis_created` (`status`, `jenis`, `created_at`),
    CONSTRAINT `fk_tabungan_pengajuan_peserta` FOREIGN KEY (`peserta_id`) REFERENCES `peserta` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tabungan_pengajuan_pemroses` FOREIGN KEY (`diproses_oleh`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_tabungan_pengajuan_transaksi` FOREIGN KEY (`tabungan_transaksi_id`) REFERENCES `tabungan_transaksi` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE IF EXISTS `tabungan_pengajuan`');
    }
}
