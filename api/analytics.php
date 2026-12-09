<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/admin_support.php';
require_once __DIR__ . '/analytics_service.php';

kosans_require_role('admin');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    admin_error(405, 'Method tidak diizinkan.');
}

$period = $_GET['period'] ?? '7d';
if (!is_string($period) || !in_array($period, ['7d', '1m', '1y', 'all'], true)) {
    admin_error(400, 'Rentang waktu laporan tidak valid.');
}

try {
    admin_json(200, ['success' => true] + analytics_report_data($pdo, $period));
} catch (Throwable $exception) {
    $reference = bin2hex(random_bytes(8));
    $sqlState = 'n/a';
    if ($exception instanceof PDOException) {
        $errorInfo = $exception->errorInfo ?? [];
        $candidate = $errorInfo[0] ?? $exception->getCode();
        if (is_string($candidate) && preg_match('/^[A-Z0-9]{5}$/D', $candidate)) {
            $sqlState = $candidate;
        }
    }
    error_log(sprintf(
        'KOSANS analytics error ref=%s type=%s sqlstate=%s',
        $reference,
        get_class($exception),
        $sqlState
    ));
    admin_json(500, [
        'success' => false,
        'message' => 'Laporan tidak dapat dimuat. Silakan coba lagi.',
        'reference' => $reference,
    ]);
}
