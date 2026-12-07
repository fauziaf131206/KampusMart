<?php
/**
 * api/products.php
 * Endpoint Produk KampusMart:
 * - GET: List produk (filter kat, jual, titik, seller_id, q, sort), detail produk, terkait, rekomendasi
 * - POST / PUT / DELETE: CRUD produk (khusus penjual)
 */

require_once __DIR__ . '/config/db.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// Produk hanya tampil publik jika toko sudah diverifikasi & produk aktif.
// Pemilik toko tetap bisa melihat produknya sendiri.
$viewerSellerId = (int)($_SESSION['seller_id'] ?? 0);
const KAT_VALID = ['barang', 'makanan', 'buku', 'jasa'];

// Helper format produk agar sesuai dengan struktur objek frontend KampusMart
function formatProduct($row) {
    if (!$row) return null;
    $desk = !empty($row['deskripsi_json']) ? json_decode($row['deskripsi_json'], true) : [];
    if (!is_array($desk)) $desk = [];

    $p = [
        'id' => (int)$row['id'],
        'nama' => $row['nama'],
        'penjual' => $row['penjual_nama'] ?? ($row['nama_toko'] ?? 'Penjual Kampus'),
        'tipe' => $row['tipe_badge'] ?? 'ORMAWA',
        'kat' => $row['kat'],
        'jual' => $row['jual'],
        'titik' => $row['titik_cod'],
        'harga' => (int)$row['harga'],
        'rating' => (float)$row['rating'],
        'ulasan' => (int)$row['ulasan_count'],
        'emoji' => $row['emoji'] ?: '📦',
        'gambar_produk' => $row['gambar_produk'] ?? '',
        'flag' => $row['flag'] ?: '',
        'stok' => (int)$row['stok'],
        'katalog' => (bool)$row['katalog'],
        'seller_id' => (int)$row['seller_id']
    ];

    // Gabungkan properti tambahan seperti sub, warna, ukuran, deskripsi dsb
    return array_merge($p, $desk);
}

/**
 * Helper upload foto produk ke uploads/products/
 */
function handleProductImageUpload(int $sellerId): ?string {
    if (!isset($_FILES['gambar_produk']) || $_FILES['gambar_produk']['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $file = $_FILES['gambar_produk'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        jsonResponse(['ok' => false, 'msg' => 'Gagal mengunggah gambar produk (Error: ' . $file['error'] . ')'], 400);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $mimeToExt = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if (!isset($mimeToExt[$mime])) {
        jsonResponse(['ok' => false, 'msg' => 'Format gambar produk harus JPG, PNG, WEBP, atau GIF'], 400);
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        jsonResponse(['ok' => false, 'msg' => 'Ukuran gambar produk maksimal 5 MB'], 400);
    }
    $uploadDir = dirname(__DIR__) . '/uploads/products';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }
    $filename = 'prod_' . $sellerId . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $mimeToExt[$mime];
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $filename)) {
        jsonResponse(['ok' => false, 'msg' => 'Gagal menyimpan gambar produk ke server'], 500);
    }
    return 'uploads/products/' . $filename;
}

