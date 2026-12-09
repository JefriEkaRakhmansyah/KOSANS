<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$_SERVER['REQUEST_METHOD'] = 'GET';
if (empty($_SERVER['DOCUMENT_ROOT'])) {
    $configuredDocumentRoot = getenv('DOCUMENT_ROOT');
    $_SERVER['DOCUMENT_ROOT'] = is_string($configuredDocumentRoot) && $configuredDocumentRoot !== ''
        ? $configuredDocumentRoot
        : dirname(dirname(__DIR__));
}

require_once dirname(__DIR__) . '/api/config.php';
require_once dirname(__DIR__) . '/api/invoice_service.php';

try {
    $report = invoice_reconcile_files($pdo);
    $encodedReport = json_encode($report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!is_string($encodedReport)) {
        throw new RuntimeException('Laporan rekonsiliasi tidak dapat dienkode.');
    }

    fwrite(STDOUT, $encodedReport . PHP_EOL);
    error_log('KOSANS invoice storage reconciliation report=' . $encodedReport);
} catch (Throwable $exception) {
    $reference = admin_log_exception($exception, 'invoice_reconcile');
    fwrite(STDERR, 'Rekonsiliasi file invoice gagal. Referensi: ' . $reference . PHP_EOL);
    exit(1);
}
