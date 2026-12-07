<?php
/**
 * api/finance.php
 * Endpoint Catatan Keuangan Penjual:
 * - GET : Ringkasan pemasukan/pengeluaran & daftar mutasi keuangan per penjual (Laporan keuangan)
 * - POST: Catat keuangan MANUAL (pemasukan/pengeluaran di luar pesanan) - use case "Catat keuangan"
 */

require_once __DIR__ . '/config/db.php';

$user = requireRole(['penjual', 'admin']);
$method = $_SERVER['REQUEST_METHOD'];

if (!in_array($method, ['GET', 'POST'], true)) {
    jsonResponse(['ok' => false, 'msg' => 'Metode tidak diizinkan'], 405);
}

$sellerId = ($user['role'] === 'penjual') ? currentSellerId($pdo, $user) : 0;

if ($user['role'] === 'admin' && isset($_GET['seller_id'])) {
    $sellerId = (int)$_GET['seller_id'];
}

if (!$sellerId) {
    jsonResponse(['ok' => false, 'msg' => 'Toko penjual tidak ditemukan'], 404);
}

// ---------- POST: catat keuangan manual (hanya pemilik toko) ----------
if ($method === 'POST') {
    if ($user['role'] !== 'penjual') {
        jsonResponse(['ok' => false, 'msg' => 'Hanya penjual yang dapat mencatat keuangan toko'], 403);
    }
    $body = getJsonInput();
    $tipe = trim($body['tipe'] ?? '');
    $nominal = (int)($body['nominal'] ?? 0);
    $ket = trim($body['keterangan'] ?? '');
    $tanggal = trim($body['tanggal'] ?? '');

    if (!in_array($tipe, ['Pemasukan', 'Pengeluaran'], true)) {
        jsonResponse(['ok' => false, 'msg' => 'Jenis catatan harus Pemasukan atau Pengeluaran'], 400);
    }
    if ($nominal <= 0 || $nominal > 1000000000) {
        jsonResponse(['ok' => false, 'msg' => 'Nominal harus lebih dari 0'], 400);
    }
    if ($ket === '' || mb_strlen($ket) > 255) {
        jsonResponse(['ok' => false, 'msg' => 'Keterangan wajib diisi (maks 255 karakter)'], 400);
    }
    $ts = $tanggal !== '' ? strtotime($tanggal) : time();
    if (!$ts) {
        jsonResponse(['ok' => false, 'msg' => 'Format tanggal tidak valid'], 400);
    }

    $ins = $pdo->prepare("
        INSERT INTO financial_records (seller_id, order_id, tipe, nominal, keterangan, tanggal)
        VALUES (?, NULL, ?, ?, ?, ?)
    ");
    $ins->execute([$sellerId, $tipe, $nominal, $ket, date('Y-m-d H:i:s', $ts)]);
    jsonResponse(['ok' => true, 'msg' => 'Catatan keuangan tersimpan', 'id' => (int)$pdo->lastInsertId()]);
}

// Ambil riwayat keuangan
$stmt = $pdo->prepare("
    SELECT f.*, o.order_code
    FROM financial_records f
    LEFT JOIN orders o ON o.id = f.order_id
    WHERE f.seller_id = ?
    ORDER BY f.id DESC
");
$stmt->execute([$sellerId]);
$records = $stmt->fetchAll();

$totalPemasukan = 0;
$totalPengeluaran = 0;

$formattedRecords = [];
foreach ($records as $r) {
    $nom = (int)$r['nominal'];
    if ($r['tipe'] === 'Pemasukan') {
        $totalPemasukan += $nom;
    } else {
        $totalPengeluaran += $nom;
    }

    $ts = strtotime($r['tanggal']);
    $months = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $tglFormatted = date('j', $ts) . ' ' . $months[(int)date('n', $ts)] . ' ' . date('Y, H:i', $ts) . ' WIB';

    $formattedRecords[] = [
        'id' => (int)$r['id'],
        'order_code' => $r['order_code'] ?? 'Manual',
        'tipe' => $r['tipe'],
        'nominal' => $nom,
        'keterangan' => $r['keterangan'],
        'tanggal' => $tglFormatted
    ];
}

// Info ringkas pesanan Selesai (hanya informasi; sumber kebenaran pemasukan = financial_records)
$stmtOrdersSum = $pdo->prepare("SELECT COALESCE(SUM(total), 0) AS total_selesai, COUNT(*) AS count_selesai FROM orders WHERE seller_id = ? AND status = 'Selesai'");
$stmtOrdersSum->execute([$sellerId]);
$orderSummary = $stmtOrdersSum->fetch();
$totalOrdersSelesai = (int)($orderSummary['total_selesai'] ?? 0);
$countOrdersSelesai = (int)($orderSummary['count_selesai'] ?? 0);

jsonResponse([
    'ok' => true,
    'data' => [
        'total_pemasukan' => $totalPemasukan,
        'total_orders_selesai' => $totalOrdersSelesai,
        'count_orders_selesai' => $countOrdersSelesai,
        'total_pengeluaran' => $totalPengeluaran,
        'saldo_bersih' => ($totalPemasukan - $totalPengeluaran),
        'transaksi' => $formattedRecords
    ]
]);
