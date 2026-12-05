<?php
require_once __DIR__ . '/config.php';

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');

$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$appPath = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/\\');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => ($appPath === '' ? '/' : $appPath . '/'),
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax'
]);

if (!session_start()) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Sesi tidak dapat dimulai."]);
    exit;
}

header('Cache-Control: no-store, private');
header('Pragma: no-cache');

function kosans_require_role($role)
{
    if (empty($_SESSION['role'])) {
        http_response_code(401);
        echo json_encode(["success" => false, "message" => "Silakan masuk terlebih dahulu."]);
        exit;
    }

    if ($_SESSION['role'] !== $role) {
        http_response_code(403);
        echo json_encode(["success" => false, "message" => "Anda tidak memiliki akses."]);
        exit;
    }
}

function kosans_require_same_origin()
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $originParts = parse_url($origin);
    $hostParts = parse_url($scheme . '://' . $host);
    $originPort = $originParts['port'] ?? ($scheme === 'https' ? 443 : 80);
    $hostPort = $hostParts['port'] ?? ($scheme === 'https' ? 443 : 80);

    if (
        !$originParts ||
        strtolower($originParts['scheme'] ?? '') !== $scheme ||
        strtolower($originParts['host'] ?? '') !== strtolower($hostParts['host'] ?? '') ||
        $originPort !== $hostPort
    ) {
        http_response_code(403);
        echo json_encode(["success" => false, "message" => "Origin permintaan tidak diizinkan."]);
        exit;
    }
}

function kosans_create_session($role, $userId)
{
    session_regenerate_id(true);
    $_SESSION['role'] = $role;
    $_SESSION['user_id'] = (string) $userId;
}
