<?php
require_once __DIR__ . '/auth.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$idCust = $_SESSION['user_id'] ?? '';

kosans_require_role('tenant');

if ($method !== 'GET' && $method !== 'POST') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Method tidak diizinkan."]);
    exit;
}

$accountQuery = $pdo->prepare("SELECT status_akun FROM customer WHERE id_customer = ? LIMIT 1");
$accountQuery->execute([$idCust]);
if ($accountQuery->fetchColumn() !== 'Aktif') {
    http_response_code(403);
    echo json_encode(["success" => false, "message" => "Akun tidak aktif atau tidak ditemukan."]);
    exit;
}

if ($method === 'POST') {
    kosans_require_same_origin();
}

// 1. AMBIL SEMUA DATA PORTAL BERDASARKAN ID_CUSTOMER
if ($method === 'GET' && $action === 'init') {
    $profileQuery = $pdo->prepare("
        SELECT
            c.id_customer,
            c.nama AS name,
            COALESCE(k.no_kamar, '') AS room
        FROM customer c
        LEFT JOIN detail_sewa ds ON c.id_customer = ds.id_customer AND ds.status = 'Aktif'
        LEFT JOIN kamar k ON ds.id_kamar = k.id_kamar
        WHERE c.id_customer = ?
        LIMIT 1
    ");
    $profileQuery->execute([$idCust]);
    $profile = $profileQuery->fetch();
    if (!$profile) {
        http_response_code(403);
        echo json_encode(["success" => false, "message" => "Profil penghuni tidak ditemukan."]);
        exit;
    }

    // Ambil tagihan (pembayaran) milik penghuni ini
    $stmtBills = $pdo->prepare("
        SELECT p.id_pembayaran AS id, p.periode AS period, p.nominal AS amount, p.jatuh_tempo AS due, p.status, p.catatan AS note
        FROM pembayaran p
        JOIN detail_sewa ds ON p.id_sewa = ds.id_sewa
        WHERE ds.id_customer = ?
        ORDER BY p.created_at DESC
    ");
    $stmtBills->execute([$idCust]);
    $bills = $stmtBills->fetchAll();

    // Ambil riwayat reservasi milik penghuni ini
    $stmtRes = $pdo->prepare("
        SELECT id_reservasi AS id, jenis_pengajuan AS type, tanggal_mulai AS date, durasi_keterangan AS duration, catatan AS note, status
        FROM reservasi
        WHERE id_customer = ?
        ORDER BY created_at DESC
    ");
    $stmtRes->execute([$idCust]);
    $reservations = $stmtRes->fetchAll();

    // Ambil riwayat keluhan milik penghuni ini
    $stmtRep = $pdo->prepare("
        SELECT id_keluhan AS id, lokasi AS area, deskripsi AS `desc`, status
        FROM keluhan
        WHERE id_customer = ?
        ORDER BY tanggal_lapor DESC
    ");
    $stmtRep->execute([$idCust]);
    $repairs = $stmtRep->fetchAll();

    // Ambil semua pengumuman dari admin
    $announcements = $pdo->query("
        SELECT id_pengumuman AS id, judul AS title, tanggal AS date, isi AS body
        FROM pengumuman
        ORDER BY tanggal DESC, created_at DESC
    ")->fetchAll();

    echo json_encode([
        "success" => true,
        "profile" => $profile,
        "bills" => $bills,
        "reservations" => $reservations,
        "repairs" => $repairs,
        "announcements" => $announcements
    ]);
    exit;
}

// 2. AKSI PENGHUNI (POST)
if ($method === 'POST') {
    $d = json_decode(file_get_contents("php://input"), true) ?? [];

    // Konfirmasi Pembayaran QRIS ("Saya Sudah Bayar")
    if ($action === 'pay_bill') {
        $ownerCheck = $pdo->prepare("
            SELECT 1
            FROM pembayaran p
            JOIN detail_sewa ds ON p.id_sewa = ds.id_sewa
            WHERE p.id_pembayaran = ? AND ds.id_customer = ?
            LIMIT 1
        ");
        $ownerCheck->execute([$d['id'] ?? '', $idCust]);
        if (!$ownerCheck->fetchColumn()) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Tagihan tidak ditemukan."]);
            exit;
        }

        $stmt = $pdo->prepare("
            UPDATE pembayaran p
            JOIN detail_sewa ds ON p.id_sewa = ds.id_sewa
            SET p.status = 'Menunggu verifikasi admin', p.tanggal_bayar = NOW()
            WHERE p.id_pembayaran = ? AND ds.id_customer = ?
        ");
        $stmt->execute([$d['id'] ?? '', $idCust]);
        echo json_encode(["success" => true]);
        exit;
    }

    // Ajukan Reservasi / Perpanjangan Sewa
    if ($action === 'add_reservation') {
        $idRes = 'RSV-' . bin2hex(random_bytes(16));
        $stmt = $pdo->prepare("INSERT INTO reservasi (id_reservasi, id_customer, jenis_pengajuan, tanggal_mulai, durasi_keterangan, catatan, status) VALUES (?, ?, ?, ?, ?, ?, 'Menunggu')");
        $stmt->execute([
            $idRes,
            $idCust,
            $d['type'],
            $d['date'],
            $d['duration'],
            $d['note'] ?? ''
        ]);
        echo json_encode(["success" => true]);
        exit;
    }

    // Kirim Laporan Perbaikan / Keluhan
    if ($action === 'add_repair') {
        $area = $d['area'] ?? null;
        $description = $d['desc'] ?? null;
        if (
            !is_string($area) ||
            trim($area) === '' ||
            strlen(trim($area)) > 100 ||
            !is_string($description) ||
            trim($description) === ''
        ) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Lokasi dan deskripsi keluhan wajib diisi dengan format yang valid."]);
            exit;
        }

        try {
            $idKel = 'KLH-' . bin2hex(random_bytes(16));
            $stmt = $pdo->prepare("INSERT INTO keluhan (id_keluhan, id_customer, lokasi, deskripsi, status) VALUES (?, ?, ?, ?, 'Belum ditangani')");
            $stmt->execute([
                $idKel,
                $idCust,
                trim($area),
                trim($description)
            ]);
        } catch (Throwable $exception) {
            error_log(sprintf(
                'KOSANS portal add_repair failed type=%s message=%s',
                get_class($exception),
                $exception->getMessage()
            ));
            http_response_code(500);
            echo json_encode(["success" => false, "message" => "Keluhan gagal disimpan. Silakan coba lagi."]);
            exit;
        }

        echo json_encode(["success" => true, "message" => "Laporan perbaikan berhasil dikirim."]);
        exit;
    }
}
