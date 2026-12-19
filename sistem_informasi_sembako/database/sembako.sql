-- ============================================================
-- SISTEM INFORMASI PENJUALAN SEMBAKO
-- Skema Database MySQL / MariaDB
-- ============================================================

CREATE DATABASE IF NOT EXISTS `db_sembako`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `db_sembako`;

SET FOREIGN_KEY_CHECKS = 0;

-- 1. Tabel users
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `nama_lengkap` VARCHAR(100) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'kasir') NOT NULL DEFAULT 'kasir',
  `status` ENUM('aktif', 'nonaktif') NOT NULL DEFAULT 'aktif',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel kategori_barang
CREATE TABLE IF NOT EXISTS `kategori_barang` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_kategori` VARCHAR(100) NOT NULL,
  `keterangan` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_kategori_nama` (`nama_kategori`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel supplier
CREATE TABLE IF NOT EXISTS `supplier` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_supplier` VARCHAR(120) NOT NULL,
  `telepon` VARCHAR(30) DEFAULT NULL,
  `alamat` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_supplier_nama` (`nama_supplier`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel barang
CREATE TABLE IF NOT EXISTS `barang` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `kode_barang` VARCHAR(30) NOT NULL,
  `nama_barang` VARCHAR(150) NOT NULL,
  `kategori_id` INT UNSIGNED NOT NULL,
  `supplier_id` INT UNSIGNED DEFAULT NULL,
  `satuan` VARCHAR(30) NOT NULL,
  `harga_beli` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `harga_jual` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `stok` INT NOT NULL DEFAULT 0,
  `stok_minimum` INT NOT NULL DEFAULT 5,
  `tanggal_input` DATE NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_barang_kode` (`kode_barang`),
  KEY `idx_barang_nama` (`nama_barang`),
  KEY `idx_barang_kategori` (`kategori_id`),
  KEY `idx_barang_supplier` (`supplier_id`),
  CONSTRAINT `chk_barang_stok_nonneg` CHECK (`stok` >= 0),
  CONSTRAINT `chk_barang_harga_nonneg` CHECK (`harga_beli` >= 0 AND `harga_jual` >= 0),
  CONSTRAINT `fk_barang_kategori` FOREIGN KEY (`kategori_id`) REFERENCES `kategori_barang` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_barang_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `supplier` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel stok_masuk
CREATE TABLE IF NOT EXISTS `stok_masuk` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `no_faktur` VARCHAR(40) NOT NULL,
  `tanggal_pembelian` DATE NOT NULL,
  `supplier_id` INT UNSIGNED DEFAULT NULL,
  `total_pembelian` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `keterangan` VARCHAR(255) DEFAULT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_stok_masuk_faktur` (`no_faktur`),
  KEY `idx_stok_masuk_tgl` (`tanggal_pembelian`),
  KEY `idx_stok_masuk_supplier` (`supplier_id`),
  KEY `idx_stok_masuk_user` (`user_id`),
  CONSTRAINT `fk_stok_masuk_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `supplier` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_stok_masuk_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tabel detail_stok_masuk
CREATE TABLE IF NOT EXISTS `detail_stok_masuk` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `stok_masuk_id` INT UNSIGNED NOT NULL,
  `barang_id` INT UNSIGNED NOT NULL,
  `jumlah` INT UNSIGNED NOT NULL,
  `harga_modal` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `subtotal` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `idx_dsm_stok_masuk` (`stok_masuk_id`),
  KEY `idx_dsm_barang` (`barang_id`),
  CONSTRAINT `fk_dsm_stok_masuk` FOREIGN KEY (`stok_masuk_id`) REFERENCES `stok_masuk` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_dsm_barang` FOREIGN KEY (`barang_id`) REFERENCES `barang` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Tabel pelanggan
CREATE TABLE IF NOT EXISTS `pelanggan` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_pelanggan` VARCHAR(120) NOT NULL,
  `telepon` VARCHAR(30) DEFAULT NULL,
  `alamat` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pelanggan_nama` (`nama_pelanggan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Tabel penjualan
CREATE TABLE IF NOT EXISTS `penjualan` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `no_transaksi` VARCHAR(40) NOT NULL,
  `tanggal_penjualan` DATETIME NOT NULL,
  `pelanggan_id` INT UNSIGNED DEFAULT NULL,
  `nama_pembeli` VARCHAR(120) NOT NULL,
  `total_item` INT UNSIGNED NOT NULL DEFAULT 0,
  `total_bayar` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_modal` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `metode_pembayaran` ENUM('Tunai', 'Transfer', 'QRIS') NOT NULL DEFAULT 'Tunai',
  `jumlah_bayar` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `kembalian` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `catatan` VARCHAR(255) DEFAULT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_penjualan_no` (`no_transaksi`),
  KEY `idx_penjualan_tgl` (`tanggal_penjualan`),
  KEY `idx_penjualan_pelanggan` (`pelanggan_id`),
  KEY `idx_penjualan_user` (`user_id`),
  CONSTRAINT `fk_penjualan_pelanggan` FOREIGN KEY (`pelanggan_id`) REFERENCES `pelanggan` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_penjualan_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Tabel detail_penjualan
CREATE TABLE IF NOT EXISTS `detail_penjualan` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `penjualan_id` INT UNSIGNED NOT NULL,
  `barang_id` INT UNSIGNED NOT NULL,
  `nama_barang` VARCHAR(150) NOT NULL,
  `satuan` VARCHAR(30) NOT NULL,
  `jumlah` INT UNSIGNED NOT NULL,
  `harga_jual` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `harga_modal` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `subtotal` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `subtotal_modal` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `idx_dp_penjualan` (`penjualan_id`),
  KEY `idx_dp_barang` (`barang_id`),
  CONSTRAINT `fk_dp_penjualan` FOREIGN KEY (`penjualan_id`) REFERENCES `penjualan` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_dp_barang` FOREIGN KEY (`barang_id`) REFERENCES `barang` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Tabel pengiriman
CREATE TABLE IF NOT EXISTS `pengiriman` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `no_pengiriman` VARCHAR(40) NOT NULL,
  `penjualan_id` INT UNSIGNED DEFAULT NULL,
  `tanggal_pengiriman` DATE NOT NULL,
  `pelanggan_id` INT UNSIGNED DEFAULT NULL,
  `nama_pembeli` VARCHAR(120) NOT NULL,
  `alamat_pengiriman` TEXT NOT NULL,
  `kendaraan_pengemudi` VARCHAR(120) DEFAULT NULL,
  `status_pengiriman` ENUM('Diproses', 'Dalam Pengiriman', 'Selesai') NOT NULL DEFAULT 'Diproses',
  `catatan` VARCHAR(255) DEFAULT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pengiriman_no` (`no_pengiriman`),
  UNIQUE KEY `uq_pengiriman_penjualan` (`penjualan_id`),
  KEY `idx_pengiriman_tgl` (`tanggal_pengiriman`),
  KEY `idx_pengiriman_pelanggan` (`pelanggan_id`),
  KEY `idx_pengiriman_user` (`user_id`),
  CONSTRAINT `fk_pengiriman_penjualan` FOREIGN KEY (`penjualan_id`) REFERENCES `penjualan` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_pengiriman_pelanggan` FOREIGN KEY (`pelanggan_id`) REFERENCES `pelanggan` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_pengiriman_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Tabel biaya_pengiriman
CREATE TABLE IF NOT EXISTS `biaya_pengiriman` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pengiriman_id` INT UNSIGNED NOT NULL,
  `biaya_bensin` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `biaya_parkir` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `biaya_bongkar_muat` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `biaya_lainnya` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_biaya` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_biaya_pengiriman_id` (`pengiriman_id`),
  CONSTRAINT `fk_biaya_pengiriman` FOREIGN KEY (`pengiriman_id`) REFERENCES `pengiriman` (`id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Tabel biaya_operasional (biaya operasional non-transportasi)
CREATE TABLE IF NOT EXISTS `biaya_operasional` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tanggal` DATE NOT NULL,
  `kategori_biaya` VARCHAR(80) NOT NULL,
  `deskripsi` VARCHAR(255) NOT NULL,
  `nominal` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `pengiriman_id` INT UNSIGNED DEFAULT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bo_pengiriman` (`pengiriman_id`),
  KEY `idx_bo_tanggal` (`tanggal`),
  KEY `idx_bo_user` (`user_id`),
  CONSTRAINT `fk_bo_pengiriman` FOREIGN KEY (`pengiriman_id`) REFERENCES `pengiriman` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_bo_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Tabel stok_keluar (pencatatan stok keluar manual & otomatis dari penjualan)
CREATE TABLE IF NOT EXISTS `stok_keluar` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tanggal` DATE NOT NULL,
  `barang_id` INT UNSIGNED NOT NULL,
  `jumlah` INT UNSIGNED NOT NULL,
  `keterangan` VARCHAR(255) NOT NULL,
  `jenis` ENUM('manual', 'penjualan') NOT NULL DEFAULT 'manual',
  `penjualan_id` INT UNSIGNED DEFAULT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sk_tanggal` (`tanggal`),
  KEY `idx_sk_barang` (`barang_id`),
  KEY `idx_sk_penjualan` (`penjualan_id`),
  KEY `idx_sk_user` (`user_id`),
  CONSTRAINT `fk_sk_barang` FOREIGN KEY (`barang_id`) REFERENCES `barang` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_sk_penjualan` FOREIGN KEY (`penjualan_id`) REFERENCES `penjualan` (`id`) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_sk_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Tabel riwayat_aktivitas (audit log aktivitas penting)
CREATE TABLE IF NOT EXISTS `riwayat_aktivitas` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `aksi` VARCHAR(60) NOT NULL,
  `modul` VARCHAR(60) NOT NULL,
  `deskripsi` TEXT NOT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_log_user` (`user_id`),
  KEY `idx_log_created` (`created_at`),
  CONSTRAINT `fk_log_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
