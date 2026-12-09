<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/admin_support.php';
require_once __DIR__ . '/installment_service.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    admin_error(405, 'Method tidak diizinkan.');
}

$role = $_SESSION['role'] ?? '';
$userId = $_SESSION['user_id'] ?? '';
if (!in_array($role, ['admin', 'tenant'], true) || !is_string($userId) || $userId === '') {
    admin_error(401, 'Silakan masuk terlebih dahulu.');
}
kosans_require_role($role);

if (!installment_schema_is_available($pdo)) {
    admin_error(503, 'Fitur cicilan belum diaktifkan pada database ini.');
}

$letterId = $_GET['id'] ?? null;
if (!is_string($letterId) || !preg_match('/^[1-9][0-9]{0,18}$/D', $letterId)) {
    admin_error(400, 'ID Surat Tagihan Cicilan tidak valid.');
}

try {
    $sql = "
        SELECT
            s.id_surat,
            s.nomor_surat,
            s.file_pdf,
            s.sha256,
            s.status_penerbitan
        FROM surat_tagihan_cicilan s
        JOIN cicilan_jadwal j ON j.id_jadwal = s.id_jadwal
        JOIN cicilan_pengajuan ca ON ca.id_pengajuan = j.id_pengajuan
        JOIN pembayaran p ON p.id_pembayaran = j.id_pembayaran_induk
        JOIN detail_sewa ds
            ON ds.id_sewa = p.id_sewa
           AND ds.id_customer = ca.id_customer
        WHERE s.id_surat = ?
          AND ca.status IN ('Aktif', 'Selesai')
          AND s.status_penerbitan = 'Berhasil'
    ";
    $params = [$letterId];
    if ($role === 'tenant') {
        $sql .= " AND ds.id_customer = ?";
        $params[] = $userId;
    }

    $query = $pdo->prepare($sql);
    $query->execute($params);
    $letter = $query->fetch();
    if (!$letter) {
        admin_error(404, 'Surat Tagihan Cicilan tidak ditemukan atau belum tersedia.');
    }

    $path = installment_letter_private_file($letter['file_pdf']);
    if ($path === false || !hash_equals($letter['sha256'], (string) hash_file('sha256', $path))) {
        admin_error(404, 'File Surat Tagihan Cicilan tidak ditemukan atau rusak.');
    }
    $size = filesize($path);
    if ($size === false) {
        admin_error(404, 'File Surat Tagihan Cicilan tidak dapat dibaca.');
    }

    $filename = preg_replace('/[^A-Za-z0-9_-]/', '_', $letter['nomor_surat']) . '.pdf';
    $disposition = ($_GET['download'] ?? '') === '1' ? 'attachment' : 'inline';
    header('Content-Type: application/pdf');
    header('Content-Length: ' . $size);
    header('Content-Disposition: ' . $disposition . '; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
} catch (Throwable $exception) {
    $reference = admin_log_exception($exception, 'installment_letter_download');
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Surat Tagihan Cicilan tidak dapat disajikan.',
        'reference' => $reference
    ]);
}
