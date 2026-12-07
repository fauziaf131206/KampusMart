<?php
/**
 * api/reviews.php
 * Endpoint Ulasan KampusMart:
 * - POST: Simpan ulasan. Syarat: pembeli PEMILIK pesanan, pesanan berstatus Selesai,
 *         1 ulasan per item pesanan, minimal 10 karakter.
 * - PUT : Moderasi ulasan (tampil/sembunyikan) oleh admin. Rating & jumlah ulasan produk dihitung ulang.
 */

require_once __DIR__ . '/config/db.php';

$method = $_SERVER['REQUEST_METHOD'];

/**
 * Hitung ulang rating rata-rata & jumlah ulasan produk (hanya ulasan yang tampil)
 */
function recalcProductRating(PDO $pdo, int $productId): void {
    $stmtCalc = $pdo->prepare("
        SELECT AVG(rating) AS avg_rating, COUNT(id) AS total_rev
        FROM reviews
        WHERE product_id = ? AND is_visible = 1
    ");
    $stmtCalc->execute([$productId]);
    $calc = $stmtCalc->fetch();

    $newCount  = (int)($calc['total_rev'] ?? 0);
    $newRating = $newCount > 0 ? round((float)$calc['avg_rating'], 1) : 5.0;

    $up = $pdo->prepare("UPDATE products SET rating = ?, ulasan_count = ? WHERE id = ?");
    $up->execute([$newRating, $newCount, $productId]);
}

switch ($method) {
    case 'GET':
        // Ambil daftar ulasan & rata-rata rating untuk toko penjual yang sedang login
        $user = requireRole(['penjual', 'admin']);
        $sellerId = currentSellerId($pdo, $user);
        if ($user['role'] === 'admin' && !empty($_GET['seller_id'])) {
            $sellerId = (int)$_GET['seller_id'];
        }
        if (!$sellerId) {
            jsonResponse(['ok' => false, 'msg' => 'Toko penjual tidak ditemukan'], 404);
        }

        $stmtStat = $pdo->prepare("
            SELECT COALESCE(AVG(r.rating), 0) AS avg_rating, COUNT(r.id) AS total_reviews
            FROM reviews r
            JOIN products p ON p.id = r.product_id
            WHERE p.seller_id = ? AND r.is_visible = 1
        ");
        $stmtStat->execute([$sellerId]);
        $stat = $stmtStat->fetch();

        $stmtList = $pdo->prepare("
            SELECT r.id, r.product_id, r.rating, r.teks, r.created_at,
                   p.nama AS nama_produk, p.gambar_produk, p.emoji,
                   u.nama AS pembeli_nama
            FROM reviews r
            JOIN products p ON p.id = r.product_id
            JOIN users u ON u.id = r.user_id
            WHERE p.seller_id = ? AND r.is_visible = 1
            ORDER BY r.created_at DESC
        ");
        $stmtList->execute([$sellerId]);
        $rows = $stmtList->fetchAll();

        $months = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $formatted = array_map(function ($r) use ($months) {
            $ts = strtotime($r['created_at']);
            $tgl = date('j', $ts) . ' ' . $months[(int)date('n', $ts)] . ' ' . date('Y, H:i', $ts) . ' WIB';
            return [
                'id' => (int)$r['id'],
                'product_id' => (int)$r['product_id'],
                'nama_produk' => $r['nama_produk'],
                'gambar_produk' => $r['gambar_produk'] ?? '',
                'emoji' => $r['emoji'] ?: '📦',
                'pembeli_nama' => $r['pembeli_nama'],
                'rating' => (int)$r['rating'],
                'teks' => $r['teks'],
                'tanggal' => $tgl,
            ];
        }, $rows);

        $totalReviews = (int)($stat['total_reviews'] ?? 0);
        $avgRating = $totalReviews > 0 ? round((float)$stat['avg_rating'], 1) : 0.0;

        jsonResponse([
            'ok' => true,
            'data' => [
                'avg_rating' => $avgRating,
                'total_reviews' => $totalReviews,
                'reviews' => $formatted,
            ]
        ]);
        break;

    case 'POST':
        // Hanya PEMBELI yang boleh mengulas
        $user = requireRole(['pembeli']);
        $body = getJsonInput();

        $orderCode   = trim($body['order_code'] ?? ($body['id'] ?? ''));
        $itemIndex   = isset($body['item_index']) ? (int)$body['item_index'] : -1;
        $orderItemId = isset($body['order_item_id']) ? (int)$body['order_item_id'] : 0;
        $rating      = (int)($body['rating'] ?? 0);
        $teks        = trim($body['teks'] ?? '');

        if (mb_strlen($teks) < 10) {
            jsonResponse(['ok' => false, 'msg' => 'Ulasan minimal 10 karakter'], 400);
        }
        if (mb_strlen($teks) > 1000) {
            jsonResponse(['ok' => false, 'msg' => 'Ulasan maksimal 1000 karakter'], 400);
        }
        if ($rating < 1 || $rating > 5) {
            jsonResponse(['ok' => false, 'msg' => 'Rating harus 1 sampai 5'], 400);
        }

        // Ambil order (hanya berdasarkan kode pesanan)
        $stmtOrder = $pdo->prepare("SELECT * FROM orders WHERE order_code = ?");
        $stmtOrder->execute([$orderCode]);
        $order = $stmtOrder->fetch();

        if (!$order) {
            jsonResponse(['ok' => false, 'msg' => 'Pesanan tidak ditemukan'], 404);
        }

        // KEPEMILIKAN: hanya pembeli yang membuat pesanan ini
        if ((int)$order['buyer_id'] !== (int)$user['id']) {
            jsonResponse(['ok' => false, 'msg' => 'Anda hanya dapat mengulas pesanan milik Anda sendiri'], 403);
        }

        if ($order['status'] !== 'Selesai') {
            jsonResponse(['ok' => false, 'msg' => 'Hanya pesanan berstatus Selesai yang dapat diulas'], 400);
        }

        // Cari item yang dimaksud
        $targetItem = null;
        if ($orderItemId > 0) {
            $stmtItem = $pdo->prepare("SELECT * FROM order_items WHERE id = ? AND order_id = ?");
            $stmtItem->execute([$orderItemId, $order['id']]);
            $targetItem = $stmtItem->fetch();
        } elseif ($itemIndex >= 0) {
            $stmtItems = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC");
            $stmtItems->execute([$order['id']]);
            $allItems = $stmtItems->fetchAll();
            if (isset($allItems[$itemIndex])) {
                $targetItem = $allItems[$itemIndex];
            }
        }

        if (!$targetItem) {
            jsonResponse(['ok' => false, 'msg' => 'Item pesanan tidak ditemukan'], 404);
        }

        $pdo->beginTransaction();
        try {
            // Dijaga juga oleh UNIQUE KEY uq_review_item (order_item_id) di database
            $stmtCek = $pdo->prepare("SELECT id FROM reviews WHERE order_item_id = ? FOR UPDATE");
            $stmtCek->execute([$targetItem['id']]);
            if ($stmtCek->fetch()) {
                $pdo->rollBack();
                jsonResponse(['ok' => false, 'msg' => 'Item pesanan ini sudah diulas sebelumnya'], 409);
            }

            $stmtIns = $pdo->prepare("
                INSERT INTO reviews (order_item_id, product_id, user_id, rating, teks, is_visible)
                VALUES (?, ?, ?, ?, ?, 1)
            ");
            $stmtIns->execute([
                $targetItem['id'],
                $targetItem['product_id'],
                $user['id'],
                $rating,
                $teks
            ]);

            recalcProductRating($pdo, (int)$targetItem['product_id']);

            $pdo->commit();
            jsonResponse(['ok' => true, 'msg' => 'Ulasan berhasil disimpan']);

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e->getCode() === '23000') {
                jsonResponse(['ok' => false, 'msg' => 'Item pesanan ini sudah diulas sebelumnya'], 409);
            }
            error_log('[KampusMart] review: ' . $e->getMessage());
            jsonResponse(['ok' => false, 'msg' => 'Gagal menyimpan ulasan'], 500);
        }
        break;

    case 'PUT':
        // Moderasi Ulasan (Admin)
        $user = requireRole(['admin']);
        $body = getJsonInput();
        $id = (int)($body['id'] ?? ($_GET['id'] ?? 0));
        $isVisible = isset($body['is_visible']) ? (int)!empty($body['is_visible']) : 1;

        if (!$id) {
            jsonResponse(['ok' => false, 'msg' => 'ID ulasan wajib disertakan'], 400);
        }

        $stmtRev = $pdo->prepare("SELECT product_id FROM reviews WHERE id = ?");
        $stmtRev->execute([$id]);
        $rev = $stmtRev->fetch();
        if (!$rev) {
            jsonResponse(['ok' => false, 'msg' => 'Ulasan tidak ditemukan'], 404);
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("UPDATE reviews SET is_visible = ? WHERE id = ?");
            $stmt->execute([$isVisible, $id]);

            // Rating & jumlah ulasan produk harus ikut berubah setelah moderasi
            recalcProductRating($pdo, (int)$rev['product_id']);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[KampusMart] moderasi: ' . $e->getMessage());
            jsonResponse(['ok' => false, 'msg' => 'Gagal memperbarui moderasi'], 500);
        }

        jsonResponse(['ok' => true, 'msg' => 'Status moderasi ulasan berhasil diubah']);
        break;

    default:
        jsonResponse(['ok' => false, 'msg' => 'Metode HTTP tidak didukung'], 405);
        break;
}
