<?php
/**
 * api/orders.php
 * Endpoint Pesanan KampusMart:
 * - POST            : Checkout (khusus PEMBELI). Validasi qty, stok, toko terverifikasi, titik COD,
 *                     bukti bayar; pecah 1 order per penjual; potong stok; semua dalam 1 transaksi DB.
 * - GET             : Riwayat pesanan (pembeli / penjual / admin).
 * - POST ?action=status / PUT : Ubah status pesanan lewat STATE MACHINE (Selesai hanya oleh penjual/admin):
 *     Menunggu Konfirmasi / Menunggu Verifikasi Bayar -> Diproses -> Siap Diambil -> Selesai
 *     (dari status mana pun yang belum final -> Dibatalkan, stok otomatis dikembalikan)
 *   Saat Selesai: pemasukan dicatat otomatis ke financial_records (tepat satu kali).
 * - Pesanan yang tidak dikonfirmasi penjual dalam ORDER_PENDING_TTL_HOURS jam dibatalkan otomatis
 *   (dijalankan "lazy" tiap ada request, tanpa cron).
 */

require_once __DIR__ . '/config/db.php';

const ORDER_PENDING_TTL_HOURS = 24;
const MAX_QTY_PER_ITEM = 99;
const METODE_COD = 'Tunai saat Ketemu (COD)';
const METODE_TRANSFER = 'Transfer / QRIS';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

