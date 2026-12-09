<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/admin_support.php';
require_once __DIR__ . '/expense_service.php';

kosans_require_role('admin');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    admin_error(405, 'Method tidak diizinkan.');
}

try {
    $evidenceId = $_GET['id'] ?? null;
    $evidence = expense_evidence($pdo, $evidenceId);
    if (!preg_match('~^uploads/([A-Za-z0-9_-]+\.(?:jpg|png|pdf))$~iD', $evidence['file_path'], $matches)) {
        admin_error(404, 'Bukti transaksi tidak ditemukan.');
    }

    $directory = admin_private_upload_directory(false);
    if ($directory === null) {
        admin_error(404, 'Bukti transaksi tidak ditemukan.');
    }
    $candidate = $directory . DIRECTORY_SEPARATOR . $matches[1];
    if (!is_file($candidate) || !is_readable($candidate) || !admin_path_is_within($candidate, $directory)) {
        admin_error(404, 'Bukti transaksi tidak ditemukan.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($candidate);
    if ($mime === false || $mime !== $evidence['mime_type']) {
        admin_error(404, 'Bukti transaksi tidak ditemukan.');
    }
    $fileSize = filesize($candidate);
    if ($fileSize === false) {
        admin_error(404, 'Bukti transaksi tidak ditemukan.');
    }

    $extension = strtolower(pathinfo($matches[1], PATHINFO_EXTENSION));
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . $fileSize);
    header('Content-Disposition: inline; filename="bukti-pengeluaran-' . (int) $evidenceId . '.' . $extension . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($candidate);
} catch (KosansExpenseException $exception) {
    admin_error($exception->httpStatus, $exception->getMessage());
} catch (Throwable $exception) {
    $reference = expense_log_exception($exception, 'evidence');
    admin_json(500, [
        'success' => false,
        'message' => 'Bukti transaksi tidak dapat disajikan.',
        'reference' => $reference
    ]);
}
