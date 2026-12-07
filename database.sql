-- Database: db_kampusmart
-- KampusMart Backend MySQL Schema & Seed Data
--
-- ============================================================================
-- MIGRASI DATABASE (Jalankan query ALTER TABLE ini di phpMyAdmin jika tabel sudah ada):
-- ALTER TABLE `sellers`
--   ADD COLUMN `nama_bank` VARCHAR(50) NULL AFTER `lokasi`,
--   ADD COLUMN `no_rekening` VARCHAR(50) NULL AFTER `nama_bank`,
--   ADD COLUMN `atas_nama` VARCHAR(100) NULL AFTER `no_rekening`,
--   ADD COLUMN `qris_image` VARCHAR(255) NULL AFTER `atas_nama`,
--   ADD COLUMN `opsi_cod` TEXT NULL AFTER `qris_image`;
-- ============================================================================

-- 1. Table users (Akun pembeli, penjual, admin)
DROP TABLE IF EXISTS `chats`;
DROP TABLE IF EXISTS `login_attempts`;
DROP TABLE IF EXISTS `financial_records`;
DROP TABLE IF EXISTS `reviews`;
DROP TABLE IF EXISTS `order_items`;
DROP TABLE IF EXISTS `orders`;
DROP TABLE IF EXISTS `products`;
DROP TABLE IF EXISTS `cod_points`;
DROP TABLE IF EXISTS `sellers`;
DROP TABLE IF EXISTS `users`;

CREATE TABLE `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_uid` VARCHAR(50) NOT NULL UNIQUE,
  `role` ENUM('pembeli', 'penjual', 'admin') NOT NULL DEFAULT 'pembeli',
  `nama` VARCHAR(150) NOT NULL,
  `nim` VARCHAR(50) NULL,
  `info` VARCHAR(255) NULL,
  `sandi` VARCHAR(255) NOT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_nim` (`nim`),
  INDEX `idx_role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Table sellers (Profil penjual yang terhubung ke user)
