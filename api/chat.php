<?php
/**
 * api/chat.php
 * Chat Pembeli <-> Admin (use case "Chat dengan admin" & "Balas chat pembeli").
 * Satu percakapan per pembeli (kolom buyer_id).
 *
 * PEMBELI:
 *   GET  chat.php?after_id=0           -> riwayat percakapan sendiri (pesan admin otomatis ditandai terbaca)
 *   POST chat.php {pesan}              -> kirim pesan ke admin
 * ADMIN:
 *   GET  chat.php?action=threads       -> daftar percakapan (pesan terakhir + jumlah belum dibaca)
 *   GET  chat.php?buyer_id=X&after_id=0-> isi percakapan satu pembeli (pesan pembeli ditandai terbaca)
 *   POST chat.php {buyer_id, pesan}    -> balas pembeli
 * KEDUANYA:
 *   GET  chat.php?action=unread        -> jumlah pesan belum dibaca (untuk badge)
 */

require_once __DIR__ . '/config/db.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$user = requireRole(['pembeli', 'admin']);

function formatMsg(array $m): array {
    return [
        'id' => (int)$m['id'],
        'dari' => $m['sender_role'],          // 'pembeli' | 'admin'
        'pesan' => $m['pesan'],
        'waktu' => $m['waktu'],
        'dibaca' => (int)$m['is_read'] === 1,
    ];
}

function assertRateLimit(PDO $pdo, int $senderId): void {
    $st = $pdo->prepare("SELECT COUNT(*) FROM chats WHERE sender_id = ? AND waktu > (NOW() - INTERVAL 1 MINUTE)");
    $st->execute([$senderId]);
    if ((int)$st->fetchColumn() >= 20) {
        jsonResponse(['ok' => false, 'msg' => 'Terlalu cepat mengirim pesan. Tunggu sebentar.'], 429);
    }
}

function cleanMessage($raw): string {
    $pesan = trim((string)$raw);
    if ($pesan === '') {
        jsonResponse(['ok' => false, 'msg' => 'Pesan tidak boleh kosong'], 400);
    }
    if (mb_strlen($pesan) > 1000) {
        jsonResponse(['ok' => false, 'msg' => 'Pesan maksimal 1000 karakter'], 400);
    }
    return $pesan;
}

if ($method === 'GET' && $action === 'unread') {
    if ($user['role'] === 'admin') {
        $n = $pdo->query("SELECT COUNT(*) FROM chats WHERE sender_role = 'pembeli' AND is_read = 0")->fetchColumn();
    } else {
        $st = $pdo->prepare("SELECT COUNT(*) FROM chats WHERE buyer_id = ? AND sender_role = 'admin' AND is_read = 0");
        $st->execute([$user['id']]);
        $n = $st->fetchColumn();
    }
    jsonResponse(['ok' => true, 'unread' => (int)$n]);
}

if ($method === 'GET' && $user['role'] === 'admin' && $action === 'threads') {
    $rows = $pdo->query("
        SELECT u.id AS buyer_id, u.nama, u.nim,
               (SELECT c2.pesan FROM chats c2 WHERE c2.buyer_id = u.id ORDER BY c2.id DESC LIMIT 1) AS pesan_terakhir,
               (SELECT c3.waktu FROM chats c3 WHERE c3.buyer_id = u.id ORDER BY c3.id DESC LIMIT 1) AS waktu_terakhir,
               (SELECT COUNT(*) FROM chats c4 WHERE c4.buyer_id = u.id AND c4.sender_role = 'pembeli' AND c4.is_read = 0) AS belum_dibaca
        FROM users u
        WHERE u.role = 'pembeli' AND EXISTS (SELECT 1 FROM chats c WHERE c.buyer_id = u.id)
        ORDER BY waktu_terakhir DESC
    ")->fetchAll();
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'buyer_id' => (int)$r['buyer_id'],
            'nama' => $r['nama'],
            'nim' => $r['nim'],
            'pesan_terakhir' => $r['pesan_terakhir'],
            'waktu_terakhir' => $r['waktu_terakhir'],
            'belum_dibaca' => (int)$r['belum_dibaca'],
        ];
    }
    jsonResponse(['ok' => true, 'data' => $out]);
}

if ($method === 'GET') {
    $afterId = (int)($_GET['after_id'] ?? 0);
    if ($user['role'] === 'admin') {
        $buyerId = (int)($_GET['buyer_id'] ?? 0);
        if (!$buyerId) {
            jsonResponse(['ok' => false, 'msg' => 'buyer_id wajib diisi'], 400);
        }
        $readFrom = 'pembeli';   // admin membaca pesan dari pembeli
    } else {
        $buyerId = (int)$user['id'];
        $readFrom = 'admin';     // pembeli membaca pesan dari admin
    }

    $st = $pdo->prepare("SELECT * FROM chats WHERE buyer_id = ? AND id > ? ORDER BY id ASC LIMIT 200");
    $st->execute([$buyerId, $afterId]);
    $msgs = $st->fetchAll();

    $pdo->prepare("UPDATE chats SET is_read = 1 WHERE buyer_id = ? AND sender_role = ? AND is_read = 0")
        ->execute([$buyerId, $readFrom]);

    jsonResponse(['ok' => true, 'data' => array_map('formatMsg', $msgs)]);
}

if ($method === 'POST') {
    $body = getJsonInput();
    $pesan = cleanMessage($body['pesan'] ?? '');
    assertRateLimit($pdo, (int)$user['id']);

    if ($user['role'] === 'admin') {
        $buyerId = (int)($body['buyer_id'] ?? 0);
        $st = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'pembeli'");
        $st->execute([$buyerId]);
        if (!$st->fetch()) {
            jsonResponse(['ok' => false, 'msg' => 'Pembeli tidak ditemukan'], 404);
        }
        $senderRole = 'admin';
    } else {
        $buyerId = (int)$user['id'];
        $senderRole = 'pembeli';
    }

    $pdo->prepare("INSERT INTO chats (buyer_id, sender_id, sender_role, pesan) VALUES (?, ?, ?, ?)")
        ->execute([$buyerId, (int)$user['id'], $senderRole, $pesan]);

    jsonResponse(['ok' => true, 'msg' => 'Pesan terkirim', 'id' => (int)$pdo->lastInsertId()]);
}

jsonResponse(['ok' => false, 'msg' => 'Metode HTTP tidak didukung'], 405);
