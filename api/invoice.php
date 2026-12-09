<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/admin_support.php';
require_once __DIR__ . '/invoice_service.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    admin_error(405, "Method tidak diizinkan.");
}

$role = $_SESSION['role'] ?? '';
$userId = $_SESSION['user_id'] ?? '';
if (!in_array($role, ['admin', 'tenant'], true) || !is_string($userId) || $userId === '') {
    admin_error(401, "Silakan masuk terlebih dahulu.");
}
kosans_require_role($role);

$invoiceId = $_GET['id'] ?? null;
if (!is_string($invoiceId) || !preg_match('/^INV[0-9]{3,}$/D', $invoiceId)) {
    admin_error(400, "ID invoice tidak valid.");
}

try {
    $sql = "
        SELECT i.id_invoice, i.file_pdf, i.nomor_invoice
        FROM invoice i
        JOIN pembayaran p ON i.id_pembayaran = p.id_pembayaran
    ";
    $params = [$invoiceId];
    if ($role === 'tenant') {
        $sql .= "
            JOIN detail_sewa ds ON p.id_sewa = ds.id_sewa
            WHERE i.id_invoice = ?
              AND ds.id_customer = ?
              AND p.status = 'Lunas'
              AND i.status_penerbitan = 'Berhasil'
        ";
        $params[] = $userId;
    } else {
        $sql .= "
            WHERE i.id_invoice = ?
              AND p.status = 'Lunas'
              AND i.status_penerbitan = 'Berhasil'
        ";
    }

    $query = $pdo->prepare($sql);
    $query->execute($params);
    $invoice = $query->fetch();
    if (!$invoice) {
        admin_error(404, "Invoice tidak ditemukan atau belum tersedia.");
    }

    $filePath = invoice_private_file($invoice['file_pdf']);
    if (!invoice_pdf_reference_is_valid($pdo, $invoice['id_invoice'], $invoice['file_pdf'], $filePath)) {
        admin_error(404, "File invoice tidak ditemukan atau rusak; admin perlu memulihkan PDF.");
    }

    $fileSize = filesize($filePath);
    if ($fileSize === false) {
        admin_error(404, "File invoice tidak dapat dibaca.");
    }

    $filename = preg_replace('/[^A-Za-z0-9_-]/', '_', $invoice['nomor_invoice']) . '.pdf';
    $disposition = ($_GET['download'] ?? '') === '1' ? 'attachment' : 'inline';
    header('Content-Type: application/pdf');
    header('Content-Length: ' . $fileSize);
    header('Content-Disposition: ' . $disposition . '; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($filePath);
} catch (Throwable $exception) {
    $reference = admin_log_exception($exception, 'invoice_download');
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Invoice tidak dapat disajikan.",
        "reference" => $reference
    ]);
}