CREATE TABLE `sellers` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `tipe` ENUM('HIMA', 'BEM', 'MPM', 'UKM', 'Personal') NOT NULL,
  `kategori_penjual` ENUM('ormawa', 'ukm', 'mandiri') NOT NULL,
  `nama_toko` VARCHAR(150) NOT NULL,
  `pj` VARCHAR(150) NOT NULL,
  `kontak` VARCHAR(100) NULL,
  `lokasi` VARCHAR(255) NULL,
  `nama_bank` VARCHAR(50) NULL,
  `no_rekening` VARCHAR(50) NULL,
  `atas_nama` VARCHAR(100) NULL,
  `qris_image` VARCHAR(255) NULL,
  `opsi_cod` TEXT NULL,
  `is_verified` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  INDEX `idx_kategori_penjual` (`kategori_penjual`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Table cod_points (Titik COD Resmi Kampus)
CREATE TABLE `cod_points` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nama_titik` VARCHAR(100) NOT NULL UNIQUE,
  `label` VARCHAR(255) NOT NULL,
  `jam_operasional` VARCHAR(100) NOT NULL,
  `keterangan` VARCHAR(255) NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Table products
CREATE TABLE `products` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `seller_id` INT NOT NULL,
  `nama` VARCHAR(200) NOT NULL,
  `tipe_badge` VARCHAR(50) NOT NULL DEFAULT 'ORMAWA',
  `kat` ENUM('barang', 'makanan', 'buku', 'jasa') NOT NULL,
  `jual` ENUM('ormawa', 'ukm', 'mandiri') NOT NULL,
  `titik_cod` VARCHAR(100) NOT NULL,
  `harga` INT NOT NULL,
  `rating` DECIMAL(2,1) NOT NULL DEFAULT 5.0,
  `ulasan_count` INT NOT NULL DEFAULT 0,
  `emoji` VARCHAR(20) NOT NULL DEFAULT '📦',
  `gambar_produk` VARCHAR(255) NULL,
  `flag` VARCHAR(100) NULL,
  `stok` INT NOT NULL DEFAULT 0,
  `katalog` TINYINT(1) NOT NULL DEFAULT 1,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `deskripsi_json` JSON NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`seller_id`) REFERENCES `sellers`(`id`) ON DELETE CASCADE,
  INDEX `idx_kat` (`kat`),
  INDEX `idx_jual` (`jual`),
  INDEX `idx_titik` (`titik_cod`),
  CHECK (`stok` >= 0 AND `harga` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Table orders
CREATE TABLE `orders` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `order_code` VARCHAR(50) NOT NULL UNIQUE,
  `buyer_id` INT NOT NULL,
  `seller_id` INT NOT NULL,
  `metode` VARCHAR(100) NOT NULL,
  `status` ENUM('Menunggu Konfirmasi', 'Menunggu Verifikasi Bayar', 'Diproses', 'Siap Diambil', 'Selesai', 'Dibatalkan') NOT NULL DEFAULT 'Menunggu Konfirmasi',
  `titik_ambil` VARCHAR(255) NOT NULL,
  `jadwal` VARCHAR(100) NOT NULL,
  `catatan_janjian` TEXT NULL,
  `bukti_bayar` VARCHAR(255) NULL,
  `total` INT NOT NULL,
  `voucher_kode` VARCHAR(50) NULL,
  `diskon` INT NOT NULL DEFAULT 0,
  `cancel_reason` VARCHAR(255) NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`buyer_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`seller_id`) REFERENCES `sellers`(`id`) ON DELETE CASCADE,
  INDEX `idx_status` (`status`),
  CHECK (`total` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. Table order_items
CREATE TABLE `order_items` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `order_id` INT NOT NULL,
  `product_id` INT NOT NULL,
  `nama_produk` VARCHAR(200) NOT NULL,
  `penjual_nama` VARCHAR(150) NOT NULL,
  `tipe_badge` VARCHAR(50) NOT NULL,
  `varian` VARCHAR(255) NULL,
  `qty` INT NOT NULL DEFAULT 1,
  `harga` INT NOT NULL,
  CHECK (`qty` >= 1),
  FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Table reviews
CREATE TABLE `reviews` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `order_item_id` INT NOT NULL,
  `product_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `rating` INT NOT NULL CHECK (`rating` BETWEEN 1 AND 5),
  `teks` TEXT NOT NULL,
  `is_visible` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_review_item` (`order_item_id`),
  FOREIGN KEY (`order_item_id`) REFERENCES `order_items`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 8. Table financial_records (Pencatatan keuangan penjual otomatis)
CREATE TABLE `financial_records` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `seller_id` INT NOT NULL,
  `order_id` INT NULL,
  `tipe` ENUM('Pemasukan', 'Pengeluaran') NOT NULL DEFAULT 'Pemasukan',
  `nominal` INT NOT NULL,
  `keterangan` VARCHAR(255) NOT NULL,
  `tanggal` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_fin_order` (`order_id`),
  FOREIGN KEY (`seller_id`) REFERENCES `sellers`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 12. Table chats (Chat Pembeli <-> Admin)
CREATE TABLE `chats` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `buyer_id` INT NOT NULL,
  `sender_id` INT NOT NULL,
  `sender_role` ENUM('pembeli', 'admin') NOT NULL,
  `pesan` VARCHAR(1000) NOT NULL,
  `waktu` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (`buyer_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  INDEX `idx_chat_thread` (`buyer_id`, `id`),
  INDEX `idx_chat_sender` (`sender_id`, `waktu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 13. Table login_attempts (pembatasan percobaan login)
CREATE TABLE `login_attempts` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `ident` VARCHAR(150) NOT NULL,
  `ip` VARCHAR(45) NOT NULL,
  `waktu` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_la_ident` (`ident`, `waktu`),
  INDEX `idx_la_ip` (`ip`, `waktu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- -------------------------------------------------------------
-- SEED DATA AWAL
-- -------------------------------------------------------------

-- Password default untuk semua user dummy adalah: mahasiswa123
-- Hash bcrypt terverifikasi: $2y$10$nW9rjr3HimMIQl/ew/cqf.DtPmJ.WGyWoz.dHVJZZ4cEv9CUE25wi
INSERT INTO `users` (`id`, `user_uid`, `role`, `nama`, `nim`, `info`, `sandi`) VALUES
(1, 'u-demo', 'pembeli', 'Rizky Ramadhan', '21120122130001', 'Politeknik Media Kreatif Jakarta', '$2y$10$nW9rjr3HimMIQl/ew/cqf.DtPmJ.WGyWoz.dHVJZZ4cEv9CUE25wi'),
(2, 'u-bem', 'penjual', 'BEM Fakultas Teknik', '11001', 'Penjual • BEM Fakultas Teknik', '$2y$10$nW9rjr3HimMIQl/ew/cqf.DtPmJ.WGyWoz.dHVJZZ4cEv9CUE25wi'),
(3, 'u-hima', 'penjual', 'HIMA Multimedia', '11002', 'Penjual • HIMA Multimedia', '$2y$10$nW9rjr3HimMIQl/ew/cqf.DtPmJ.WGyWoz.dHVJZZ4cEv9CUE25wi'),
(4, 'u-futsal', 'penjual', 'UKM Futsal', '11003', 'Penjual • UKM Futsal', '$2y$10$nW9rjr3HimMIQl/ew/cqf.DtPmJ.WGyWoz.dHVJZZ4cEv9CUE25wi'),
(5, 'u-musik', 'penjual', 'UKM Musik', '11004', 'Penjual • UKM Musik', '$2y$10$nW9rjr3HimMIQl/ew/cqf.DtPmJ.WGyWoz.dHVJZZ4cEv9CUE25wi'),
(6, 'u-rara', 'penjual', 'Dapur Rara', '11005', 'Penjual • Zahra Mahasiswi', '$2y$10$nW9rjr3HimMIQl/ew/cqf.DtPmJ.WGyWoz.dHVJZZ4cEv9CUE25wi'),
(7, 'u-admin', 'admin', 'Administrator KampusMart', '00000', 'Biro Kemahasiswaan & Admin Sistem', '$2y$10$nW9rjr3HimMIQl/ew/cqf.DtPmJ.WGyWoz.dHVJZZ4cEv9CUE25wi');

-- Insert Sellers
INSERT INTO `sellers` (`id`, `user_id`, `tipe`, `kategori_penjual`, `nama_toko`, `pj`, `kontak`, `lokasi`, `nama_bank`, `no_rekening`, `atas_nama`, `qris_image`, `opsi_cod`, `is_verified`) VALUES
(1, 2, 'BEM', 'ormawa', 'BEM Fakultas Teknik', 'Ahmad Fauzi (Ketua BEM)', '081234567891', 'Sekretariat Gedung PKM Lt. 2 (Ruang 204)', 'BCA', '8830123456', 'BEM Fakultas Teknik', NULL, '[{"titik":"Lobi Gedung Kuliah Bersama (Gedung A)","jam":"10.00–12.00 WIB"},{"titik":"Sekretariat Gedung PKM Lt. 2","jam":"13.00–16.30 WIB"}]', 1),
(2, 3, 'HIMA', 'ormawa', 'HIMA Multimedia', 'Dewi Lestari (Danus HIMA)', '081234567892', 'Gedung Kuliah Bersama Lt. 3', 'Mandiri', '1370009876543', 'HIMA Multimedia', NULL, '[{"titik":"Lobi Gedung Kuliah Bersama (Gedung A)","jam":"12.00–14.00 WIB"},{"titik":"Kantin Pusat","jam":"15.00–16.30 WIB"}]', 1),
(3, 4, 'UKM', 'ukm', 'UKM Futsal', 'Budi Santoso', '081234567893', 'Lapangan Futsal Kampus / Student Center', 'DANA', '081234567893', 'Budi Santoso', NULL, '[{"titik":"Gedung PKM / Student Center","jam":"14.00–17.00 WIB"},{"titik":"Lapangan Futsal Kampus","jam":"16.00–18.00 WIB"}]', 1),
(4, 5, 'UKM', 'ukm', 'UKM Musik', 'Dimas Pratama', '081234567894', 'Studio Musik PKM Lt. 1', 'GoPay', '081234567894', 'Dimas Pratama', NULL, '[{"titik":"Gedung PKM / Student Center","jam":"12.00–15.00 WIB"},{"titik":"Kantin Pusat","jam":"11.00–13.00 WIB"}]', 1),
(5, 6, 'Personal', 'mandiri', 'Dapur Rara', 'Zahra Amalia', '081234567895', 'Kantin Mahasiswa Stand 04', 'SeaBank', '901234567890', 'Zahra Amalia', NULL, '[{"titik":"Kantin Pusat / Stand 04","jam":"10.00–14.00 WIB"},{"titik":"Lobi Gedung A","jam":"12.00–13.00 WIB"}]', 1);

-- Insert Titik COD Kampus
INSERT INTO `cod_points` (`id`, `nama_titik`, `label`, `jam_operasional`, `keterangan`, `is_active`) VALUES
(1, 'Lobi Gedung A', 'Lobi Gedung Kuliah Bersama (Gedung A)', 'Pickup: 13.00–16.30 WIB', 'Dekat pos satpam utama Gedung Kuliah', 1),
(2, 'Kantin Pusat', 'Kantin Pusat / Spot COD Perpustakaan Utama', 'Siap Diambil Jam Makan Siang (11.00–14.00 WIB)', 'Area meja tunggu kantin pusat & lobi perpus', 1),
(3, 'Gedung PKM', 'Gedung PKM / Student Center', 'Pickup: 10.00–16.00 WIB', 'Lobi depan sekretariat organisasi mahasiswa', 1);

-- Insert Minimal 8 Produk Siap Tampil (lengkap 12 produk dummy dari prototipe)
INSERT INTO `products` (`id`, `seller_id`, `nama`, `tipe_badge`, `kat`, `jual`, `titik_cod`, `harga`, `rating`, `ulasan_count`, `emoji`, `gambar_produk`, `flag`, `stok`, `katalog`, `deskripsi_json`) VALUES
(1, 1, 'Kaos Edisi Dies Natalis BEM Fakultas', 'ORMAWA', 'barang', 'ormawa', 'Lobi Gedung A', 85000, 4.8, 24, '👕', 'uploads/products/prod_1.jpg', 'Sisa 45 pcs', 45, 1, JSON_OBJECT(
  'sub', 'Katun Combed 24s',
  'judul', 'Kaos Edisi Dies Natalis 2026',
  'toko', 'BEM Fakultas Teknik',
  'lokasi', 'Sekretariat Gedung PKM Lt. 2 (Ruang 204)',
  'hargaNormal', 100000,
  'paket', 1,
  'warna', JSON_ARRAY('Ungu Kampus', 'Putih Bersih', 'Hitam Obsidian'),
  'ukuran', JSON_ARRAY('S', 'M', 'L', 'XL', 'XXL'),
  'terjual', 120,
  'ulasanDetail', 28,
  'judulDesk', 'Kaos Dies Natalis Fakultas Teknik • Karya Kolaboratif Mahasiswa',
  'desk', JSON_ARRAY(
    'Rayakan momentum Dies Natalis Fakultas ke-48 dengan apparel resmi berdesain eksklusif persembahan BEM Fakultas bersama Departemen Desain Grafis Mahasiswa. Kaos ini memadukan estetika futuristik modern dengan identitas almamater tercinta.',
    'Dibuat menggunakan bahan 100% Premium Cotton Combed 30s Reaktif yang memiliki sirkulasi udara optimal, menyerap keringat seketika, dan tidak berbau meski beraktivitas seharian di ruang kuliah tanpa AC maupun acara lapangan kampus.',
    'Teknik grafis menggunakan Sablon Plastisol Curing High Density berlapis finishing doff halus. Kualitas sablon tidak akan pecah, luntur, ataupun mengerut saat dicuci berkali-kali.'
  ),
  'fitur', JSON_ARRAY(
    JSON_ARRAY('Combed 30s Reaktif', 'Lembut di kulit, adem maksimal di iklim tropis kampus.'),
    JSON_ARRAY('Plastisol HD Press', 'Warna tajam, tahan cuci hingga puluhan kali pemakaian.'),
    JSON_ARRAY('Official Certificate', 'Stiker hologram keaslian ormawa & serial edisi terbatas.')
  ),
  'spek', JSON_ARRAY(
    JSON_ARRAY('Bahan', '100% Premium Cotton Combed 30s Reaktif'),
    JSON_ARRAY('Sablon', 'Plastisol Curing High Density, finishing doff'),
    JSON_ARRAY('Ukuran', 'S – XXL (lihat panduan ukuran)'),
    JSON_ARRAY('Edisi', 'Koleksi Terbatas 2026, berserial'),
    JSON_ARRAY('Penyelenggara', 'BEM Fakultas Teknik')
  )
)),
(2, 2, 'Buku Catatan Kuliah A5 Spiral Dotted', 'ORMAWA', 'buku', 'ormawa', 'Lobi Gedung A', 25000, 4.9, 18, '📓', 'uploads/products/prod_2.jpg', 'Stok 60 pcs', 60, 1, JSON_OBJECT(
  'sub', 'Grid Isi 120 Halaman',
  'judul', 'Buku Catatan Dotted A5',
  'toko', 'HIMA Multimedia',
  'desk', JSON_ARRAY('Buku catatan dotted spiral praktis untuk mahasiswa menyusun mind-map kuliah maupun tugas akhir.')
)),
(3, 3, 'Jersey Futsal Sublimation 2026', 'UKM RESMI', 'barang', 'ukm', 'Gedung PKM', 120000, 5.0, 42, '🎽', 'uploads/products/prod_3.jpg', 'Pre-Order Batch 2', 30, 1, JSON_OBJECT(
  'sub', 'Dry-Fit Custom Nameset',
  'ukuran', JSON_ARRAY('S', 'M', 'L', 'XL'),
  'toko', 'UKM Futsal'
)),
(4, 4, 'Totebag Kanvas Tebal Sablon Musik', 'UKM RESMI', 'barang', 'ukm', 'Gedung PKM', 45000, 4.7, 15, '👜', 'uploads/products/prod_4.jpg', 'Sisa 30 pcs', 30, 1, JSON_OBJECT(
  'sub', 'Danusan Konser Akustik',
  'toko', 'UKM Musik'
)),
(5, 4, 'Donat Kentang Homemade Isi Coklat Lumer', 'DANUSAN', 'makanan', 'ukm', 'Kantin Pusat', 10000, 4.9, 53, '🍩', 'uploads/products/prod_5.jpg', 'Freshly Baked', 50, 1, JSON_OBJECT(
  'sub', 'Isi 2 Pcs',
  'toko', 'UKM Musik (Danus)'
)),
(6, 5, 'Es Kopi Susu Gula Aren 250ml', 'MAHASISWA', 'makanan', 'mandiri', 'Kantin Pusat', 12000, 5.0, 89, '🧋', 'uploads/products/prod_6.jpg', 'Dingin Siap Ambil', 40, 1, JSON_OBJECT(
  'sub', 'Botol Praktis Fresh Brewed',
  'toko', 'Dapur Rara'
)),
(7, 1, 'Jasa Print Skripsi Kilat Laser & Jilid', 'JASA KAMPUS', 'jasa', 'mandiri', 'Lobi Gedung A', 35000, 4.9, 67, '🖨️', 'uploads/products/prod_7.jpg', 'Selesai 2 Jam', 99, 1, JSON_OBJECT(
  'sub', 'Hardcover Standar Fakultas',
  'toko', 'Mahasiswa Teknik'
)),
(8, 4, 'Sticker Pack Vinyl Anti Air', 'UKM RESMI', 'barang', 'ukm', 'Gedung PKM', 8000, 4.8, 31, '✨', 'uploads/products/prod_8.jpg', 'Stok 120 pack', 120, 1, JSON_OBJECT(
  'sub', 'Humor Kampus & Motivasi Skripsi',
  'toko', 'UKM Seni Rupa'
)),
(9, 5, 'Risoles Mayo Smoked Beef', 'MAHASISWA', 'makanan', 'mandiri', 'Kantin Pusat', 4000, 4.9, 142, '🥟', NULL, '', 100, 0, NULL),
(10, 2, 'Enamel Pin Dies Natalis Logo', 'ORMAWA', 'barang', 'ormawa', 'Lobi Gedung A', 15000, 5.0, 88, '📌', NULL, '', 80, 0, NULL),
(11, 5, 'Keripik Pisang Coklat Lumer 100g', 'MAHASISWA', 'makanan', 'mandiri', 'Kantin Pusat', 8000, 4.8, 93, '🍌', NULL, '', 70, 0, NULL),
(12, 3, 'Gantungan Kunci Lanyard ID Card', 'UKM RESMI', 'barang', 'ukm', 'Gedung PKM', 12500, 4.9, 210, '🔑', NULL, '', 90, 0, NULL),
(13, 1, 'Tote Bag Kanvas Dies Natalis Waterproof', 'ORMAWA', 'barang', 'ormawa', 'Lobi Gedung A', 45000, 4.9, 42, '🎒', NULL, '', 60, 0, NULL),
(14, 2, 'Lanyard & ID Card Holder Akrilik Kuliah', 'HIMPUNAN', 'barang', 'ormawa', 'Lobi Gedung A', 25000, 4.7, 89, '🪪', NULL, '', 60, 0, NULL),
(15, 4, 'Enamel Pin Koleksi Almamater (Isi 3)', 'UKM SENI', 'barang', 'ukm', 'Gedung PKM', 30000, 4.9, 15, '🎖️', NULL, '', 40, 0, NULL),
(16, 1, 'Hoodie Jaket Angkatan Fleece Tebal', 'PRE-ORDER', 'barang', 'ormawa', 'Lobi Gedung A', 175000, 4.8, 64, '🧥', NULL, '', 25, 0, NULL);

-- Insert Pesanan Awal (Dummy Orders)
INSERT INTO `orders` (`id`, `order_code`, `buyer_id`, `seller_id`, `metode`, `status`, `titik_ambil`, `jadwal`, `catatan_janjian`, `bukti_bayar`, `total`, `voucher_kode`, `diskon`, `created_at`) VALUES
(1, 'KM-1001', 1, 2, 'Tunai saat Ketemu (COD)', 'Selesai', 'Kantin Pusat / Spot COD Perpustakaan Utama', '12.00–14.00 WIB', 'Janjian di dekat meja panjang kantin pusat', NULL, 49000, NULL, 0, '2026-11-10 12:45:00'),
(2, 'KM-1002', 1, 1, 'Transfer / QRIS', 'Diproses', 'Lobi Gedung Kuliah Bersama (Gedung A)', '14.00–16.30 WIB', 'Saya tunggu di depan sofa lobi utama pakai jaket biru', 'bukti_transfer_km1002.jpg', 85000, NULL, 0, '2026-11-26 11:30:00');

-- Insert Order Items
INSERT INTO `order_items` (`id`, `order_id`, `product_id`, `nama_produk`, `penjual_nama`, `tipe_badge`, `varian`, `qty`, `harga`) VALUES
(1, 1, 2, 'Buku Catatan Kuliah A5 (Grid Dot)', 'HIMA Multimedia', 'ORMAWA', 'Varian: Sampul Navy Hardcover • Jumlah: 1 pcs', 1, 25000),
(2, 1, 6, 'Es Kopi Susu Gula Aren (16oz)', 'Dapur Rara', 'MAHASISWA', 'Less Sugar • Normal Ice • Jumlah: 2 pcs', 2, 12000),
(3, 2, 1, 'Kaos Edisi Dies Natalis ke-48', 'BEM Fakultas Teknik', 'ORMAWA', 'Ukuran: L • Warna: Hitam Obsidian • Jumlah: 1 pcs', 1, 85000);

-- Insert Reviews Dummy
INSERT INTO `reviews` (`id`, `order_item_id`, `product_id`, `user_id`, `rating`, `teks`, `is_visible`, `created_at`) VALUES
(1, 1, 2, 1, 5, 'Kualitas kertas bagus tebal tidak tembus tinta gel. Sangat bermanfaat untuk catatan kuliah!', 1, '2026-11-10 15:00:00'),
(2, 2, 6, 1, 5, 'Kopi susunya pas banget, tidak kemanisan dan langsung dingin saat diambil di kantin.', 1, '2026-11-10 15:05:00');

-- Insert Financial Records (Untuk order yang sudah selesai)
INSERT INTO `financial_records` (`id`, `seller_id`, `order_id`, `tipe`, `nominal`, `keterangan`, `tanggal`) VALUES
(1, 2, 1, 'Pemasukan', 49000, 'Pendapatan Pesanan KM-1001 diserahterimakan', '2026-11-10 13:00:00');