switch ($method) {
    case 'GET':
        // Ambil riwayat pesanan (Pembeli atau Penjual)
        $user = requireAuth();
        expireStaleOrders($pdo);

        if ($user['role'] === 'penjual') {
            $sellerId = currentSellerId($pdo, $user);

            $stmt = $pdo->prepare("
                SELECT o.*, u.nama AS pembeli_nama, u.nim AS pembeli_nim, s.nama_toko
                FROM orders o
                JOIN users u ON u.id = o.buyer_id
                JOIN sellers s ON s.id = o.seller_id
                WHERE o.seller_id = ?
                ORDER BY o.id DESC
            ");
            $stmt->execute([$sellerId]);
        } elseif ($user['role'] === 'admin') {
            $stmt = $pdo->query("
                SELECT o.*, u.nama AS pembeli_nama, u.nim AS pembeli_nim, s.nama_toko
                FROM orders o
                JOIN users u ON u.id = o.buyer_id
                JOIN sellers s ON s.id = o.seller_id
                ORDER BY o.id DESC
            ");
        } else {
            $stmt = $pdo->prepare("
                SELECT o.*, s.nama_toko
                FROM orders o
                JOIN sellers s ON s.id = o.seller_id
                WHERE o.buyer_id = ?
                ORDER BY o.id DESC
            ");
            $stmt->execute([$user['id']]);
        }

        $orderRows = $stmt->fetchAll();
        $orders = [];

        foreach ($orderRows as $o) {
            $stmtItems = $pdo->prepare("
                SELECT oi.*, p.gambar_produk, p.emoji, r.rating AS ulasan_rating, r.teks AS ulasan_teks
                FROM order_items oi
                LEFT JOIN products p ON p.id = oi.product_id
                LEFT JOIN reviews r ON r.order_item_id = oi.id
                WHERE oi.order_id = ?
            ");
            $stmtItems->execute([$o['id']]);
            $itemRows = $stmtItems->fetchAll();

            $items = [];
            foreach ($itemRows as $it) {
                $itemObj = [
                    'id' => (int)$it['id'],
                    'pid' => (int)$it['product_id'],
                    'nama' => $it['nama_produk'],
                    'penjual' => $it['penjual_nama'],
                    'tipe' => $it['tipe_badge'],
                    'varian' => $it['varian'] ?: '',
                    'qty' => (int)$it['qty'],
                    'harga' => (int)$it['harga'],
                    'gambar_produk' => $it['gambar_produk'] ?? '',
                    'emoji' => $it['emoji'] ?: '📦'
                ];
                if (!empty($it['ulasan_rating'])) {
                    $itemObj['ulasan'] = [
                        'rating' => (int)$it['ulasan_rating'],
                        'teks' => $it['ulasan_teks']
                    ];
                }
                $items[] = $itemObj;
            }

            $ts = strtotime($o['created_at']);
            $months = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
            $waktuFormatted = date('j', $ts) . ' ' . $months[(int)date('n', $ts)] . ' ' . date('Y, H:i', $ts) . ' WIB';

            $orders[] = [
                'id' => $o['order_code'],
                'order_db_id' => (int)$o['id'],
                'waktu' => $waktuFormatted,
                'created_at' => $o['created_at'],
                'metode' => $o['metode'],
                'status' => $o['status'],
                'titik' => $o['titik_ambil'],
                'jadwal' => $o['jadwal'],
                'catatan_janjian' => $o['catatan_janjian'] ?? '',
                'bukti_bayar' => $o['bukti_bayar'] ?? '',
                'total' => (int)$o['total'],
                'diskon' => (int)$o['diskon'],
                'voucher' => $o['voucher_kode'],
                'alasan_batal' => $o['cancel_reason'] ?? '',
                'pembeli_nama' => $o['pembeli_nama'] ?? '',
                'items' => $items
            ];
        }

        jsonResponse(['ok' => true, 'data' => $orders]);
        break;

    case 'POST':
        $isMultipart = !empty($_POST) || !empty($_FILES);
        $body = $isMultipart ? $_POST : getJsonInput();

        if ($action === 'status' || (isset($body['action']) && $body['action'] === 'status')) {
            handleStatusUpdate($pdo, $body);
            exit;
        }

        // ================= CHECKOUT PESANAN =================
        // Hanya PEMBELI. Penjual/admin tidak boleh checkout (mencegah beli produk sendiri,
        // pemasukan fiktif, dan ulasan palsu).
        $user = requireRole(['pembeli']);
        $buyerId = (int)$user['id'];
        expireStaleOrders($pdo);

        $metodeRaw = trim($body['metode'] ?? '');
        $isTransfer = (stripos($metodeRaw, 'transfer') !== false || stripos($metodeRaw, 'qris') !== false);
        $metode = $isTransfer ? METODE_TRANSFER : METODE_COD;   // whitelist, bukan teks bebas dari klien

        $titikPilihan = trim($body['titik_ambil'] ?? ($body['titik'] ?? ''));
        $jadwal = mb_substr(trim($body['jadwal'] ?? '12.00–14.00 WIB'), 0, 100);
        $catatanJanjian = mb_substr(trim($body['catatan_janjian'] ?? ''), 0, 500);
        $voucher = trim($body['voucher'] ?? '');

        $itemsRaw = $body['items'] ?? [];
        $itemsIn = is_string($itemsRaw) ? json_decode($itemsRaw, true) : $itemsRaw;

        $codPerSellerRaw = $body['cod_per_seller'] ?? null;
        $codPerSeller = is_string($codPerSellerRaw) ? json_decode($codPerSellerRaw, true) : (is_array($codPerSellerRaw) ? $codPerSellerRaw : []);
        if (!is_array($codPerSeller)) $codPerSeller = [];

        // --- Validasi item SEBELUM menyentuh file/DB: pid > 0, qty bilangan bulat 1..MAX ---
        if (empty($itemsIn) || !is_array($itemsIn)) {
            jsonResponse(['ok' => false, 'msg' => 'Keranjang kosong atau belum ada produk yang dipilih'], 400);
        }
        $items = [];
        foreach ($itemsIn as $it) {
            if (!is_array($it)) {
                jsonResponse(['ok' => false, 'msg' => 'Format item pesanan tidak valid'], 400);
            }
            if (!isset($it['qty']) || !is_numeric($it['qty']) || (int)$it['qty'] != (float)$it['qty']) {
                jsonResponse(['ok' => false, 'msg' => 'Jumlah produk harus berupa bilangan bulat positif'], 400);
            }
            $pid = (int)($it['pid'] ?? 0);
            $qty = (int)$it['qty'];
            if ($pid <= 0 || $qty < 1 || $qty > MAX_QTY_PER_ITEM) {
                jsonResponse(['ok' => false, 'msg' => 'Jumlah produk harus antara 1 dan ' . MAX_QTY_PER_ITEM], 400);
            }
            $it['pid'] = $pid;
            $it['qty'] = $qty;
            $items[] = $it;
        }

        // --- Bukti bayar: HANYA dari file upload, wajib untuk Transfer/QRIS ---
        $buktiBayar = '';
        if (isset($_FILES['bukti_bayar']) && $_FILES['bukti_bayar']['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES['bukti_bayar'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                jsonResponse(['ok' => false, 'msg' => 'Gagal mengunggah bukti pembayaran'], 400);
            }
            if ($file['size'] > 5 * 1024 * 1024) {
                jsonResponse(['ok' => false, 'msg' => 'Ukuran file bukti bayar maksimal 5 MB'], 400);
            }

            // Cek isi file sebenarnya (bukan hanya ekstensi dari klien)
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);
            $mimeToExt = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'application/pdf' => 'pdf',
            ];
            if (!isset($mimeToExt[$mime])) {
                jsonResponse(['ok' => false, 'msg' => 'Format bukti bayar harus JPG, PNG, WEBP, atau PDF'], 400);
            }

            $uploadDir = dirname(__DIR__) . '/uploads/payments';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0775, true);
            }
            // Pastikan folder upload tidak bisa mengeksekusi PHP
            $ht = $uploadDir . '/.htaccess';
            if (!file_exists($ht)) {
                file_put_contents($ht, "<IfModule mod_php.c>\n  php_flag engine off\n</IfModule>\n<IfModule mod_php8.c>\n  php_flag engine off\n</IfModule>\n<FilesMatch \"\\.(php|phtml|phar)$\">\n  Require all denied\n</FilesMatch>\n");
            }

            $filename = 'pay_' . $buyerId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $mimeToExt[$mime];
            if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $filename)) {
                jsonResponse(['ok' => false, 'msg' => 'Gagal menyimpan file bukti bayar ke server'], 500);
            }
            $buktiBayar = 'uploads/payments/' . $filename;
        }
        if ($isTransfer && $buktiBayar === '') {
            jsonResponse(['ok' => false, 'msg' => 'Bukti pembayaran wajib diunggah untuk metode Transfer / QRIS'], 400);
        }

        // Titik COD resmi kampus (untuk validasi titik pengambilan)
        $campusPoints = [];
        foreach ($pdo->query("SELECT nama_titik, label FROM cod_points WHERE is_active = 1")->fetchAll() as $cp) {
            $campusPoints[] = $cp['nama_titik'];
            $campusPoints[] = $cp['label'];
        }

        $pdo->beginTransaction();
        try {
            // 1. Kunci row produk (cegah oversell) + ambil status toko
            $productIds = array_values(array_unique(array_map(function ($i) { return $i['pid']; }, $items)));
            $inQuery = implode(',', array_fill(0, count($productIds), '?'));
            $stmtLock = $pdo->prepare("
                SELECT p.*, s.id AS s_id, s.nama_toko, s.tipe AS s_tipe, s.is_verified AS s_verified, s.opsi_cod AS s_opsi_cod
                FROM products p
                JOIN sellers s ON s.id = p.seller_id
                WHERE p.id IN ($inQuery)
                FOR UPDATE
            ");
            $stmtLock->execute($productIds);
            $lockedProducts = [];
            while ($row = $stmtLock->fetch()) {
                $lockedProducts[(int)$row['id']] = $row;
            }

            // 2. Validasi produk aktif, toko terverifikasi, dan stok (total qty per produk)
            $qtyNeeded = [];
            foreach ($items as $item) {
                $qtyNeeded[$item['pid']] = ($qtyNeeded[$item['pid']] ?? 0) + $item['qty'];
            }
            foreach ($qtyNeeded as $pid => $reqQty) {
                if (!isset($lockedProducts[$pid])) {
                    throw new UserFacingException("Produk dengan ID {$pid} tidak ditemukan");
                }
                $lp = $lockedProducts[$pid];
                if ((int)$lp['is_active'] !== 1) {
                    throw new UserFacingException("Produk '{$lp['nama']}' sudah tidak dijual");
                }
                if ((int)$lp['s_verified'] !== 1) {
                    throw new UserFacingException("Toko '{$lp['nama_toko']}' belum terverifikasi sehingga belum dapat menerima pesanan");
                }
                if ((int)$lp['stok'] < $reqQty) {
                    throw new UserFacingException("Stok untuk produk '{$lp['nama']}' tidak mencukupi (sisa {$lp['stok']})");
                }
            }

            // 3. Kelompokkan per penjual (1 order per penjual)
            $itemsBySeller = [];
            foreach ($items as $item) {
                $prod = $lockedProducts[$item['pid']];
                $itemsBySeller[(int)$prod['seller_id']][] = ['product' => $prod, 'item' => $item];
            }

            // 4. Voucher: KAMPUSHEMAT hanya sekali per pembeli (pesanan batal tidak dihitung)
            $voucherDiscountRemaining = 0;
            if ($voucher === 'KAMPUSHEMAT') {
                $stV = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE buyer_id = ? AND voucher_kode = 'KAMPUSHEMAT' AND status <> 'Dibatalkan'");
                $stV->execute([$buyerId]);
                if ((int)$stV->fetchColumn() > 0) {
                    throw new UserFacingException('Voucher KAMPUSHEMAT sudah pernah Anda gunakan');
                }
                $voucherDiscountRemaining = 10000;
            }

            $createdOrderCodes = [];
            $firstOrderCode = '';
            $initialStatus = $isTransfer ? 'Menunggu Verifikasi Bayar' : 'Menunggu Konfirmasi';

            $stmtOrder = $pdo->prepare("
                INSERT INTO orders (order_code, buyer_id, seller_id, metode, status, titik_ambil, jadwal, catatan_janjian, bukti_bayar, total, voucher_kode, diskon)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtSetCode = $pdo->prepare("UPDATE orders SET order_code = ? WHERE id = ?");
            $stmtItemInsert = $pdo->prepare("
                INSERT INTO order_items (order_id, product_id, nama_produk, penjual_nama, tipe_badge, varian, qty, harga)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtStockDec = $pdo->prepare("UPDATE products SET stok = stok - ? WHERE id = ? AND stok >= ?");

            foreach ($itemsBySeller as $sId => $group) {
                $subtotal = 0;
                $titikList = [];
                foreach ($group as $g) {
                    $subtotal += ((int)$g['product']['harga'] * $g['item']['qty']);
                    $titikList[] = $g['product']['titik_cod'];
                }

                // Titik & jadwal: harus salah satu opsi COD penjual atau titik resmi kampus
                $sellerCod = $codPerSeller[(string)$sId] ?? null;
                $titikAmbil = ($sellerCod && !empty($sellerCod['titik'])) ? trim($sellerCod['titik'])
                    : ($titikPilihan ?: $titikList[0]);
                $jadwalAmbil = ($sellerCod && !empty($sellerCod['jam'])) ? mb_substr(trim($sellerCod['jam']), 0, 100) : $jadwal;

                $allowedTitik = $campusPoints;
                $opsi = json_decode($group[0]['product']['s_opsi_cod'] ?? '[]', true);
                if (is_array($opsi)) {
                    foreach ($opsi as $o) {
                        if (!empty($o['titik'])) $allowedTitik[] = $o['titik'];
                    }
                }
                if (!in_array($titikAmbil, $allowedTitik, true)) {
                    throw new UserFacingException("Titik pengambilan tidak valid untuk toko '{$group[0]['product']['nama_toko']}'");
                }

                $orderDiskon = 0;
                if ($voucherDiscountRemaining > 0) {
                    $orderDiskon = min($voucherDiscountRemaining, $subtotal);
                    $voucherDiscountRemaining -= $orderDiskon;
                }
                $orderTotal = max(0, $subtotal - $orderDiskon);

                // Kode sementara dulu, lalu KM-(1000+id): bebas tabrakan walau checkout bersamaan
                $tmpCode = 'TMP' . bin2hex(random_bytes(8));
                $stmtOrder->execute([
                    $tmpCode, $buyerId, $sId, $metode, $initialStatus, $titikAmbil, $jadwalAmbil,
                    $catatanJanjian, $buktiBayar ?: null, $orderTotal, $orderDiskon > 0 ? $voucher : null, $orderDiskon
                ]);
                $orderDbId = (int)$pdo->lastInsertId();
                $orderCode = 'KM-' . (1000 + $orderDbId);
                $stmtSetCode->execute([$orderCode, $orderDbId]);
                if (!$firstOrderCode) $firstOrderCode = $orderCode;
                $createdOrderCodes[] = $orderCode;

                foreach ($group as $g) {
                    $p = $g['product'];
                    $it = $g['item'];
                    $qty = $it['qty'];

                    $varParts = [];
                    if (!empty($it['ukuran'])) $varParts[] = 'Ukuran: ' . mb_substr((string)$it['ukuran'], 0, 30);
                    if (!empty($it['warna'])) $varParts[] = 'Warna: ' . mb_substr((string)$it['warna'], 0, 30);
                    if (!empty($it['varian'])) $varParts[] = mb_substr((string)$it['varian'], 0, 100);
                    $varParts[] = 'Jumlah: ' . $qty . ' pcs';

                    $stmtItemInsert->execute([
                        $orderDbId, $p['id'], $p['nama'], $p['nama_toko'], $p['tipe_badge'],
                        implode(' • ', $varParts), $qty, $p['harga']
                    ]);

                    $stmtStockDec->execute([$qty, $p['id'], $qty]);
                    if ($stmtStockDec->rowCount() !== 1) {
                        throw new UserFacingException("Stok untuk produk '{$p['nama']}' tidak mencukupi");
                    }
                }
            }

            $pdo->commit();

            jsonResponse([
                'ok' => true,
                'msg' => 'Pesanan berhasil dibuat',
                'id' => $firstOrderCode,
                'orders' => $createdOrderCodes
            ]);

        } catch (UserFacingException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($buktiBayar) @unlink(dirname(__DIR__) . '/' . $buktiBayar);
            jsonResponse(['ok' => false, 'msg' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($buktiBayar) @unlink(dirname(__DIR__) . '/' . $buktiBayar);
            error_log('[KampusMart] checkout: ' . $e->getMessage());
            jsonResponse(['ok' => false, 'msg' => 'Terjadi kesalahan saat membuat pesanan. Coba lagi.'], 500);
        }
        break;

    case 'PUT':
        $body = getJsonInput();
        handleStatusUpdate($pdo, $body);
        break;

    default:
        jsonResponse(['ok' => false, 'msg' => 'Metode HTTP tidak didukung'], 405);
        break;
}

/**
 * Batalkan pesanan + kembalikan stok. Aman dipanggil dari dalam / luar transaksi.
 * Return true jika benar-benar dibatalkan, false jika status sudah final.
 */
function cancelOrderAndRestock(PDO $pdo, int $orderId, string $reason): bool {
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT status FROM orders WHERE id = ? FOR UPDATE");
        $st->execute([$orderId]);
        $cur = $st->fetchColumn();

        $cancellable = ['Menunggu Konfirmasi', 'Menunggu Verifikasi Bayar', 'Diproses', 'Siap Diambil'];
        if (!in_array($cur, $cancellable, true)) {
            if ($own) $pdo->rollBack();
            return false;
        }

        $stItems = $pdo->prepare("SELECT product_id, qty FROM order_items WHERE order_id = ?");
        $stItems->execute([$orderId]);
        $restock = $pdo->prepare("UPDATE products SET stok = stok + ? WHERE id = ?");
        foreach ($stItems->fetchAll() as $it) {
            $restock->execute([(int)$it['qty'], (int)$it['product_id']]);
        }

        $up = $pdo->prepare("UPDATE orders SET status = 'Dibatalkan', cancel_reason = ? WHERE id = ?");
        $up->execute([mb_substr($reason, 0, 255), $orderId]);

        if ($own) $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * Batalkan otomatis pesanan yang menggantung (belum dikonfirmasi penjual) > TTL jam.
 */
function expireStaleOrders(PDO $pdo): void {
    try {
        $ttl = (int)ORDER_PENDING_TTL_HOURS;
        $ids = $pdo->query("
            SELECT id FROM orders
            WHERE status IN ('Menunggu Konfirmasi', 'Menunggu Verifikasi Bayar')
              AND created_at < (NOW() - INTERVAL {$ttl} HOUR)
            LIMIT 50
        ")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            cancelOrderAndRestock($pdo, (int)$id, "Dibatalkan otomatis: tidak dikonfirmasi penjual dalam {$ttl} jam");
        }
    } catch (Throwable $e) {
        error_log('[KampusMart] expireStaleOrders: ' . $e->getMessage());
    }
}

/**
 * Update status pesanan dengan state machine + cek kepemilikan + pencatatan keuangan otomatis
 */
function handleStatusUpdate(PDO $pdo, array $body) {
    $user = requireRole(['penjual', 'admin', 'pembeli']);
    $orderCode = trim($body['id'] ?? ($_GET['id'] ?? ''));
    $status = trim($body['status'] ?? '');
    $alasan = trim($body['alasan'] ?? '');

    // Transisi yang diizinkan (Selesai & Dibatalkan = status final)
    $transitions = [
        'Menunggu Konfirmasi'       => ['Diproses', 'Dibatalkan'],
        'Menunggu Verifikasi Bayar' => ['Diproses', 'Dibatalkan'],
        'Diproses'                  => ['Siap Diambil', 'Dibatalkan'],
        'Siap Diambil'              => ['Selesai', 'Dibatalkan'],
        'Selesai'                   => [],
        'Dibatalkan'                => [],
    ];
    if (!array_key_exists($status, $transitions)) {
        jsonResponse(['ok' => false, 'msg' => 'Status tidak valid'], 400);
    }

    $pdo->beginTransaction();
    try {
        // Kunci baris pesanan agar dua request bersamaan tidak saling menimpa
        $stmt = $pdo->prepare("SELECT * FROM orders WHERE order_code = ? FOR UPDATE");
        $stmt->execute([$orderCode]);
        $order = $stmt->fetch();

        if (!$order) {
            $pdo->rollBack();
            jsonResponse(['ok' => false, 'msg' => 'Pesanan tidak ditemukan'], 404);
        }

        $orderDbId = (int)$order['id'];
        $sellerId = (int)$order['seller_id'];
        $current = $order['status'];

        // --- Otorisasi per peran (fail-closed) ---
        if ($user['role'] === 'pembeli') {
            if ((int)$user['id'] !== (int)$order['buyer_id']) {
                $pdo->rollBack();
                jsonResponse(['ok' => false, 'msg' => 'Ini bukan pesanan Anda'], 403);
            }
            $pending = ['Menunggu Konfirmasi', 'Menunggu Verifikasi Bayar'];
            // Sesuai Sequence Diagram: yang menandai SELESAI adalah penjual (setelah serah terima).
            $boleh = ($status === 'Dibatalkan' && in_array($current, $pending, true));
            if (!$boleh) {
                $pdo->rollBack();
                jsonResponse(['ok' => false, 'msg' => 'Pembeli hanya dapat membatalkan pesanan yang belum diproses. Penjual yang menandai pesanan selesai setelah serah terima.'], 403);
            }
        } elseif ($user['role'] === 'penjual') {
            if (currentSellerId($pdo, $user) !== $sellerId) {
                $pdo->rollBack();
                jsonResponse(['ok' => false, 'msg' => 'Anda bukan pemilik toko untuk pesanan ini'], 403);
            }
        }
        // admin: boleh (mis. menyelesaikan sengketa) tetapi tetap lewat state machine

        // --- State machine ---
        if (!in_array($status, $transitions[$current] ?? [], true)) {
            $pdo->rollBack();
            jsonResponse(['ok' => false, 'msg' => "Perubahan status dari '{$current}' ke '{$status}' tidak diizinkan"], 409);
        }

        // Transfer/QRIS tidak boleh diproses tanpa bukti bayar
        if ($status === 'Diproses' && $order['metode'] === METODE_TRANSFER && empty($order['bukti_bayar'])) {
            $pdo->rollBack();
            jsonResponse(['ok' => false, 'msg' => 'Bukti pembayaran belum ada, pesanan belum bisa diproses'], 400);
        }

        if ($status === 'Dibatalkan') {
            $siapa = ['pembeli' => 'pembeli', 'penjual' => 'penjual', 'admin' => 'admin'][$user['role']];
            $reason = "Dibatalkan oleh {$siapa}" . ($alasan !== '' ? ': ' . $alasan : '');
            cancelOrderAndRestock($pdo, $orderDbId, $reason);   // stok kembali otomatis
        } else {
            $pdo->prepare("UPDATE orders SET status = ? WHERE id = ? AND seller_id = ?")->execute([$status, $orderDbId, $sellerId]);
        }

        // Selesai -> catat pemasukan tepat satu kali (dijaga juga UNIQUE uq_fin_order)
        if ($status === 'Selesai') {
            $stmtCekFin = $pdo->prepare("SELECT id FROM financial_records WHERE order_id = ?");
            $stmtCekFin->execute([$orderDbId]);
            if (!$stmtCekFin->fetch()) {
                $ket = "Pendapatan Pesanan " . $order['order_code'] . " selesai diserahterimakan";
                $pdo->prepare("
                    INSERT INTO financial_records (seller_id, order_id, tipe, nominal, keterangan, tanggal)
                    VALUES (?, ?, 'Pemasukan', ?, ?, NOW())
                ")->execute([$sellerId, $orderDbId, (int)$order['total'], $ket]);
            }
        }

        $pdo->commit();
        jsonResponse(['ok' => true, 'msg' => "Status pesanan berhasil diperbarui menjadi {$status}"]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[KampusMart] status update: ' . $e->getMessage());
        jsonResponse(['ok' => false, 'msg' => 'Gagal memperbarui status pesanan'], 500);
    }
}
