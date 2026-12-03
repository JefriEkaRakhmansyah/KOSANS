<?php
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Method tidak diizinkan."]);
    exit;
}

$input    = json_decode(file_get_contents("php://input"), true);
$role     = $input['role'] ?? 'penghuni';
$identity = trim($input['identity'] ?? '');
$password = $input['password'] ?? '';

if (!$identity || !$password) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Identitas dan password wajib diisi."]);
    exit;
}

if ($role === 'admin') {
    $stmt = $pdo->prepare("SELECT id_admin, nama, username, password FROM admin WHERE username = ? LIMIT 1");
    $stmt->execute([$identity]);
    $admin = $stmt->fetch();

    if ($admin && password_verify($password, $admin['password'])) {
        unset($admin['password']);
        echo json_encode([
            "success"  => true,
            "role"     => "admin",
            "redirect" => "dashboard-admin.html",
            "user"     => $admin
        ]);
        exit;
    }

    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Username atau password admin salah."]);
    exit;
} else {
    $sql = "SELECT 
                c.id_customer, 
                c.nama, 
                c.email, 
                c.no_telepon, 
                c.username, 
                c.password, 
                c.status_akun, 
                k.no_kamar 
            FROM customer c
            LEFT JOIN detail_sewa ds ON c.id_customer = ds.id_customer AND ds.status = 'Aktif'
            LEFT JOIN kamar k ON ds.id_kamar = k.id_kamar
            WHERE (c.email IS NOT NULL AND c.email != '' AND c.email = ?)
               OR c.username = ?
               OR c.no_telepon = ?
               OR k.no_kamar = ?
            LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$identity, $identity, $identity, $identity]);
    $cust = $stmt->fetch();

    if (!$cust || !password_verify($password, $cust['password'])) {
        http_response_code(401);
        echo json_encode(["success" => false, "message" => "Email, username, atau password tidak sesuai."]);
        exit;
    }

    if ($cust['status_akun'] !== 'Aktif') {
        http_response_code(403);
        echo json_encode(["success" => false, "message" => "Akun Anda berstatus nonaktif. Silakan hubungi admin."]);
        exit;
    }

    unset($cust['password']);
    echo json_encode([
        "success"  => true,
        "role"     => "penghuni",
        "redirect" => "dashboard-penghuni.html",
        "user"     => $cust
    ]);
    exit;
}
