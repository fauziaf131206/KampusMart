<?php
/**
 * api/admin.php
 * Endpoint Khusus Admin KampusMart:
 * - GET: Daftar penjual (sellers), daftar semua ulasan (reviews), statistik sistem
 * - POST: Verifikasi / non-aktifkan toko penjual (is_verified)
 */

require_once __DIR__ . '/config/db.php';

$user = requireRole(['admin']);
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

switch ($method) {
    case 'GET':
        if ($action === 'sellers') {
            $stmt = $pdo->query("
                SELECT s.*, u.nama AS user_nama, u.nim AS user_nim,
                       COUNT(DISTINCT p.id) AS total_produk,
                       COUNT(DISTINCT o.id) AS total_order
                FROM sellers s
                JOIN users u ON u.id = s.user_id
                LEFT JOIN products p ON p.seller_id = s.id
                LEFT JOIN orders o ON o.seller_id = s.id
                GROUP BY s.id
                ORDER BY s.is_verified ASC, s.id DESC
            ");
            jsonResponse(['ok' => true, 'data' => $stmt->fetchAll()]);
        }

        if ($action === 'reviews') {
            $stmt = $pdo->query("
                SELECT r.*, p.nama AS nama_produk, u.nama AS user_nama, s.nama_toko
                FROM reviews r
                JOIN products p ON p.id = r.product_id
                JOIN users u ON u.id = r.user_id
                JOIN sellers s ON s.id = p.seller_id
                ORDER BY r.id DESC
            ");
            jsonResponse(['ok' => true, 'data' => $stmt->fetchAll()]);
        }

        // Default: Ringkasan Admin
        $stmtUsers = $pdo->query("SELECT COUNT(*) as c FROM users");
        $stmtSellers = $pdo->query("SELECT COUNT(*) as c FROM sellers");
        $stmtProducts = $pdo->query("SELECT COUNT(*) as c FROM products");
        $stmtOrders = $pdo->query("SELECT COUNT(*) as c, SUM(total) as rev FROM orders WHERE status = 'Selesai'");
        $orderStat = $stmtOrders->fetch();

        jsonResponse([
            'ok' => true,
            'data' => [
                'total_users' => (int)$stmtUsers->fetch()['c'],
                'total_sellers' => (int)$stmtSellers->fetch()['c'],
                'total_products' => (int)$stmtProducts->fetch()['c'],
                'total_completed_orders' => (int)($orderStat['c'] ?? 0),
                'total_turnover' => (int)($orderStat['rev'] ?? 0)
            ]
        ]);
        break;

    case 'POST':
        $body = getJsonInput();
        $actionPost = $body['action'] ?? $action;

        if ($actionPost === 'verify_seller') {
            $sellerId = (int)($body['seller_id'] ?? 0);
            $isVerified = (isset($body['is_verified']) ? (int)!empty($body['is_verified']) : 1);

            if (!$sellerId) {
                jsonResponse(['ok' => false, 'msg' => 'ID penjual wajib disertakan'], 400);
            }

            $cek = $pdo->prepare("SELECT id FROM sellers WHERE id = ?");
            $cek->execute([$sellerId]);
            if (!$cek->fetch()) {
                jsonResponse(['ok' => false, 'msg' => 'Penjual tidak ditemukan'], 404);
            }

            $stmt = $pdo->prepare("UPDATE sellers SET is_verified = ? WHERE id = ?");
            $stmt->execute([$isVerified, $sellerId]);

            jsonResponse([
                'ok' => true,
                'msg' => $isVerified ? 'Toko penjual berhasil diverifikasi' : 'Verifikasi toko dinonaktifkan'
            ]);
        }

        jsonResponse(['ok' => false, 'msg' => 'Aksi admin tidak valid'], 400);
        break;

    default:
        jsonResponse(['ok' => false, 'msg' => 'Metode HTTP tidak didukung'], 405);
        break;
}
