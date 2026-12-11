<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/password_reset_service.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method tidak diizinkan.']);
    exit;
}

kosans_require_same_origin();

$contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
if ($contentType === 'application/json') {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Format permintaan tidak valid.']);
        exit;
    }
} elseif ($contentType === 'application/x-www-form-urlencoded') {
    $input = $_POST;
} else {
    http_response_code(415);
    echo json_encode(['success' => false, 'message' => 'Format permintaan tidak didukung.']);
    exit;
}

$identity = $input['identity'] ?? null;
if (!is_string($identity)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Identitas harus berupa teks.']);
    exit;
}

$identity = trim($identity);
if ($identity === '' || strlen($identity) > 255 || preg_match('/[\x00-\x1F\x7F]/', $identity)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Identitas tidak valid.']);
    exit;
}

try {
    if (!kosans_password_reset_schema_enabled($pdo)) {
        http_response_code(503);
        echo json_encode([
            'success' => false,
            'message' => 'Layanan lupa password belum diaktifkan.'
        ]);
        exit;
    }

    kosans_password_reset_submit_request($pdo, $identity);
    http_response_code(202);
    echo json_encode([
        'success' => true,
        'message' => 'Jika akun aktif terdaftar, permintaan reset akan diproses oleh admin.'
    ]);
} catch (PDOException $error) {
    $reference = bin2hex(random_bytes(8));
    error_log(sprintf(
        'KOSANS password reset request failed ref=%s type=%s',
        $reference,
        get_class($error)
    ));
    http_response_code(503);
    echo json_encode([
        'success' => false,
        'message' => 'Permintaan belum dapat diproses. Silakan coba kembali nanti.',
        'reference' => $reference
    ]);
}
