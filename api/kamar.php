<?php
require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    // Ambil semua data kamar beserta jenis, harga, dan nama penghuni aktif (jika terisi)
    $sql = "SELECT 
                k.id_kamar,
                k.no_kamar AS no,
                SUBSTRING(k.id_jenis_kos, 4, 1) AS grade,
                j.jenis_kos,
                j.harga AS price,
                k.lantai,
                k.status,
                COALESCE(c.nama, '-') AS resident
            FROM kamar k
            JOIN jenis_kos j ON k.id_jenis_kos = j.id_jenis_kos
            LEFT JOIN detail_sewa ds ON k.id_kamar = ds.id_kamar AND ds.status = 'Aktif'
            LEFT JOIN customer c ON ds.id_customer = c.id_customer
            ORDER BY k.no_kamar ASC";

    $stmt = $pdo->query($sql);
    $rooms = $stmt->fetchAll();

    echo json_encode($rooms);
}
