<?php
require_once 'config.php';
require_once __DIR__ . '/id_sequence.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $stmt = $pdo->query("SELECT id_pesan AS id, DATE_FORMAT(tanggal, '%d %b %Y %H:%i') AS date, nama AS name, email, no_kontak AS phone, subjek AS subject, pesan AS message, status FROM pesan_kontak ORDER BY tanggal DESC");
    echo json_encode($stmt->fetchAll());
} elseif ($method === 'POST') {
    $d = json_decode(file_get_contents("php://input"), true);
    $id = kosans_allocate_id($pdo, 'pesan_kontak');
    $stmt = $pdo->prepare("INSERT INTO pesan_kontak (id_pesan, nama, email, no_kontak, subjek, pesan, status) VALUES (?, ?, ?, ?, ?, ?, 'Baru')");
    $stmt->execute([
        $id,
        trim($d['name'] ?? ''),
        trim($d['email'] ?? ''),
        trim($d['phone'] ?? ''),
        trim($d['subject'] ?? 'Pertanyaan umum'),
        trim($d['message'] ?? '')
    ]);
    echo json_encode(["success" => true, "id" => $id]);
} elseif ($method === 'PUT') {
    $d = json_decode(file_get_contents("php://input"), true);
    $stmt = $pdo->prepare("UPDATE pesan_kontak SET status = 'Dibaca' WHERE id_pesan = ?");
    $stmt->execute([$d['id']]);
    echo json_encode(["success" => true]);
} elseif ($method === 'DELETE') {
    $id = $_GET['id'] ?? '';
    $stmt = $pdo->prepare("DELETE FROM pesan_kontak WHERE id_pesan = ?");
    $stmt->execute([$id]);
    echo json_encode(["success" => true]);
}
