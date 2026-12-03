<?php
require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// 1. GET ALL DATA UNTUK DASHBOARD ADMIN
if ($method === 'GET' && $action === 'init') {
    // Rooms
    $rooms = $pdo->query("SELECT k.id_kamar, k.no_kamar AS no, SUBSTRING(k.id_jenis_kos, 4, 1) AS grade, j.harga AS price, k.status, COALESCE(c.nama, '-') AS resident FROM kamar k JOIN jenis_kos j ON k.id_jenis_kos = j.id_jenis_kos LEFT JOIN detail_sewa ds ON k.id_kamar = ds.id_kamar AND ds.status = 'Aktif' LEFT JOIN customer c ON ds.id_customer = c.id_customer ORDER BY k.no_kamar ASC")->fetchAll();

    // Residents
    $residents = $pdo->query("SELECT c.id_customer AS id, c.nama AS name, c.username, COALESCE(k.no_kamar, '-') AS room, c.no_telepon AS phone, c.status_akun AS status, c.foto_ktp, c.file_perjanjian FROM customer c LEFT JOIN detail_sewa ds ON c.id_customer = ds.id_customer AND ds.status = 'Aktif' LEFT JOIN kamar k ON ds.id_kamar = k.id_kamar ORDER BY c.nama ASC")->fetchAll();

    // Bills / Pembayaran
    $bills = $pdo->query("SELECT p.id_pembayaran AS id, c.nama AS name, k.no_kamar AS room, c.no_telepon AS phone, p.periode AS period, p.nominal AS amount, p.jatuh_tempo AS due, p.status, p.catatan AS note FROM pembayaran p JOIN detail_sewa ds ON p.id_sewa = ds.id_sewa JOIN customer c ON ds.id_customer = c.id_customer JOIN kamar k ON ds.id_kamar = k.id_kamar ORDER BY p.created_at DESC")->fetchAll();

    // Reservations
    $reservations = $pdo->query("SELECT r.id_reservasi AS id, c.nama AS name, r.jenis_pengajuan AS type, r.tanggal_mulai AS date, r.durasi_keterangan AS duration, r.catatan AS note, r.status FROM reservasi r JOIN customer c ON r.id_customer = c.id_customer ORDER BY r.created_at DESC")->fetchAll();

    // Repairs / Keluhan
    $repairs = $pdo->query("
        SELECT 
            kl.id_keluhan AS id, 
            c.nama AS name, 
            COALESCE(k.no_kamar, '-') AS room,
            kl.lokasi AS area, 
            kl.deskripsi AS `desc`, 
            DATE_FORMAT(kl.tanggal_lapor, '%d %b %Y %H:%i') AS date,
            kl.status 
        FROM keluhan kl 
        JOIN customer c ON kl.id_customer = c.id_customer 
        LEFT JOIN detail_sewa ds ON c.id_customer = ds.id_customer AND ds.status = 'Aktif'
        LEFT JOIN kamar k ON ds.id_kamar = k.id_kamar
        ORDER BY kl.tanggal_lapor DESC
    ")->fetchAll();

    // Announcements
    $announcements = $pdo->query("SELECT id_pengumuman AS id, judul AS title, tanggal AS date, isi AS body FROM pengumuman ORDER BY tanggal DESC, created_at DESC")->fetchAll();

    // Contact Messages
    $messages = $pdo->query("SELECT id_pesan AS id, DATE_FORMAT(tanggal, '%d %b %Y %H:%i') AS date, nama AS name, email, no_kontak AS phone, subjek AS subject, pesan AS message, status FROM pesan_kontak ORDER BY tanggal DESC")->fetchAll();

    echo json_encode([
        "rooms" => $rooms,
        "residents" => $residents,
        "bills" => $bills,
        "reservations" => $reservations,
        "repairs" => $repairs,
        "announcements" => $announcements,
        "contact_messages" => $messages
    ]);
    exit;
}

// 2. TAMBAH PENGHUNI + UPLOAD DOKUMEN + SEWA KAMAR
if ($method === 'POST' && $action === 'add_resident') {
    $name     = trim($_POST['name'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $roomNo   = trim($_POST['room'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $rawPass  = $_POST['password'] ?? '';

    if (!$name || !$phone || !$roomNo || !$username || !$rawPass) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Semua field wajib (termasuk username & password) harus diisi."]);
        exit;
    }

    // Cek apakah username sudah dipakai penghuni lain
    $cekUser = $pdo->prepare("SELECT id_customer FROM customer WHERE username = ?");
    $cekUser->execute([$username]);
    if ($cekUser->fetch()) {
        http_response_code(409);
        echo json_encode(["success" => false, "message" => "Username '$username' sudah digunakan. Pilih username lain."]);
        exit;
    }

    $passwordHash = password_hash($rawPass, PASSWORD_DEFAULT);

    // Cari id_kamar
    $stmtK = $pdo->prepare("SELECT id_kamar FROM kamar WHERE no_kamar = ? AND status = 'Kosong'");
    $stmtK->execute([$roomNo]);
    $kamar = $stmtK->fetch();
    if (!$kamar) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Kamar tidak tersedia."]);
        exit;
    }

    // Handle Upload File ke folder ../uploads/
    $uploadDir = __DIR__ . '/../uploads/';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

    $ktpPath = null;
    if (!empty($_FILES['ktp']['name'])) {
        $ext = pathinfo($_FILES['ktp']['name'], PATHINFO_EXTENSION);
        $ktpName = 'KTP_' . time() . '_' . rand(100, 999) . '.' . $ext;
        move_uploaded_file($_FILES['ktp']['tmp_name'], $uploadDir . $ktpName);
        $ktpPath = 'uploads/' . $ktpName;
    }

    $agrPath = null;
    if (!empty($_FILES['agreement']['name'])) {
        $ext = pathinfo($_FILES['agreement']['name'], PATHINFO_EXTENSION);
        $agrName = 'AGR_' . time() . '_' . rand(100, 999) . '.' . $ext;
        move_uploaded_file($_FILES['agreement']['tmp_name'], $uploadDir . $agrName);
        $agrPath = 'uploads/' . $agrName;
    }

    $idCust = 'KS-' . substr(time(), -6);
    $idSewa = 'SW-' . substr(time(), -6);

    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO customer (id_customer, nama, no_telepon, username, password, foto_ktp, file_perjanjian, status_akun) VALUES (?, ?, ?, ?, ?, ?, ?, 'Aktif')")
            ->execute([$idCust, $name, $phone, $username, $passwordHash, $ktpPath, $agrPath]);

        $pdo->prepare("INSERT INTO detail_sewa (id_sewa, id_customer, id_kamar, status, tanggal_masuk) VALUES (?, ?, ?, 'Aktif', CURDATE())")
            ->execute([$idSewa, $idCust, $kamar['id_kamar']]);

        $pdo->prepare("UPDATE kamar SET status = 'Terisi' WHERE id_kamar = ?")
            ->execute([$kamar['id_kamar']]);

        $pdo->commit();
        echo json_encode(["success" => true]);
    } catch (Exception $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
    }
    exit;
}

// 3. AKSI-AKSI JSON LAINNYA (POST / PUT / DELETE)
$d = json_decode(file_get_contents("php://input"), true) ?? [];

if ($action === 'del_resident') {
    $id = $d['id'] ?? '';
    $stmt = $pdo->prepare("SELECT id_kamar FROM detail_sewa WHERE id_customer = ? AND status = 'Aktif'");
    $stmt->execute([$id]);
    if ($row = $stmt->fetch()) {
        $pdo->prepare("UPDATE kamar SET status = 'Kosong' WHERE id_kamar = ?")->execute([$row['id_kamar']]);
    }
    $pdo->prepare("DELETE FROM customer WHERE id_customer = ?")->execute([$id]);
    echo json_encode(["success" => true]);
} elseif ($action === 'add_bill') {
    $stmt = $pdo->prepare("SELECT id_sewa FROM detail_sewa WHERE id_customer = ? AND status = 'Aktif' LIMIT 1");
    $stmt->execute([$d['residentId']]);
    $sewa = $stmt->fetch();
    if (!$sewa) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Penghuni belum memiliki kontrak sewa aktif."]);
        exit;
    }
    $idPay = 'INV-' . time();
    $pdo->prepare("INSERT INTO pembayaran (id_pembayaran, id_sewa, periode, nominal, jatuh_tempo, status, catatan) VALUES (?, ?, ?, ?, ?, 'Menunggu', ?)")
        ->execute([$idPay, $sewa['id_sewa'], $d['period'], $d['amount'], $d['due'], $d['note'] ?? '']);
    echo json_encode(["success" => true]);
} elseif ($action === 'toggle_bill') {
    $newStatus = ($d['currentStatus'] === 'Lunas') ? 'Menunggu' : 'Lunas';
    $tglBayar = ($newStatus === 'Lunas') ? date('Y-m-d H:i:s') : null;
    $pdo->prepare("UPDATE pembayaran SET status = ?, tanggal_bayar = ? WHERE id_pembayaran = ?")->execute([$newStatus, $tglBayar, $d['id']]);
    echo json_encode(["success" => true]);
} elseif ($action === 'update_reservation') {
    $pdo->prepare("UPDATE reservasi SET status = ? WHERE id_reservasi = ?")->execute([$d['status'], $d['id']]);
    echo json_encode(["success" => true]);
} elseif ($action === 'del_reservation') {
    $pdo->prepare("DELETE FROM reservasi WHERE id_reservasi = ?")->execute([$d['id']]);
    echo json_encode(["success" => true]);
} elseif ($action === 'update_repair') {
    $pdo->prepare("UPDATE keluhan SET status = ? WHERE id_keluhan = ?")->execute([$d['status'], $d['id']]);
    echo json_encode(["success" => true]);
} elseif ($action === 'del_repair') {
    $pdo->prepare("DELETE FROM keluhan WHERE id_keluhan = ?")->execute([$d['id']]);
    echo json_encode(["success" => true]);
} elseif ($action === 'add_ann') {
    $idAnn = 'ANN-' . time();
    $pdo->prepare("INSERT INTO pengumuman (id_pengumuman, judul, tanggal, isi) VALUES (?, ?, ?, ?)")->execute([$idAnn, $d['title'], $d['date'], $d['body']]);
    echo json_encode(["success" => true]);
} elseif ($action === 'del_ann') {
    $pdo->prepare("DELETE FROM pengumuman WHERE id_pengumuman = ?")->execute([$d['id']]);
    echo json_encode(["success" => true]);
} elseif ($action === 'read_msg') {
    $pdo->prepare("UPDATE pesan_kontak SET status = 'Dibaca' WHERE id_pesan = ?")->execute([$d['id']]);
    echo json_encode(["success" => true]);
} elseif ($action === 'del_msg') {
    $pdo->prepare("DELETE FROM pesan_kontak WHERE id_pesan = ?")->execute([$d['id']]);
    echo json_encode(["success" => true]);
} elseif ($action === 'reset_password') {
    $residentId = trim($d['residentId'] ?? '');
    $newPass    = $d['password'] ?? '';

    if (!$residentId || strlen($newPass) < 6) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "ID penghuni tidak valid atau password kurang dari 6 karakter."]);
        exit;
    }

    $hash = password_hash($newPass, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("UPDATE customer SET password = ? WHERE id_customer = ?");
    $stmt->execute([$hash, $residentId]);

    if ($stmt->rowCount() > 0) {
        echo json_encode(["success" => true, "message" => "Password penghuni berhasil diperbarui."]);
    } else {
        http_response_code(404);
        echo json_encode(["success" => false, "message" => "Akun penghuni tidak ditemukan atau password sama dengan sebelumnya."]);
    }
    exit;
} elseif ($action === 'update_room_status') {
    $idKamar   = $d['id_kamar'] ?? '';
    $newStatus = trim($d['status'] ?? '');
    $allowed   = ['Kosong', 'Diperbaiki', 'Tidak Dapat Ditempati'];

    if (!$idKamar || !in_array($newStatus, $allowed)) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Status kamar tidak valid."]);
        exit;
    }

    // Cegah perubahan jika kamar sedang ditempati penghuni aktif
    $cek = $pdo->prepare("SELECT status FROM kamar WHERE id_kamar = ?");
    $cek->execute([$idKamar]);
    $curr = $cek->fetch();
    if ($curr && $curr['status'] === 'Terisi') {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Kamar sedang terisi penghuni aktif. Hapus/pindahkan penghuni terlebih dahulu."]);
        exit;
    }

    $pdo->prepare("UPDATE kamar SET status = ? WHERE id_kamar = ?")->execute([$newStatus, $idKamar]);
    echo json_encode(["success" => true, "message" => "Status kamar berhasil diubah menjadi $newStatus."]);
    exit;
}
