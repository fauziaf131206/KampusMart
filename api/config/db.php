<?php
/**
 * api/config/db.php
 * Koneksi Database PDO MySQL & Helper Response KampusMart
 */

// Pastikan error/warning PHP tidak tercetak sebagai HTML dan merusak response JSON
ini_set('display_errors', '0');
ini_set('log_errors', '1');

set_exception_handler(function (Throwable $e) {
    error_log('[KampusMart] Uncaught exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode([
        'ok' => false,
        'msg' => 'Terjadi kesalahan pada server. Silakan coba lagi.'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
});

if (session_status() === PHP_SESSION_NONE) {
    // Hardening cookie session: tidak bisa dibaca JS, tidak ikut request lintas-situs
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}

// Konfigurasi Database (Default Laragon/XAMPP: host=127.0.0.1, user=root, pass='')
$host   = 'sql212.infinityfree.com';
$port   = '3306';
$dbname = 'if0_43605454_kampusmart';
$user   = 'if0_43605454';
$pass   = 'PASSWORD_AKUN_INFINITYFREE_KAMU';

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
];

try {
    $pdo = new PDO("mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4", $user, $pass, $options);
} catch (PDOException $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    error_log('[KampusMart] DB connect error: ' . $e->getMessage());
    echo json_encode([
        'ok' => false,
        'msg' => 'Koneksi database gagal. Hubungi administrator.'
    ]);
    exit;
}

/**
 * Helper JSON Response
 */
function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Helper Parse JSON Request Body
 */
function getJsonInput() {
    $content = file_get_contents('php://input');
    if (!$content) {
        return $_POST ?? [];
    }
    $decoded = json_decode($content, true);
    return is_array($decoded) ? $decoded : ($_POST ?? []);
}

/**
 * Helper cek user login
 */
function getAuthUser() {
    if (!isset($_SESSION['user_id'])) {
        return null;
    }
    return [
        'id' => $_SESSION['user_id'],
        'user_uid' => $_SESSION['user_uid'] ?? '',
        'role' => $_SESSION['user_role'] ?? 'pembeli',
        'nama' => $_SESSION['user_nama'] ?? '',
        'seller_id' => $_SESSION['seller_id'] ?? null
    ];
}

/**
 * Helper wajib login
 */
function requireAuth() {
    $user = getAuthUser();
    if (!$user) {
        jsonResponse(['ok' => false, 'msg' => 'Silakan masuk terlebih dahulu'], 401);
    }
    return $user;
}

/**
 * Helper wajib role tertentu
 */
function requireRole($roles = []) {
    $user = requireAuth();
    if (!in_array($user['role'], (array)$roles)) {
        jsonResponse(['ok' => false, 'msg' => 'Akses ditolak: role tidak memiliki wewenang'], 403);
    }
    return $user;
}

/**
 * Helper: ambil seller_id milik user penjual (fail-closed: 0 jika tidak punya toko)
 */
function currentSellerId(PDO $pdo, array $user): int {
    if (!empty($user['seller_id'])) {
        return (int)$user['seller_id'];
    }
    $st = $pdo->prepare("SELECT id FROM sellers WHERE user_id = ?");
    $st->execute([$user['id']]);
    return (int)($st->fetchColumn() ?: 0);
}

/**
 * Helper: wajib penjual yang SUDAH diverifikasi admin. Mengembalikan seller_id.
 */
function requireVerifiedSeller(PDO $pdo, array $user): int {
    $sellerId = currentSellerId($pdo, $user);
    if (!$sellerId) {
        jsonResponse(['ok' => false, 'msg' => 'Akun belum memiliki toko penjual yang terdaftar'], 400);
    }
    $st = $pdo->prepare("SELECT is_verified FROM sellers WHERE id = ?");
    $st->execute([$sellerId]);
    if ((int)$st->fetchColumn() !== 1) {
        jsonResponse([
            'ok' => false,
            'msg' => 'Toko Anda belum diverifikasi admin. Anda belum dapat berjualan.'
        ], 403);
    }
    return $sellerId;
}

/**
 * Exception untuk pesan yang aman ditampilkan ke pengguna (validasi bisnis).
 * Exception lain (PDOException dll) hanya dicatat di log, tidak dibocorkan ke klien.
 */
class UserFacingException extends Exception {}
