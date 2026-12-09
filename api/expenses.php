<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/admin_support.php';
require_once __DIR__ . '/expense_service.php';

$method = $_SERVER['REQUEST_METHOD'] ?? '';
$action = $_GET['action'] ?? '';
kosans_require_role('admin');

try {
    if ($method === 'GET') {
        if ($action === 'init') {
            admin_json(200, ['success' => true] + expense_init_data($pdo, $_GET));
        }
        if ($action === 'detail') {
            admin_json(200, ['success' => true] + expense_detail($pdo, $_GET['id'] ?? null));
        }
        admin_error(404, 'Aksi API pengeluaran tidak ditemukan.');
    }

    if ($method !== 'POST') {
        admin_error(405, 'Method tidak diizinkan.');
    }
    kosans_require_same_origin();

    $adminId = $_SESSION['user_id'];
    if ($action === 'cancel') {
        $data = admin_read_json();
        if (array_diff(array_keys($data), ['id', 'reason'])) {
            admin_error(400, 'Permintaan memuat field yang tidak diizinkan.');
        }
        $result = expense_cancel($pdo, $adminId, $data['id'] ?? null, $data['reason'] ?? null);
        admin_json(200, ['success' => true, 'message' => 'Pengeluaran dibatalkan dan riwayatnya tetap tersimpan.'] + $result);
    }

    if (!in_array($action, ['create', 'update'], true)) {
        admin_error(404, 'Aksi API pengeluaran tidak ditemukan.');
    }
    $contentType = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
    if (strpos($contentType, 'multipart/form-data') !== 0) {
        admin_error(415, 'Gunakan formulir upload yang didukung untuk menyimpan pengeluaran.');
    }

    $upload = admin_validate_upload('evidence');
    if ($upload !== null) {
        $upload['original_name'] = $_FILES['evidence']['name'];
    }
    if ($action === 'create') {
        $result = expense_create($pdo, $adminId, $_POST, $upload);
        admin_json(201, ['success' => true, 'message' => 'Pengeluaran berhasil dicatat.'] + $result);
    }
    $result = expense_update($pdo, $adminId, $_POST['id'] ?? null, array_diff_key($_POST, ['id' => true]), $upload);
    admin_json(200, ['success' => true, 'message' => 'Pengeluaran berhasil diperbarui.'] + $result);
} catch (KosansExpenseException $exception) {
    admin_error($exception->httpStatus, $exception->getMessage());
} catch (Throwable $exception) {
    $reference = expense_log_exception($exception, $action);
    admin_json(500, [
        'success' => false,
        'message' => 'Permintaan pengeluaran gagal diproses.',
        'reference' => $reference
    ]);
}
