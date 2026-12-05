<?php
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Method tidak diizinkan."]);
    exit;
}

kosans_require_same_origin();

$contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
$isJsonRequest = $contentType === 'application/json';

if ($isJsonRequest) {
    $input = json_decode(file_get_contents("php://input"), true);
    if (!is_array($input)) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Format permintaan tidak valid."]);
        exit;
    }
} elseif ($contentType === 'application/x-www-form-urlencoded') {
    $input = $_POST;
} else {
    http_response_code(415);
    echo json_encode(["success" => false, "message" => "Format permintaan tidak didukung."]);
    exit;
}

$role     = $input['role'] ?? 'penghuni';
$identity = $input['identity'] ?? null;
$password = $input['password'] ?? null;
$redirect = $role === 'admin' ? "dashboard-admin.html" : "dashboard-penghuni.html";

function login_error($status, $message, $isJsonRequest)
{
    http_response_code($status);

    if ($isJsonRequest) {
        echo json_encode(["success" => false, "message" => $message]);
    } else {
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html lang="id"><meta charset="utf-8"><title>Gagal masuk</title><p>'
            . htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
            . '</p><p><a href="../masuk.html">Kembali ke halaman masuk</a></p></html>';
    }

    exit;
}

if ($role !== 'admin' && $role !== 'penghuni') {
    login_error(400, "Jenis akun tidak valid.", $isJsonRequest);
}

$identity = is_string($identity) ? trim($identity) : null;
if (!is_string($identity) || !is_string($password)) {
    login_error(400, "Identitas dan password harus berupa teks.", $isJsonRequest);
}

if (!$identity || !$password) {
    login_error(400, "Identitas dan password wajib diisi.", $isJsonRequest);
}

if ($role === 'admin') {
    $stmt = $pdo->prepare("SELECT id_admin, nama, username, password FROM admin WHERE username = ? LIMIT 1");
    $stmt->execute([$identity]);
    $admin = $stmt->fetch();

    if ($admin && password_verify($password, $admin['password'])) {
        kosans_create_session('admin', $admin['id_admin']);
        unset($admin['password']);
        if (!$isJsonRequest) {
            header("Location: ../$redirect", true, 303);
            exit;
        }

        echo json_encode([
            "success"  => true,
            "role"     => "admin",
            "redirect" => $redirect,
            "user"     => $admin
        ]);
        exit;
    }

    login_error(401, "Username atau password admin salah.", $isJsonRequest);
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
        login_error(401, "Email, username, atau password tidak sesuai.", $isJsonRequest);
    }

    if ($cust['status_akun'] !== 'Aktif') {
        login_error(403, "Akun Anda berstatus nonaktif. Silakan hubungi admin.", $isJsonRequest);
    }

    kosans_create_session('tenant', $cust['id_customer']);
    if (!$isJsonRequest) {
        header("Location: ../$redirect", true, 303);
        exit;
    }

    unset($cust['password']);
    echo json_encode([
        "success"  => true,
        "role"     => "penghuni",
        "redirect" => $redirect,
        "user"     => $cust
    ]);
    exit;
}
