<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/admin_support.php';

kosans_require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    admin_error(405, "Method tidak diizinkan.");
}

$storedPath = $_GET['file'] ?? '';
if (!is_string($storedPath) || !preg_match('~^uploads/([A-Za-z0-9_-]+\.(?:jpg|jpeg|png|pdf))$~iD', $storedPath, $matches)) {
    admin_error(400, "Dokumen tidak valid.");
}

try {
    $stmt = $pdo->prepare("SELECT 1 FROM customer WHERE foto_ktp = ? OR file_perjanjian = ? LIMIT 1");
    $stmt->execute([$storedPath, $storedPath]);
    if (!$stmt->fetchColumn()) {
        admin_error(404, "Dokumen tidak ditemukan.");
    }

    $filename = $matches[1];
    $privateDirectory = admin_private_upload_directory(false);
    $legacyDirectory = realpath(__DIR__ . '/../uploads');
    $filePath = false;

    if ($privateDirectory !== null) {
        $candidate = $privateDirectory . DIRECTORY_SEPARATOR . $filename;
        if (is_file($candidate) && admin_path_is_within($candidate, $privateDirectory)) {
            $filePath = realpath($candidate);
        }
    }

    if ($filePath === false && $legacyDirectory !== false) {
        $candidate = $legacyDirectory . DIRECTORY_SEPARATOR . $filename;
        if (is_file($candidate) && admin_path_is_within($candidate, $legacyDirectory)) {
            $filePath = realpath($candidate);
        }
    }

    if ($filePath === false || !is_readable($filePath)) {
        admin_error(404, "Dokumen tidak ditemukan.");
    }

    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $allowedMime = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'pdf' => 'application/pdf'
    ];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($filePath);
    if (!isset($allowedMime[$extension]) || $mime !== $allowedMime[$extension]) {
        admin_error(404, "Dokumen tidak ditemukan.");
    }

    $fileSize = filesize($filePath);
    if ($fileSize === false) {
        admin_error(404, "Dokumen tidak ditemukan.");
    }

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . $fileSize);
    $disposition = $mime === 'application/pdf' ? 'attachment' : 'inline';
    header('Content-Disposition: ' . $disposition . '; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($filePath);
} catch (Throwable $exception) {
    $reference = admin_log_exception($exception, 'document');
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Dokumen tidak dapat disajikan.",
        "reference" => $reference
    ]);
}
