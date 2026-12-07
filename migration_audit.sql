-- ============================================================================
-- MIGRASI HASIL AUDIT KampusMart  (untuk database yang SUDAH berjalan)
-- Jalankan di phpMyAdmin pada db_kampusmart_v2. Backup dulu (Export) sebelum menjalankan.
-- Database baru cukup import database.sql versi terbaru (sudah mencakup semua ini).
-- ============================================================================
USE `db_kampusmart_v2`;

-- 1. Pemasukan: lengkapi dulu pesanan Selesai yang belum punya catatan keuangan
INSERT INTO financial_records (seller_id, order_id, tipe, nominal, keterangan, tanggal)
SELECT o.seller_id, o.id, 'Pemasukan', o.total,
       CONCAT('Pendapatan Pesanan ', o.order_code, ' selesai diserahterimakan'), o.updated_at
FROM orders o
LEFT JOIN financial_records f ON f.order_id = o.id
WHERE o.status = 'Selesai' AND f.id IS NULL;

-- 2. Verifikasi penjual: default sekarang 0 (menunggu admin). Toko yang sudah ada TIDAK diubah.
ALTER TABLE `sellers` MODIFY `is_verified` TINYINT(1) NOT NULL DEFAULT 0;

-- 3. Soft delete produk (pengganti DELETE fisik yang menghapus riwayat via CASCADE)
ALTER TABLE `products` ADD COLUMN `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `katalog`;

-- 4. Alasan pembatalan pesanan
ALTER TABLE `orders` ADD COLUMN `cancel_reason` VARCHAR(255) NULL AFTER `diskon`;

-- 5. Satu ulasan per item pesanan (hapus duplikat lama dulu, simpan yang paling awal)
DELETE r1 FROM reviews r1
JOIN reviews r2 ON r1.order_item_id = r2.order_item_id AND r1.id > r2.id;
ALTER TABLE `reviews` ADD UNIQUE KEY `uq_review_item` (`order_item_id`);

-- 6. Catatan keuangan manual (order_id boleh NULL) + satu pemasukan per pesanan
ALTER TABLE `financial_records` MODIFY `order_id` INT NULL;
DELETE f1 FROM financial_records f1
JOIN financial_records f2 ON f1.order_id = f2.order_id AND f1.id > f2.id
WHERE f1.order_id IS NOT NULL;
ALTER TABLE `financial_records` ADD UNIQUE KEY `uq_fin_order` (`order_id`);

-- 7. Rapikan data tidak wajar akibat celah lama, LALU pasang constraint
--    (cek dulu hasil SELECT ini secara manual; baris qty<1 / total<0 berarti pernah ada eksploitasi)
-- SELECT * FROM order_items WHERE qty < 1;
-- SELECT * FROM orders WHERE total < 0;
UPDATE products SET stok = 0 WHERE stok < 0;
ALTER TABLE `products`    ADD CONSTRAINT `chk_products_valid` CHECK (`stok` >= 0 AND `harga` > 0);
ALTER TABLE `order_items` ADD CONSTRAINT `chk_item_qty`       CHECK (`qty` >= 1);
ALTER TABLE `orders`      ADD CONSTRAINT `chk_order_total`    CHECK (`total` >= 0);


-- 8a. Table chats (Chat Pembeli <-> Admin)
CREATE TABLE IF NOT EXISTS `chats` (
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

-- 8b. Table login_attempts (pembatasan percobaan login)
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `ident` VARCHAR(150) NOT NULL,
  `ip` VARCHAR(45) NOT NULL,
  `waktu` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_la_ident` (`ident`, `waktu`),
  INDEX `idx_la_ip` (`ip`, `waktu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 9. WAJIB sebelum dipakai di server publik: ganti sandi akun seed (semua = "mahasiswa123").
--    Buat hash:  php -r "echo password_hash('SandiBaruAnda', PASSWORD_BCRYPT);"
-- UPDATE users SET sandi = '<hash_baru>' WHERE user_uid = 'u-admin';
