<?php
/**
 * api/seller.php
 * Endpoint Pengaturan Toko Penjual KampusMart:
 * - GET: Ambil pengaturan pembayaran non-tunai & opsi jadwal COD penjual
 * - POST: Simpan pengaturan pembayaran non-tunai (termasuk upload QRIS ke uploads/qris/) & opsi jadwal COD
 */

require_once __DIR__ . '/config/db.php';

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        $sellerId = isset($_GET['seller_id']) ? (int)$_GET['seller_id'] : 0;
        if (!$sellerId) {
            $user = requireRole(['penjual', 'admin']);
            $sellerId = (int)($user['seller_id'] ?? 0);
            if (!$sellerId) {
                $st = $pdo->prepare("SELECT id FROM sellers WHERE user_id = ?");
                $st->execute([$user['id']]);
                $s = $st->fetch();
                $sellerId = $s ? (int)$s['id'] : 0;
            }
        }

        if (!$sellerId) {
            jsonResponse(['ok' => false, 'msg' => 'Toko penjual tidak ditemukan'], 404);
        }

        $stmt = $pdo->prepare("
            SELECT id, nama_toko, pj, kontak, lokasi, nama_bank, no_rekening, atas_nama, qris_image, opsi_cod
            FROM sellers
            WHERE id = ?
        ");
        $stmt->execute([$sellerId]);
        $seller = $stmt->fetch();

        if (!$seller) {
            jsonResponse(['ok' => false, 'msg' => 'Data penjual tidak ditemukan'], 404);
        }

        $opsiCod = [];
        if (!empty($seller['opsi_cod'])) {
            $decoded = json_decode($seller['opsi_cod'], true);
            if (is_array($decoded)) {
                $opsiCod = $decoded;
            }
        }

        jsonResponse([
            'ok' => true,
            'data' => [
                'id' => (int)$seller['id'],
                'nama_toko' => $seller['nama_toko'],
                'pj' => $seller['pj'],
                'kontak' => $seller['kontak'],
                'lokasi' => $seller['lokasi'],
                'nama_bank' => $seller['nama_bank'] ?? '',
                'no_rekening' => $seller['no_rekening'] ?? '',
                'atas_nama' => $seller['atas_nama'] ?? '',
                'qris_image' => $seller['qris_image'] ?? '',
                'opsi_cod' => $opsiCod
            ]
        ]);
        break;

    case 'POST':
        $user = requireRole(['penjual', 'admin']);
        $sellerId = (int)($user['seller_id'] ?? 0);
        if (!$sellerId && $user['role'] === 'penjual') {
            $st = $pdo->prepare("SELECT id FROM sellers WHERE user_id = ?");
            $st->execute([$user['id']]);
            $s = $st->fetch();
            $sellerId = $s ? (int)$s['id'] : 0;
        }
        if ($user['role'] === 'admin' && !empty($_POST['seller_id'])) {
            $sellerId = (int)$_POST['seller_id'];
        }

        if (!$sellerId) {
            jsonResponse(['ok' => false, 'msg' => 'Toko penjual tidak ditemukan'], 404);
        }

        // Support multipart/form-data atau JSON
        $isMultipart = !empty($_POST) || !empty($_FILES);
        $data = $isMultipart ? $_POST : getJsonInput();

        $namaBank = trim($data['nama_bank'] ?? '');
        $noRekening = trim($data['no_rekening'] ?? '');
        $atasNama = trim($data['atas_nama'] ?? '');

        // Parse opsi_cod
        $opsiCodRaw = $data['opsi_cod'] ?? '[]';
        $opsiCodArr = is_string($opsiCodRaw) ? json_decode($opsiCodRaw, true) : $opsiCodRaw;
        if (!is_array($opsiCodArr)) {
            $opsiCodArr = [];
        }
        $cleanOpsiCod = [];
        foreach ($opsiCodArr as $row) {
            $titik = trim($row['titik'] ?? '');
            $jamMulai = trim($row['jam_mulai'] ?? '');
            $jamSelesai = trim($row['jam_selesai'] ?? '');
            $jam = trim($row['jam'] ?? '');
            if ($jamMulai !== '' && $jamSelesai !== '') {
                $jam = "{$jamMulai}–{$jamSelesai} WIB";
            }
            if ($titik !== '' && $jam !== '') {
                $slot = ['titik' => $titik, 'jam' => $jam];
                if ($jamMulai !== '') $slot['jam_mulai'] = $jamMulai;
                if ($jamSelesai !== '') $slot['jam_selesai'] = $jamSelesai;
                $cleanOpsiCod[] = $slot;
            }
        }
        $opsiCodJson = json_encode($cleanOpsiCod, JSON_UNESCAPED_UNICODE);

        // Ambil data seller saat ini untuk mempertahankan qris_image jika tidak diganti
        $stmtCur = $pdo->prepare("SELECT qris_image FROM sellers WHERE id = ?");
        $stmtCur->execute([$sellerId]);
        $curSeller = $stmtCur->fetch();
        $qrisPath = $curSeller ? $curSeller['qris_image'] : null;

        // Hapus QRIS jika diminta
        if (!empty($data['hapus_qris'])) {
            $qrisPath = null;
        }

        // Handle upload file QRIS
        if (isset($_FILES['qris_image']) && $_FILES['qris_image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES['qris_image'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                jsonResponse(['ok' => false, 'msg' => 'Gagal mengunggah file QRIS (Error code: ' . $file['error'] . ')'], 400);
            }

            // Cek isi file sebenarnya (bukan ekstensi dari klien)
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
            $mimeToExt = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
            if (!isset($mimeToExt[$mime])) {
                jsonResponse(['ok' => false, 'msg' => 'Format gambar QRIS harus JPG, PNG, WEBP, atau GIF'], 400);
            }
            $ext = $mimeToExt[$mime];

            if ($file['size'] > 3 * 1024 * 1024) {
                jsonResponse(['ok' => false, 'msg' => 'Ukuran file QRIS maksimal 3 MB'], 400);
            }

            $uploadDir = dirname(__DIR__) . '/uploads/qris';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0775, true);
            }

            $filename = 'qris_' . $sellerId . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
            $destPath = $uploadDir . '/' . $filename;
            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                jsonResponse(['ok' => false, 'msg' => 'Gagal menyimpan file QRIS ke server'], 500);
            }

            $qrisPath = 'uploads/qris/' . $filename;
        }

        $stmtUp = $pdo->prepare("
            UPDATE sellers
            SET nama_bank = ?, no_rekening = ?, atas_nama = ?, qris_image = ?, opsi_cod = ?
            WHERE id = ?
        ");
        $stmtUp->execute([
            $namaBank ?: null,
            $noRekening ?: null,
            $atasNama ?: null,
            $qrisPath,
            $opsiCodJson,
            $sellerId
        ]);

        jsonResponse([
            'ok' => true,
            'msg' => 'Pengaturan toko berhasil disimpan',
            'data' => [
                'nama_bank' => $namaBank,
                'no_rekening' => $noRekening,
                'atas_nama' => $atasNama,
                'qris_image' => $qrisPath ?? '',
                'opsi_cod' => $cleanOpsiCod
            ]
        ]);
        break;

    default:
        jsonResponse(['ok' => false, 'msg' => 'Metode HTTP tidak didukung'], 405);
        break;
}
