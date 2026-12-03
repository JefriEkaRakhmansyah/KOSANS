<?php
require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// 1. AMBIL SEMUA DATA PORTAL BERDASARKAN ID_CUSTOMER
if ($method === 'GET' && $action === 'init') {
    $idCust = $_GET['id_customer'] ?? '';
    if (!$idCust) {
        http_response_code(400);
        echo json_encode(["error" => "ID Customer tidak ditemukan."]);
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
        $stmt = $pdo->prepare("UPDATE pembayaran SET status = 'Menunggu verifikasi admin', tanggal_bayar = NOW() WHERE id_pembayaran = ?");
        $stmt->execute([$d['id']]);
        echo json_encode(["success" => true]);
        exit;
    }

    // Ajukan Reservasi / Perpanjangan Sewa
    if ($action === 'add_reservation') {
        $idRes = 'RSV-' . time();
        $stmt = $pdo->prepare("INSERT INTO reservasi (id_reservasi, id_customer, jenis_pengajuan, tanggal_mulai, durasi_keterangan, catatan, status) VALUES (?, ?, ?, ?, ?, ?, 'Menunggu')");
        $stmt->execute([
            $idRes,
            $d['id_customer'],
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
        $idKel = 'KLH-' . time();
        $stmt = $pdo->prepare("INSERT INTO keluhan (id_keluhan, id_customer, lokasi, deskripsi, status) VALUES (?, ?, ?, ?, 'Belum ditangani')");
        $stmt->execute([
            $idKel,
            $d['id_customer'],
            $d['area'],
            $d['desc']
        ]);
        echo json_encode(["success" => true]);
        exit;
    }
}
