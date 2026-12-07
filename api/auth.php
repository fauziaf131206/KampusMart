<?php
/**
 * api/auth.php
 * Endpoint Autentikasi: login, register, logout, me
 */

require_once __DIR__ . '/config/db.php';

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

/**
 * Pembatasan percobaan login: maks 5 gagal / 15 menit per akun, 30 gagal / 15 menit per IP.
 */
function loginBlocked(PDO $pdo, string $ident): bool {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $st = $pdo->prepare("SELECT
        SUM(ident = ?) AS per_akun, SUM(ip = ?) AS per_ip
        FROM login_attempts WHERE waktu > (NOW() - INTERVAL 15 MINUTE)");
    $st->execute([$ident, $ip]);
    $r = $st->fetch();
    return ((int)($r['per_akun'] ?? 0) >= 5) || ((int)($r['per_ip'] ?? 0) >= 30);
}
function loginFail(PDO $pdo, string $ident, string $msg): void {
    $pdo->prepare("INSERT INTO login_attempts (ident, ip) VALUES (?, ?)")
        ->execute([$ident, $_SERVER['REMOTE_ADDR'] ?? '']);
    jsonResponse(['ok' => false, 'msg' => $msg]);
}
function loginClear(PDO $pdo, string $ident): void {
    $pdo->prepare("DELETE FROM login_attempts WHERE ident = ?")->execute([$ident]);
}

switch ($action) {
    case 'me':
        if ($method !== 'GET') {
            jsonResponse(['ok' => false, 'msg' => 'Method tidak diizinkan'], 405);
        }
        $authUser = getAuthUser();
        if (!$authUser) {
            jsonResponse(['ok' => true, 'data' => null]);
        }

        // Ambil info lengkap user
        $stmt = $pdo->prepare("
            SELECT u.id, u.user_uid, u.role, u.nama, u.nim, u.info,
                   s.id AS seller_id, s.tipe AS seller_tipe, s.nama_toko, s.pj, s.kontak, s.lokasi,
                   s.nama_bank, s.no_rekening, s.atas_nama, s.qris_image, s.opsi_cod, s.is_verified
            FROM users u
            LEFT JOIN sellers s ON s.user_id = u.id
            WHERE u.id = ?
        ");
        $stmt->execute([$authUser['id']]);
        $u = $stmt->fetch();

        if (!$u) {
            session_destroy();
            jsonResponse(['ok' => true, 'data' => null]);
        }

        $infoText = $u['info'];
        if ($u['role'] === 'penjual') {
            $infoText = 'Penjual • ' . ($u['pj'] ?: $u['nama']);
        } elseif (!$infoText && $u['nim']) {
            $infoText = 'NIM ' . $u['nim'];
        }

        $opsiCod = [];
        if (!empty($u['opsi_cod'])) {
            $decodedCod = json_decode($u['opsi_cod'], true);
            if (is_array($decodedCod)) {
                $opsiCod = $decodedCod;
            }
        }

        jsonResponse([
            'ok' => true,
            'data' => [
                'id' => $u['user_uid'],
                'user_id' => (int)$u['id'],
                'role' => $u['role'],
                'nama' => $u['nama'],
                'info' => $infoText,
                'nim' => $u['nim'],
                'seller_id' => $u['seller_id'] ? (int)$u['seller_id'] : null,
                'seller_tipe' => $u['seller_tipe'],
                'nama_toko' => $u['nama_toko'],
                'pj' => $u['pj'],
                'kontak' => $u['kontak'],
                'lokasi' => $u['lokasi'],
                'nama_bank' => $u['nama_bank'] ?? '',
                'no_rekening' => $u['no_rekening'] ?? '',
                'atas_nama' => $u['atas_nama'] ?? '',
                'qris_image' => $u['qris_image'] ?? '',
                'opsi_cod' => $opsiCod,
                'is_verified' => $u['is_verified'] !== null ? (int)$u['is_verified'] : 1
            ]
        ]);
        break;

    case 'login':
        if ($method !== 'POST') {
            jsonResponse(['ok' => false, 'msg' => 'Method tidak diizinkan'], 405);
        }
        $body = getJsonInput();
        $role = trim($body['role'] ?? '');
        $sandi = trim($body['sandi'] ?? '');

        if (!$sandi) {
            jsonResponse(['ok' => false, 'msg' => 'Kata sandi wajib diisi']);
        }

        if ($role === 'penjual') {
            $tipe = trim($body['tipe'] ?? '');
            $org = trim($body['org'] ?? '');
            $pj = trim($body['pj'] ?? '');

            if (!$tipe || !$org) {
                jsonResponse(['ok' => false, 'msg' => 'Lengkapi tipe dan delegasi/nama toko']);
            }

            $ident = 'penjual:' . strtolower($tipe . '|' . $org);
            if (loginBlocked($pdo, $ident)) {
                jsonResponse(['ok' => false, 'msg' => 'Terlalu banyak percobaan gagal. Coba lagi dalam 15 menit.'], 429);
            }

            // Cari seller berdasarkan tipe dan nama toko
            $stmt = $pdo->prepare("
                SELECT u.*, s.id AS seller_id, s.pj, s.is_verified, s.nama_toko
                FROM users u
                JOIN sellers s ON s.user_id = u.id
                WHERE u.role = 'penjual' AND s.tipe = ? AND LOWER(s.nama_toko) = LOWER(?)
            ");
            $stmt->execute([$tipe, $org]);
            $u = $stmt->fetch();

            if (!$u || !password_verify($sandi, $u['sandi'])) {
                loginFail($pdo, $ident, 'Data masuk tidak cocok. Periksa lagi atau daftar dulu.');
            }

            if ($pj && strtolower(trim($u['pj'])) !== strtolower($pj)) {
                loginFail($pdo, $ident, 'Nama penanggung jawab tidak sesuai.');
            }
            loginClear($pdo, $ident);

            // Set session (regenerate id agar tidak rentan session fixation)
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$u['id'];
            $_SESSION['user_uid'] = $u['user_uid'];
            $_SESSION['user_role'] = $u['role'];
            $_SESSION['user_nama'] = $u['nama'];
            $_SESSION['seller_id'] = (int)$u['seller_id'];

            jsonResponse(['ok' => true, 'msg' => 'Berhasil masuk', 'is_verified' => (int)$u['is_verified']]);

        } else {
            // Login Pembeli atau Admin via NIM atau username/user_uid
            $nim = trim($body['nim'] ?? ($body['username'] ?? ''));
            if (!$nim) {
                jsonResponse(['ok' => false, 'msg' => ($role === 'admin' ? 'Akun Admin' : 'NIM') . ' wajib diisi']);
            }

            $ident = 'user:' . strtolower($nim);
            if (loginBlocked($pdo, $ident)) {
                jsonResponse(['ok' => false, 'msg' => 'Terlalu banyak percobaan gagal. Coba lagi dalam 15 menit.'], 429);
            }

            $stmt = $pdo->prepare("SELECT * FROM users WHERE nim = ? OR user_uid = ?");
            $stmt->execute([$nim, $nim]);
            $u = $stmt->fetch();

            if (!$u || !password_verify($sandi, $u['sandi'])) {
                loginFail($pdo, $ident, 'Data masuk tidak cocok. Periksa kembali akun dan kata sandi Anda.');
            }
            loginClear($pdo, $ident);

            if ($role === 'admin' && $u['role'] !== 'admin') {
                jsonResponse(['ok' => false, 'msg' => 'Akses ditolak: Akun ini bukan administrator']);
            }

            if ($role === 'pembeli' && $u['role'] === 'admin') {
                jsonResponse(['ok' => false, 'msg' => 'Akun Administrator silakan masuk melalui portal admin terpisah']);
            }
            if ($role === 'pembeli' && $u['role'] === 'penjual') {
                jsonResponse(['ok' => false, 'msg' => 'Akun toko silakan masuk lewat tab Penjual']);
            }

            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$u['id'];
            $_SESSION['user_uid'] = $u['user_uid'];
            $_SESSION['user_role'] = $u['role'];
            $_SESSION['user_nama'] = $u['nama'];

            // Jika dia punya seller_id (misal pernah buka toko)
            $stmtSeller = $pdo->prepare("SELECT id FROM sellers WHERE user_id = ?");
            $stmtSeller->execute([$u['id']]);
            $s = $stmtSeller->fetch();
            $_SESSION['seller_id'] = $s ? (int)$s['id'] : null;

            jsonResponse(['ok' => true, 'msg' => 'Berhasil masuk', 'role' => $u['role']]);
        }
        break;

    case 'register':
        if ($method !== 'POST') {
            jsonResponse(['ok' => false, 'msg' => 'Method tidak diizinkan'], 405);
        }
        $body = getJsonInput();
        $role = trim($body['role'] ?? 'pembeli');
        $sandi = trim($body['sandi'] ?? '');

        if (strlen($sandi) < 6) {
            jsonResponse(['ok' => false, 'msg' => 'Kata sandi minimal 6 karakter']);
        }

        $hashSandi = password_hash($sandi, PASSWORD_BCRYPT);
        $userUid = 'u' . dechex(time()) . bin2hex(random_bytes(2));

        if ($role === 'penjual') {
            $tipe = trim($body['tipe'] ?? '');
            $org = trim($body['org'] ?? '');
            $pj = trim($body['pj'] ?? '');

            if (!$tipe || !$org || !$pj) {
                jsonResponse(['ok' => false, 'msg' => 'Lengkapi semua kolom pendaftaran penjual']);
            }

            // Kategori penjual mapping
            $katPenjual = 'mandiri';
            if (in_array($tipe, ['HIMA', 'BEM', 'MPM'])) {
                $katPenjual = 'ormawa';
            } elseif ($tipe === 'UKM') {
                $katPenjual = 'ukm';
            }

            $namaToko = $org;
            $namaLengkap = ($tipe === 'Personal') ? $org : ($tipe . ' ' . $org);

            // Cek apakah toko sudah terdaftar
            $stmtCheck = $pdo->prepare("
                SELECT s.id FROM sellers s 
                WHERE s.tipe = ? AND LOWER(s.nama_toko) = LOWER(?)
            ");
            $stmtCheck->execute([$tipe, $namaToko]);
            if ($stmtCheck->fetch()) {
                jsonResponse(['ok' => false, 'msg' => 'Toko/Organisasi ini sudah terdaftar. Silakan masuk.']);
            }

            $pdo->beginTransaction();
            try {
                $stmtUser = $pdo->prepare("
                    INSERT INTO users (user_uid, role, nama, nim, info, sandi) 
                    VALUES (?, 'penjual', ?, NULL, ?, ?)
                ");
                $info = 'Penjual • ' . $pj;
                $stmtUser->execute([$userUid, $namaLengkap, $info, $hashSandi]);
                $userId = (int)$pdo->lastInsertId();

                $stmtSeller = $pdo->prepare("
                    INSERT INTO sellers (user_id, tipe, kategori_penjual, nama_toko, pj, is_verified)
                    VALUES (?, ?, ?, ?, ?, 0)
                ");
                $stmtSeller->execute([$userId, $tipe, $katPenjual, $namaToko, $pj]);
                $sellerId = (int)$pdo->lastInsertId();

                $pdo->commit();

                // Set session
                $_SESSION['user_id'] = $userId;
                $_SESSION['user_uid'] = $userUid;
                $_SESSION['user_role'] = 'penjual';
                $_SESSION['user_nama'] = $namaLengkap;
                $_SESSION['seller_id'] = $sellerId;

                jsonResponse([
                    'ok' => true,
                    'msg' => 'Pendaftaran berhasil. Toko Anda menunggu verifikasi admin sebelum dapat berjualan.',
                    'pending_verification' => true
                ]);
            } catch (Exception $e) {
                $pdo->rollBack();
                error_log('[KampusMart] register seller: ' . $e->getMessage());
                jsonResponse(['ok' => false, 'msg' => 'Gagal mendaftar. Coba lagi beberapa saat.'], 500);
            }

        } else {
            // Register Pembeli
            $nama = trim($body['nama'] ?? '');
            $nim = trim($body['nim'] ?? '');

            if (!$nama || !$nim) {
                jsonResponse(['ok' => false, 'msg' => 'Nama lengkap dan NIM wajib diisi']);
            }

            // Cek duplikasi NIM
            $stmtCheck = $pdo->prepare("SELECT id FROM users WHERE nim = ?");
            $stmtCheck->execute([$nim]);
            if ($stmtCheck->fetch()) {
                jsonResponse(['ok' => false, 'msg' => 'NIM ini sudah terdaftar. Silakan masuk.']);
            }

            $stmtUser = $pdo->prepare("
                INSERT INTO users (user_uid, role, nama, nim, info, sandi) 
                VALUES (?, 'pembeli', ?, ?, ?, ?)
            ");
            $info = 'NIM ' . $nim;
            $stmtUser->execute([$userUid, $nama, $nim, $info, $hashSandi]);
            $userId = (int)$pdo->lastInsertId();

            $_SESSION['user_id'] = $userId;
            $_SESSION['user_uid'] = $userUid;
            $_SESSION['user_role'] = 'pembeli';
            $_SESSION['user_nama'] = $nama;
            $_SESSION['seller_id'] = null;

            jsonResponse(['ok' => true, 'msg' => 'Pendaftaran pembeli berhasil']);
        }
        break;

    case 'logout':
        if ($method !== 'POST') {
            jsonResponse(['ok' => false, 'msg' => 'Method tidak diizinkan'], 405);
        }
        session_unset();
        session_destroy();
        jsonResponse(['ok' => true, 'msg' => 'Berhasil keluar']);
        break;

    default:
        jsonResponse(['ok' => false, 'msg' => 'Aksi auth tidak valid'], 400);
        break;
}