switch ($method) {
    case 'GET':
        // 1. Detail Produk by ID
        if (isset($_GET['id'])) {
            $id = (int)$_GET['id'];
            $stmt = $pdo->prepare("
                SELECT p.*, s.nama_toko AS penjual_nama, s.pj, s.kontak AS seller_kontak, s.lokasi AS seller_lokasi, s.tipe AS seller_tipe,
                       s.nama_bank, s.no_rekening, s.atas_nama, s.qris_image, s.opsi_cod
                FROM products p
                JOIN sellers s ON s.id = p.seller_id
                WHERE p.id = ? AND p.is_active = 1 AND (s.is_verified = 1 OR s.id = ?)
            ");
            $stmt->execute([$id, $viewerSellerId]);
            $row = $stmt->fetch();

            if (!$row) {
                jsonResponse(['ok' => false, 'msg' => 'Produk tidak ditemukan'], 404);
            }

            $prod = formatProduct($row);
            $prod['kontak'] = $row['seller_kontak'] ?? '';
            $prod['pj'] = $row['pj'] ?? '';
            $prod['lokasi'] = $row['seller_lokasi'] ?? '';
            $prod['seller_payment'] = [
                'nama_bank' => $row['nama_bank'] ?? '',
                'no_rekening' => $row['no_rekening'] ?? '',
                'atas_nama' => $row['atas_nama'] ?? '',
                'qris_image' => $row['qris_image'] ?? '',
            ];
            $opsiCod = [];
            if (!empty($row['opsi_cod'])) {
                $dec = json_decode($row['opsi_cod'], true);
                if (is_array($dec)) $opsiCod = $dec;
            }
            $prod['seller_opsi_cod'] = $opsiCod;

            // Ambil daftar ulasan produk yang berstatus visible
            $stmtRev = $pdo->prepare("
                SELECT r.id, r.rating, r.teks, r.created_at, u.nama AS user_nama
                FROM reviews r
                JOIN users u ON u.id = r.user_id
                WHERE r.product_id = ? AND r.is_visible = 1
                ORDER BY r.created_at DESC
            ");
            $stmtRev->execute([$id]);
            $prod['reviews'] = $stmtRev->fetchAll();

            jsonResponse(['ok' => true, 'data' => $prod]);
        }

        // 2. Produk Rekomendasi
        if ($action === 'rekomendasi') {
            $stmt = $pdo->prepare("
                SELECT p.*, s.nama_toko AS penjual_nama
                FROM products p
                JOIN sellers s ON s.id = p.seller_id
                WHERE p.katalog = 1 AND p.is_active = 1 AND s.is_verified = 1
                ORDER BY p.rating DESC, p.ulasan_count DESC
                LIMIT 4
            ");
            $stmt->execute();
            $rows = $stmt->fetchAll();
            jsonResponse(['ok' => true, 'data' => array_map('formatProduct', $rows)]);
        }

        // 3. Produk Terkait
        if ($action === 'terkait') {
            $excludeId = (int)($_GET['exclude_id'] ?? 0);
            $kat = trim($_GET['kat'] ?? '');
            if ($kat) {
                $stmt = $pdo->prepare("
                    SELECT p.*, s.nama_toko AS penjual_nama
                    FROM products p
                    JOIN sellers s ON s.id = p.seller_id
                    WHERE p.id != ? AND p.kat = ? AND p.is_active = 1 AND s.is_verified = 1
                    ORDER BY p.id DESC
                    LIMIT 4
                ");
                $stmt->execute([$excludeId, $kat]);
            } else {
                $stmt = $pdo->prepare("
                    SELECT p.*, s.nama_toko AS penjual_nama
                    FROM products p
                    JOIN sellers s ON s.id = p.seller_id
                    WHERE p.id != ? AND p.is_active = 1 AND s.is_verified = 1
                    ORDER BY p.id DESC
                    LIMIT 4
                ");
                $stmt->execute([$excludeId]);
            }
            $rows = $stmt->fetchAll();
            jsonResponse(['ok' => true, 'data' => array_map('formatProduct', $rows)]);
        }

        // 4. Mitra Penjual
        if ($action === 'mitra') {
            $stmt = $pdo->query("
                SELECT s.id, s.nama_toko AS n, s.tipe, s.kategori_penjual,
                       COUNT(p.id) AS total_produk
                FROM sellers s
                LEFT JOIN products p ON p.seller_id = s.id
                WHERE s.is_verified = 1
                GROUP BY s.id
                LIMIT 4
            ");
            $mitra = [
                ['n' => 'BEM Fakultas', 'd' => 'Official Merchandise', 'r' => '4.9 (1.2k ulasan)', 'e' => '🎓'],
                ['n' => 'HIMA Multimedia', 'd' => 'Alat Tulis & Diktat', 'r' => '4.9 (840 ulasan)', 'e' => '✏️'],
                ['n' => 'UKM Futsal', 'd' => 'Jersey & Atribut Olahraga', 'r' => '5.0 (420 ulasan)', 'e' => '⚽'],
                ['n' => 'Dapur Rara', 'd' => 'Kuliner & Minuman Segar', 'r' => '5.0 (310 ulasan)', 'e' => '🍰'],
            ];
            jsonResponse(['ok' => true, 'data' => $mitra]);
        }

        // 5. Titik COD
        if ($action === 'titik_cod') {
            $stmt = $pdo->query("SELECT * FROM cod_points WHERE is_active = 1");
            jsonResponse(['ok' => true, 'data' => $stmt->fetchAll()]);
        }

        // 6. List Produk Utama (dengan filter)
        $kat = trim($_GET['kat'] ?? '');
        $jual = trim($_GET['jual'] ?? '');
        $titik = trim($_GET['titik'] ?? '');
        $sellerId = isset($_GET['seller_id']) ? (int)$_GET['seller_id'] : 0;
        $q = trim($_GET['q'] ?? '');
        $sort = trim($_GET['sort'] ?? '');
        $all = isset($_GET['all']) ? (int)$_GET['all'] : 0; // Jika all=1, ambil termasuk katalog=0

        $sql = "
            SELECT p.*, s.nama_toko AS penjual_nama
            FROM products p
            JOIN sellers s ON s.id = p.seller_id
            WHERE p.is_active = 1 AND (s.is_verified = 1 OR s.id = ?)
        ";
        $params = [$viewerSellerId];

        if (!$all && !$sellerId) {
            $sql .= " AND p.katalog = 1";
        }
        if ($kat && $kat !== 'semua') {
            $sql .= " AND p.kat = ?";
            $params[] = $kat;
        }
        if ($jual && $jual !== 'semua') {
            $sql .= " AND p.jual = ?";
            $params[] = $jual;
        }
        if ($titik && $titik !== 'semua') {
            $sql .= " AND p.titik_cod = ?";
            $params[] = $titik;
        }
        if ($sellerId > 0) {
            $sql .= " AND p.seller_id = ?";
            $params[] = $sellerId;
        }
        if ($q) {
            $sql .= " AND (p.nama LIKE ? OR s.nama_toko LIKE ?)";
            $params[] = "%{$q}%";
            $params[] = "%{$q}%";
        }

        if ($sort === 'murah') {
            $sql .= " ORDER BY p.harga ASC";
        } elseif ($sort === 'mahal') {
            $sql .= " ORDER BY p.harga DESC";
        } else {
            $sql .= " ORDER BY p.id ASC";
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        jsonResponse(['ok' => true, 'data' => array_map('formatProduct', $rows)]);
        break;

    case 'POST':
        // Tambah atau Update Produk (Mendukung multipart/form-data untuk upload foto produk)
        $isMultipart = !empty($_POST) || !empty($_FILES);
        $body = $isMultipart ? $_POST : getJsonInput();
        $editId = (int)($body['id'] ?? 0);

        if ($editId > 0) {
            // Update via POST (karena PHP tidak mem-parse $_FILES pada HTTP PUT)
            $user = requireRole(['penjual', 'admin']);
            $stmtCheck = $pdo->prepare("SELECT * FROM products WHERE id = ?");
            $stmtCheck->execute([$editId]);
            $p = $stmtCheck->fetch();
            if (!$p) {
                jsonResponse(['ok' => false, 'msg' => 'Produk tidak ditemukan'], 404);
            }
            if ($user['role'] !== 'admin' && (int)$p['seller_id'] !== currentSellerId($pdo, $user)) {
                jsonResponse(['ok' => false, 'msg' => 'Anda tidak memiliki hak akses mengubah produk ini'], 403);
            }
            if ((int)$p['is_active'] !== 1) {
                jsonResponse(['ok' => false, 'msg' => 'Produk sudah dihapus'], 404);
            }

            $nama = trim($body['nama'] ?? $p['nama']);
            $harga = isset($body['harga']) ? (int)$body['harga'] : (int)$p['harga'];
            $stok = isset($body['stok']) ? (int)$body['stok'] : (int)$p['stok'];
            $kat = trim($body['kat'] ?? $p['kat']);
            $titik_cod = trim($body['titik_cod'] ?? $p['titik_cod']);
            $emoji = trim($body['emoji'] ?? $p['emoji']);
            $flag = trim($body['flag'] ?? $p['flag']);
            $katalog = isset($body['katalog']) ? (int)$body['katalog'] : (int)$p['katalog'];

            if (!$nama || mb_strlen($nama) > 200 || $harga <= 0 || $harga > 100000000) {
                jsonResponse(['ok' => false, 'msg' => 'Nama produk dan harga harus valid'], 400);
            }
            if ($stok < 0 || $stok > 100000) {
                jsonResponse(['ok' => false, 'msg' => 'Stok harus 0 atau lebih'], 400);
            }
            if (!in_array($kat, KAT_VALID, true)) {
                jsonResponse(['ok' => false, 'msg' => 'Kategori produk tidak valid'], 400);
            }

            $gambarProduk = $p['gambar_produk'] ?? null;
            if (!empty($body['hapus_gambar'])) {
                $gambarProduk = null;
            }
            $uploadedImg = handleProductImageUpload((int)$p['seller_id']);
            if ($uploadedImg !== null) {
                $gambarProduk = $uploadedImg;
            }

            $desk = !empty($p['deskripsi_json']) ? json_decode($p['deskripsi_json'], true) : [];
            if (!is_array($desk)) $desk = [];
            if (isset($body['sub'])) {
                $desk['sub'] = trim($body['sub']);
            }
            $deskJson = json_encode($desk, JSON_UNESCAPED_UNICODE);

            $stmtUp = $pdo->prepare("
                UPDATE products
                SET nama = ?, harga = ?, stok = ?, kat = ?, titik_cod = ?, emoji = ?, gambar_produk = ?, flag = ?, katalog = ?, deskripsi_json = ?
                WHERE id = ?
            ");
            $stmtUp->execute([$nama, $harga, $stok, $kat, $titik_cod, $emoji, $gambarProduk, $flag, $katalog, $deskJson, $editId]);

            jsonResponse(['ok' => true, 'msg' => 'Produk berhasil diperbarui']);
        }

        // Tambah Produk Baru (Khusus Penjual Terverifikasi)
        $user = requireRole(['penjual']);
        $sellerId = requireVerifiedSeller($pdo, $user);

        $nama = trim($body['nama'] ?? '');
        $harga = (int)($body['harga'] ?? 0);
        $stok = (int)($body['stok'] ?? 0);
        $kat = trim($body['kat'] ?? 'barang');
        $titik_cod = trim($body['titik_cod'] ?? 'Lobi Gedung A');
        $emoji = trim($body['emoji'] ?? '📦');
        $flag = trim($body['flag'] ?? '');
        $katalog = isset($body['katalog']) ? (int)$body['katalog'] : 1;
        $sub = trim($body['sub'] ?? '');

        if (!$nama || mb_strlen($nama) > 200 || $harga <= 0 || $harga > 100000000) {
            jsonResponse(['ok' => false, 'msg' => 'Nama produk dan harga harus valid'], 400);
        }
        if ($stok < 0 || $stok > 100000) {
            jsonResponse(['ok' => false, 'msg' => 'Stok harus 0 atau lebih'], 400);
        }
        if (!in_array($kat, KAT_VALID, true)) {
            jsonResponse(['ok' => false, 'msg' => 'Kategori produk tidak valid'], 400);
        }

        $gambarProduk = handleProductImageUpload($sellerId);

        // Ambil info seller untuk tentukan tipe_badge dan kategori jual
        $stSeller = $pdo->prepare("SELECT * FROM sellers WHERE id = ?");
        $stSeller->execute([$sellerId]);
        $seller = $stSeller->fetch();

        $tipeBadge = $seller['tipe'] === 'UKM' ? 'UKM RESMI' : ($seller['tipe'] === 'Personal' ? 'MAHASISWA' : 'ORMAWA');
        $jual = $seller['kategori_penjual'] ?? 'mandiri';

        $deskripsiJson = json_encode([
            'sub' => $sub,
            'toko' => $seller['nama_toko'],
            'lokasi' => $seller['lokasi']
        ], JSON_UNESCAPED_UNICODE);

        $stmtIns = $pdo->prepare("
            INSERT INTO products (seller_id, nama, tipe_badge, kat, jual, titik_cod, harga, stok, katalog, emoji, gambar_produk, flag, deskripsi_json)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmtIns->execute([
            $sellerId, $nama, $tipeBadge, $kat, $jual, $titik_cod, $harga, $stok, $katalog, $emoji, $gambarProduk, $flag, $deskripsiJson
        ]);

        jsonResponse(['ok' => true, 'msg' => 'Produk berhasil ditambahkan', 'id' => (int)$pdo->lastInsertId()]);
        break;

    case 'PUT':
        // Update Produk (Khusus Penjual & Admin)
        $user = requireRole(['penjual', 'admin']);
        $body = getJsonInput();
        $id = (int)($body['id'] ?? ($_GET['id'] ?? 0));

        if (!$id) {
            jsonResponse(['ok' => false, 'msg' => 'ID produk wajib disertakan'], 400);
        }

        // Verifikasi kepemilikan
        $stmtCheck = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmtCheck->execute([$id]);
        $p = $stmtCheck->fetch();
        if (!$p) {
            jsonResponse(['ok' => false, 'msg' => 'Produk tidak ditemukan'], 404);
        }

        if ($user['role'] !== 'admin' && (int)$p['seller_id'] !== currentSellerId($pdo, $user)) {
            jsonResponse(['ok' => false, 'msg' => 'Anda tidak memiliki hak akses mengubah produk ini'], 403);
        }
        if ((int)$p['is_active'] !== 1) {
            jsonResponse(['ok' => false, 'msg' => 'Produk sudah dihapus'], 404);
        }

        $nama = trim($body['nama'] ?? $p['nama']);
        $harga = isset($body['harga']) ? (int)$body['harga'] : (int)$p['harga'];
        $stok = isset($body['stok']) ? (int)$body['stok'] : (int)$p['stok'];
        $kat = trim($body['kat'] ?? $p['kat']);
        $titik_cod = trim($body['titik_cod'] ?? $p['titik_cod']);
        $emoji = trim($body['emoji'] ?? $p['emoji']);
        $flag = trim($body['flag'] ?? $p['flag']);
        $katalog = isset($body['katalog']) ? (int)$body['katalog'] : (int)$p['katalog'];

        if (!$nama || mb_strlen($nama) > 200 || $harga <= 0 || $harga > 100000000) {
            jsonResponse(['ok' => false, 'msg' => 'Nama produk dan harga harus valid'], 400);
        }
        if ($stok < 0 || $stok > 100000) {
            jsonResponse(['ok' => false, 'msg' => 'Stok harus 0 atau lebih'], 400);
        }
        if (!in_array($kat, KAT_VALID, true)) {
            jsonResponse(['ok' => false, 'msg' => 'Kategori produk tidak valid'], 400);
        }

        $desk = !empty($p['deskripsi_json']) ? json_decode($p['deskripsi_json'], true) : [];
        if (!is_array($desk)) $desk = [];
        if (isset($body['sub'])) {
            $desk['sub'] = trim($body['sub']);
        }
        $deskJson = json_encode($desk, JSON_UNESCAPED_UNICODE);

        $stmtUp = $pdo->prepare("
            UPDATE products 
            SET nama = ?, harga = ?, stok = ?, kat = ?, titik_cod = ?, emoji = ?, flag = ?, katalog = ?, deskripsi_json = ?
            WHERE id = ?
        ");
        $stmtUp->execute([$nama, $harga, $stok, $kat, $titik_cod, $emoji, $flag, $katalog, $deskJson, $id]);

        jsonResponse(['ok' => true, 'msg' => 'Produk berhasil diperbarui']);
        break;

    case 'DELETE':
        // Hapus Produk
        $user = requireRole(['penjual', 'admin']);
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) {
            $body = getJsonInput();
            $id = (int)($body['id'] ?? 0);
        }

        if (!$id) {
            jsonResponse(['ok' => false, 'msg' => 'ID produk wajib disertakan'], 400);
        }

        $stmtCheck = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmtCheck->execute([$id]);
        $p = $stmtCheck->fetch();
        if (!$p) {
            jsonResponse(['ok' => false, 'msg' => 'Produk tidak ditemukan'], 404);
        }

        if ($user['role'] !== 'admin' && (int)$p['seller_id'] !== currentSellerId($pdo, $user)) {
            jsonResponse(['ok' => false, 'msg' => 'Anda tidak memiliki hak akses menghapus produk ini'], 403);
        }

        // SOFT DELETE: jangan DELETE fisik karena FK ON DELETE CASCADE akan ikut
        // menghapus order_items & reviews (riwayat transaksi pembeli + laporan keuangan).
        $stmtDel = $pdo->prepare("UPDATE products SET is_active = 0, katalog = 0 WHERE id = ?");
        $stmtDel->execute([$id]);

        jsonResponse(['ok' => true, 'msg' => 'Produk berhasil dihapus']);
        break;

    default:
        jsonResponse(['ok' => false, 'msg' => 'Metode HTTP tidak didukung'], 405);
        break;
}
