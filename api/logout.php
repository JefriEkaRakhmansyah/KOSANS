<?php
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Method tidak diizinkan."]);
    exit;
}

kosans_require_same_origin();

$_SESSION = [];
if (!session_destroy()) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Sesi tidak dapat diakhiri."]);
    exit;
}

$cookie = session_get_cookie_params();
if (!setcookie(session_name(), '', [
    'expires' => time() - 42000,
    'path' => $cookie['path'],
    'domain' => $cookie['domain'],
    'secure' => $cookie['secure'],
    'httponly' => $cookie['httponly'],
    'samesite' => $cookie['samesite'] ?? 'Lax'
])) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Cookie sesi tidak dapat dihapus."]);
    exit;
}

header('Location: ../masuk.html?logout=1', true, 303);
exit;
