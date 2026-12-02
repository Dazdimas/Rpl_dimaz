-- Basis Data Pencatat Keuangan RPL
CREATE DATABASE IF NOT EXISTS `keuangan_rpl` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `keuangan_rpl`;

-- Tabel Pengaturan Sistem (Saldo Awal, dll)
CREATE TABLE IF NOT EXISTS `pengaturan` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `kunci` VARCHAR(50) NOT NULL UNIQUE,
    `nilai` VARCHAR(255) NOT NULL,
    `keterangan` VARCHAR(255) NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tabel Kategori Transaksi
CREATE TABLE IF NOT EXISTS `kategori` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `nama` VARCHAR(100) NOT NULL,
    `jenis` ENUM('pemasukan', 'pengeluaran') NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tabel Transaksi Keuangan
CREATE TABLE IF NOT EXISTS `transaksi` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `tanggal` DATE NOT NULL,
    `jenis` ENUM('pemasukan', 'pengeluaran') NOT NULL,
    `kategori` VARCHAR(100) NOT NULL,
    `keterangan` VARCHAR(255) NOT NULL,
    `nominal` BIGINT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Data Awal: saldo awal 0, tanpa transaksi contoh (pengguna mengisi sendiri)
INSERT INTO `pengaturan` (`kunci`, `nilai`, `keterangan`) VALUES
('saldo_awal', '0', 'Saldo awal kas keuangan')
ON DUPLICATE KEY UPDATE `nilai` = `nilai`;

INSERT INTO `kategori` (`nama`, `jenis`) VALUES
('Gaji Pokok', 'pemasukan'),
('Bonus & Usaha', 'pemasukan'),
('Investasi', 'pemasukan'),
('Makanan & Minuman', 'pengeluaran'),
('Transportasi', 'pengeluaran'),
('Kebutuhan Rumah', 'pengeluaran'),
('Tagihan & Listrik', 'pengeluaran'),
('Lain-lain', 'pengeluaran')
ON DUPLICATE KEY UPDATE `nama` = `nama`;

