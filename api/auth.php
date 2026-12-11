<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/password_reset_service.php';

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

function kosans_require_role($role, $allowPasswordChange = false)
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

    $userId = $_SESSION['user_id'] ?? null;
    if (!is_string($userId) || $userId === '') {
        kosans_expire_session();
        http_response_code(401);
        echo json_encode(["success" => false, "message" => "Sesi tidak valid. Silakan masuk kembali."]);
        exit;
    }

    global $pdo;
    $passwordResetEnabled = false;
    $tenantAccount = null;
    if ($role === 'admin') {
        $statement = $pdo->prepare("SELECT 1 FROM admin WHERE id_admin = ? LIMIT 1");
        $statement->execute([$userId]);
        $accountExists = (bool) $statement->fetchColumn();
        $accountActive = true;
    } elseif ($role === 'tenant') {
        $passwordResetEnabled = kosans_password_reset_schema_enabled($pdo);
        $tenantFields = $passwordResetEnabled
            ? 'status_akun, auth_version, password_change_required'
            : 'status_akun';
        $statement = $pdo->prepare("SELECT $tenantFields FROM customer WHERE id_customer = ? LIMIT 1");
        $statement->execute([$userId]);
        $tenantAccount = $statement->fetch(PDO::FETCH_ASSOC);
        $accountStatus = $tenantAccount['status_akun'] ?? false;
        $accountExists = $accountStatus !== false;
        $accountActive = $accountStatus === 'Aktif';
    } else {
        $accountExists = false;
        $accountActive = false;
    }

    if (!$accountExists) {
        kosans_expire_session();
        http_response_code(401);
        echo json_encode(["success" => false, "message" => "Sesi tidak valid. Silakan masuk kembali."]);
        exit;
    }

    if (!$accountActive) {
        kosans_expire_session();
        http_response_code(403);
        echo json_encode(["success" => false, "message" => "Akun Anda berstatus nonaktif. Silakan hubungi admin."]);
        exit;
    }

    if ($role === 'tenant' && $passwordResetEnabled) {
        $sessionVersion = (int) ($_SESSION['auth_version'] ?? 0);
        if ($sessionVersion !== (int) $tenantAccount['auth_version']) {
            kosans_expire_session();
            http_response_code(401);
            echo json_encode([
                "success" => false,
                "code" => "SESSION_INVALIDATED",
                "message" => "Sesi berakhir setelah perubahan keamanan akun. Silakan masuk kembali."
            ]);
            exit;
        }

        if ((int) $tenantAccount['password_change_required'] === 1 && !$allowPasswordChange) {
            http_response_code(403);
            echo json_encode([
                "success" => false,
                "code" => "PASSWORD_CHANGE_REQUIRED",
                "message" => "Ganti password terlebih dahulu untuk melanjutkan."
            ]);
            exit;
        }
    }
}

function kosans_expire_session()
{
    $_SESSION = [];
    session_destroy();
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

function kosans_create_session($role, $userId, $authVersion = null, $passwordResetRequestId = null)
{
    session_regenerate_id(true);
    $_SESSION = [];
    $_SESSION['role'] = $role;
    $_SESSION['user_id'] = (string) $userId;
    if ($role === 'tenant' && $authVersion !== null) {
        $_SESSION['auth_version'] = (int) $authVersion;
    }
    if ($role === 'tenant' && $passwordResetRequestId !== null) {
        $_SESSION['password_reset_request_id'] = (int) $passwordResetRequestId;
    }
}
