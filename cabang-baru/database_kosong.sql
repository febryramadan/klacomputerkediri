-- ============================================================================
-- SKEMA DATABASE KOSONG UNTUK CABANG BARU — Sistem Informasi Store KLA Computer
-- Tanpa data transaksi Kediri & tanpa akun default Kediri.
-- (Opsional: jika database kosong dibuat, config/database.php juga otomatis membuat tabel ini)
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

CREATE TABLE IF NOT EXISTS `penjualan` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_sales` VARCHAR(150) NOT NULL,
  `tanggal_transaksi` DATE NOT NULL,
  `nama_barang` VARCHAR(255) NOT NULL,
  `qty` INT NOT NULL DEFAULT 1,
  `jumlah` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `harga_h` VARCHAR(20) NOT NULL COMMENT 'Kategori Harga dari Kolom H (H2, H1, HD, < HD)',
  `no_faktur` VARCHAR(60) DEFAULT NULL,
  `nama_customer` VARCHAR(150) DEFAULT NULL,
  `kelompok` VARCHAR(100) DEFAULT NULL,
  `merk` VARCHAR(100) DEFAULT NULL,
  `sn` VARCHAR(120) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tanggal` (`tanggal_transaksi`),
  KEY `idx_sales` (`nama_sales`),
  KEY `idx_harga_h` (`harga_h`),
  KEY `idx_no_faktur` (`no_faktur`),
  KEY `idx_sn` (`sn`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `target_sales` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_sales` VARCHAR(150) NOT NULL,
  `periode_bulan` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `periode_tahun` SMALLINT UNSIGNED NOT NULL DEFAULT 2026,
  `target_all_revenue` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `target_laptop` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `target_aksesoris` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `target_qty_laptop` INT NOT NULL DEFAULT 0,
  `target_kla_care` INT NOT NULL DEFAULT 0,
  `target_norton` INT NOT NULL DEFAULT 0,
  `target_screen_guard` INT NOT NULL DEFAULT 0,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_sales_periode` (`nama_sales`, `periode_bulan`, `periode_tahun`),
  KEY `idx_target_periode` (`periode_tahun`, `periode_bulan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `import_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `filename` VARCHAR(255) NOT NULL,
  `sync_mode` VARCHAR(40) NOT NULL,
  `date_from` DATE DEFAULT NULL,
  `date_to` DATE DEFAULT NULL,
  `total_faktur` INT NOT NULL DEFAULT 0,
  `rows_replaced` INT NOT NULL DEFAULT 0,
  `rows_inserted` INT NOT NULL DEFAULT 0,
  `total_omzet` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(60) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `nama_lengkap` VARCHAR(150) NOT NULL,
  `role` ENUM('super_admin', 'sales', 'cs') NOT NULL DEFAULT 'sales',
  `nama_sales` VARCHAR(150) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sales_google_reviews` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_sales` VARCHAR(150) NOT NULL,
  `tanggal` DATE NOT NULL,
  `review_count` INT NOT NULL DEFAULT 0,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_sales_tanggal` (`nama_sales`, `tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `laptop_aging` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `periode` VARCHAR(100) NOT NULL,
  `no_urut` INT DEFAULT NULL,
  `nama_barang` VARCHAR(255) NOT NULL,
  `kategori` VARCHAR(100) DEFAULT 'Laptop',
  `brand` VARCHAR(100) DEFAULT NULL,
  `sn` VARCHAR(120) DEFAULT NULL,
  `tanggal_masuk` DATE DEFAULT NULL,
  `umur_hari` INT UNSIGNED NOT NULL DEFAULT 0,
  `umur_label` VARCHAR(50) DEFAULT NULL,
  `spesifikasi` TEXT DEFAULT NULL,
  `sales` VARCHAR(150) DEFAULT NULL,
  `tanggal_terjual` DATE DEFAULT NULL,
  `harga` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aging_periode` (`periode`),
  KEY `idx_aging_brand` (`brand`),
  KEY `idx_aging_sn` (`sn`),
  KEY `idx_aging_umur` (`umur_hari`),
  KEY `idx_aging_sales` (`sales`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `laptop_aging_imports` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `filename` VARCHAR(255) NOT NULL,
  `periode` VARCHAR(255) NOT NULL,
  `sync_mode` VARCHAR(40) NOT NULL,
  `rows_replaced` INT NOT NULL DEFAULT 0,
  `rows_inserted` INT NOT NULL DEFAULT 0,
  `uploaded_by` VARCHAR(100) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `penjualan_lsi` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_sales` VARCHAR(150) NOT NULL,
  `tanggal_transaksi` DATE NOT NULL,
  `nama_barang` VARCHAR(255) NOT NULL,
  `qty` INT UNSIGNED NOT NULL DEFAULT 1,
  `jumlah` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `tier_harga` ENUM('Pricetag', 'Nett') NOT NULL DEFAULT 'Pricetag',
  `nama_customer` VARCHAR(150) NOT NULL,
  `no_whatsapp` VARCHAR(30) NOT NULL,
  `created_by` VARCHAR(100) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_lsi_tanggal` (`tanggal_transaksi`),
  KEY `idx_lsi_sales` (`nama_sales`),
  KEY `idx_lsi_tier` (`tier_harga`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `price_list` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `kode_cabang` VARCHAR(20) NOT NULL DEFAULT 'C14',
  `urutan` INT UNSIGNED NOT NULL DEFAULT 0,
  `kategori` VARCHAR(120) NOT NULL,
  `brand` VARCHAR(100) DEFAULT NULL,
  `nama_barang` VARCHAR(255) NOT NULL,
  `jenis` VARCHAR(60) DEFAULT NULL,
  `spesifikasi` TEXT DEFAULT NULL,
  `stok` INT NOT NULL DEFAULT 0,
  `harga_hd` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `harga_h1` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `harga_h2` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `harga_hd_coret` DECIMAL(15,2) DEFAULT NULL,
  `harga_h1_coret` DECIMAL(15,2) DEFAULT NULL,
  `harga_h2_coret` DECIMAL(15,2) DEFAULT NULL,
  `synced_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_pl_cabang` (`kode_cabang`),
  KEY `idx_pl_kategori` (`kategori`),
  KEY `idx_pl_brand` (`brand`),
  KEY `idx_pl_urutan` (`urutan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `price_list_sync_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `kode_cabang` VARCHAR(20) NOT NULL DEFAULT 'C14',
  `total_items` INT UNSIGNED NOT NULL DEFAULT 0,
  `total_kategori` INT UNSIGNED NOT NULL DEFAULT 0,
  `synced_by` VARCHAR(100) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
