<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/admin_support.php';
require_once __DIR__ . '/invoice_service.php';
require_once __DIR__ . '/installment_service.php';
require_once __DIR__ . '/password_reset_service.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

kosans_require_role('admin');

if ($method === 'GET' && $action === 'init') {
    try {
        $rooms = $pdo->query("SELECT k.id_kamar, k.no_kamar AS no, SUBSTRING(k.id_jenis_kos, 4, 1) AS grade, j.harga AS price, k.status, COALESCE(c.nama, '-') AS resident FROM kamar k JOIN jenis_kos j ON k.id_jenis_kos = j.id_jenis_kos LEFT JOIN detail_sewa ds ON k.id_kamar = ds.id_kamar AND ds.status = 'Aktif' LEFT JOIN customer c ON ds.id_customer = c.id_customer ORDER BY k.no_kamar ASC")->fetchAll();

        $residents = $pdo->query("SELECT c.id_customer AS id, c.nama AS name, c.email, c.username, COALESCE(k.no_kamar, '-') AS room, c.no_telepon AS phone, c.status_akun AS status, c.foto_ktp, c.file_perjanjian FROM customer c LEFT JOIN detail_sewa ds ON c.id_customer = ds.id_customer AND ds.status = 'Aktif' LEFT JOIN kamar k ON ds.id_kamar = k.id_kamar ORDER BY c.nama ASC")->fetchAll();

        $installmentSchemaAvailable = installment_schema_is_available($pdo);
        $installmentBillFields = $installmentSchemaAvailable
            ? "
                p.id_pembayaran_induk,
                p.nomor_cicilan,
                parent_ca.id_pengajuan AS installment_application_id,
                CASE
                    WHEN p.id_pembayaran_induk IS NULL THEN parent_ca.status
                    ELSE child_ca.status
                END AS installment_status,
                EXISTS (
                    SELECT 1
                    FROM cicilan_jadwal completed_j
                    WHERE completed_j.id_pembayaran_induk = p.id_pembayaran
                ) AS has_installments,
            "
            : "
                NULL AS id_pembayaran_induk,
                NULL AS nomor_cicilan,
                NULL AS installment_application_id,
                NULL AS installment_status,
                0 AS has_installments,
            ";
        $installmentBillJoins = $installmentSchemaAvailable
            ? "
                LEFT JOIN cicilan_pengajuan parent_ca
                    ON parent_ca.id_pembayaran_induk = p.id_pembayaran
                   AND parent_ca.status IN ('Menunggu admin', 'Menunggu penghuni', 'Aktif')
                LEFT JOIN cicilan_pengajuan child_ca
                    ON child_ca.id_pembayaran_induk = p.id_pembayaran_induk
                   AND child_ca.status IN ('Aktif', 'Selesai')
            "
            : '';

        $bills = $pdo->query("
            SELECT
                p.id_pembayaran AS id,
                p.kode_tagihan AS display_id,
                c.nama AS name,
                k.no_kamar AS room,
                c.no_telepon AS phone,
                p.periode AS period,
                p.nominal AS amount,
                p.jatuh_tempo AS due,
                p.status,
                p.catatan AS note,
                p.metode_pembayaran AS method,
                p.tanggal_bayar AS reported_at,
                p.tanggal_konfirmasi AS confirmed_at,
                $installmentBillFields
                a.nama AS confirmed_by,
                i.id_invoice AS invoice_id,
                i.kode_invoice AS display_invoice_id,
                i.nomor_invoice AS invoice_number,
                i.status_penerbitan AS invoice_status,
                i.file_pdf AS invoice_file_pdf,
                s.status_verifikasi AS invoice_snapshot_status
            FROM pembayaran p
            JOIN detail_sewa ds ON p.id_sewa = ds.id_sewa
            JOIN customer c ON ds.id_customer = c.id_customer
            JOIN kamar k ON ds.id_kamar = k.id_kamar
            LEFT JOIN admin a ON p.id_admin_konfirmasi = a.id_admin
            LEFT JOIN invoice i ON i.id_pembayaran = p.id_pembayaran
            LEFT JOIN invoice_snapshot s ON s.id_invoice = i.id_invoice
            $installmentBillJoins
            ORDER BY p.created_at DESC
        ")->fetchAll();
        foreach ($bills as &$bill) {
            $path = isset($bill['invoice_id']) ? invoice_private_file($bill['invoice_file_pdf']) : false;
            $bill['invoice_file_available'] = invoice_pdf_reference_is_valid(
                $pdo,
                $bill['invoice_id'] ?? null,
                $bill['invoice_file_pdf'] ?? null,
                $path
            );
        }
        unset($bill);
        $installmentApplications = $installmentSchemaAvailable
            ? installment_application_data($pdo)
            : [];

        $reservations = $pdo->query("SELECT r.id_reservasi AS id, c.nama AS name, r.jenis_pengajuan AS type, r.tanggal_mulai AS date, r.durasi_keterangan AS duration, r.catatan AS note, r.status FROM reservasi r JOIN customer c ON r.id_customer = c.id_customer ORDER BY r.created_at DESC")->fetchAll();

        $repairs = $pdo->query("
            SELECT
                kl.id_keluhan AS id,
                c.nama AS name,
                COALESCE(k.no_kamar, '-') AS room,
                kl.lokasi AS area,
                kl.deskripsi AS `desc`,
                DATE_FORMAT(kl.tanggal_lapor, '%d %b %Y %H:%i') AS date,
                kl.status
            FROM keluhan kl
            JOIN customer c ON kl.id_customer = c.id_customer
            LEFT JOIN detail_sewa ds ON c.id_customer = ds.id_customer AND ds.status = 'Aktif'
            LEFT JOIN kamar k ON ds.id_kamar = k.id_kamar
            ORDER BY kl.tanggal_lapor DESC
        ")->fetchAll();

        $announcements = $pdo->query("SELECT id_pengumuman AS id, judul AS title, tanggal AS date, isi AS body FROM pengumuman ORDER BY tanggal DESC, created_at DESC")->fetchAll();
        $messages = $pdo->query("SELECT id_pesan AS id, DATE_FORMAT(tanggal, '%d %b %Y %H:%i') AS date, nama AS name, email, no_kontak AS phone, subjek AS subject, pesan AS message, status FROM pesan_kontak ORDER BY tanggal DESC")->fetchAll();
        $passwordResetEnabled = kosans_password_reset_schema_enabled($pdo);
        $passwordResetRequests = [];
        if ($passwordResetEnabled) {
            kosans_password_reset_expire_overdue($pdo);
            $passwordResetRequests = $pdo->query("
                SELECT
                    r.id_reset_request AS id,
                    r.id_customer,
                    c.nama AS resident_name,
                    c.email,
                    c.username,
                    c.no_telepon AS phone,
                    r.status,
                    r.requested_at,
                    r.decided_at,
                    r.expires_at,
                    r.used_at,
                    r.processed_by_admin,
                    a.nama AS processed_by_admin_name
                FROM password_reset_requests r
                JOIN customer c ON c.id_customer = r.id_customer
                LEFT JOIN admin a ON a.id_admin = r.processed_by_admin
                ORDER BY r.requested_at DESC, r.id_reset_request DESC
            ")->fetchAll();
        }

        admin_json(200, [
            "success" => true,
            "rooms" => $rooms,
            "residents" => $residents,
            "bills" => $bills,
            "installment_applications" => $installmentApplications,
            "reservations" => $reservations,
            "repairs" => $repairs,
            "announcements" => $announcements,
            "contact_messages" => $messages,
            "password_reset_enabled" => $passwordResetEnabled,
            "password_reset_requests" => $passwordResetRequests
        ]);
    } catch (Throwable $exception) {
        $reference = admin_log_exception($exception, 'init');
        admin_json(500, [
            "success" => false,
            "message" => "Data admin tidak dapat dimuat.",
            "reference" => $reference
        ]);
    }
}

if ($method !== 'POST') {
    admin_error(405, "Method tidak diizinkan.");
}

kosans_require_same_origin();

$createdFiles = [];
try {
    if ($action === 'add_resident') {
        $contentType = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
        if (strpos($contentType, 'multipart/form-data') !== 0) {
            admin_error(415, "Gunakan format multipart/form-data untuk menambah penghuni.");
        }

        $name = admin_required_text($_POST['name'] ?? null, 'Nama', 50);
        $email = admin_required_text($_POST['email'] ?? null, 'Email', 50);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            admin_error(400, "Format email tidak valid.");
        }

        $phone = admin_required_text($_POST['phone'] ?? null, 'Nomor telepon', 20);
        $digits = preg_replace('/\D/', '', $phone);
        if (!preg_match('/^\+?[0-9][0-9 ()-]*$/', $phone) || strlen($digits) < 7) {
            admin_error(400, "Format nomor telepon tidak valid.");
        }

        $roomId = admin_id($_POST['room'] ?? null, 'ID kamar');
        $username = admin_required_text($_POST['username'] ?? null, 'Username', 50);
        if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
            admin_error(400, "Username hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung (3-50 karakter).");
        }

        $rawPass = $_POST['password'] ?? null;
        if (!is_string($rawPass) || strlen($rawPass) < 6 || strlen($rawPass) > 72) {
            admin_error(400, "Password harus berisi 6-72 byte.");
        }

        $leaseEnd = admin_date($_POST['leaseEnd'] ?? null, 'Tanggal keluar');
        if ($leaseEnd <= date('Y-m-d')) {
            admin_error(400, "Tanggal keluar harus setelah hari ini.");
        }

        $ktpUpload = admin_validate_upload('ktp');
        $agreementUpload = admin_validate_upload('agreement');

        $pdo->beginTransaction();
        $identityCheck = $pdo->prepare("SELECT id_customer FROM customer WHERE username = ? OR email = ? LIMIT 1 FOR UPDATE");
        $identityCheck->execute([$username, $email]);
        if ($identityCheck->fetch()) {
            $pdo->rollBack();
            admin_error(409, "Email atau username sudah digunakan.");
        }

        $roomCheck = $pdo->prepare("SELECT id_kamar FROM kamar WHERE id_kamar = ? AND status = 'Kosong' FOR UPDATE");
        $roomCheck->execute([$roomId]);
        $room = $roomCheck->fetch();
        if (!$room) {
            $pdo->rollBack();
            admin_error(409, "Kamar tidak tersedia. Muat ulang data kamar dan coba kembali.");
        }

        $activeLeaseCheck = $pdo->prepare("SELECT 1 FROM detail_sewa WHERE id_kamar = ? AND status = 'Aktif' LIMIT 1 FOR UPDATE");
        $activeLeaseCheck->execute([$room['id_kamar']]);
        if ($activeLeaseCheck->fetchColumn()) {
            $pdo->rollBack();
            admin_error(409, "Kamar sudah memiliki penghuni aktif.");
        }

        $ktp = $ktpUpload === null ? null : admin_store_upload($ktpUpload);
        if ($ktp !== null) {
            $createdFiles[] = $ktp['private_path'];
        }
        $agreement = $agreementUpload === null ? null : admin_store_upload($agreementUpload);
        if ($agreement !== null) {
            $createdFiles[] = $agreement['private_path'];
        }

        $idCustomer = kosans_allocate_id($pdo, 'customer');
        $idLease = kosans_allocate_id($pdo, 'detail_sewa');
        $customerInsert = $pdo->prepare("INSERT INTO customer (id_customer, nama, email, no_telepon, username, password, foto_ktp, file_perjanjian, status_akun) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Aktif')");
        $customerInsert->execute([
            $idCustomer,
            $name,
            $email,
            $phone,
            $username,
            password_hash($rawPass, PASSWORD_DEFAULT),
            $ktp['database_path'] ?? null,
            $agreement['database_path'] ?? null
        ]);

        $leaseInsert = $pdo->prepare("INSERT INTO detail_sewa (id_sewa, id_customer, id_kamar, status, tanggal_masuk, tanggal_keluar) VALUES (?, ?, ?, 'Aktif', CURDATE(), ?)");
        $leaseInsert->execute([$idLease, $idCustomer, $room['id_kamar'], $leaseEnd]);

        $roomUpdate = $pdo->prepare("UPDATE kamar SET status = 'Terisi' WHERE id_kamar = ? AND status = 'Kosong'");
        $roomUpdate->execute([$room['id_kamar']]);
        if ($roomUpdate->rowCount() !== 1) {
            throw new RuntimeException('Kamar berubah status selama proses penambahan penghuni.');
        }

        $pdo->commit();
        admin_json(201, ["success" => true]);
    }

    $data = admin_read_json();

    switch ($action) {
        case 'approve_password_reset':
            if (!kosans_password_reset_schema_enabled($pdo)) {
                admin_error(503, "Fitur reset password belum diaktifkan.");
            }
            $requestId = filter_var($data['requestId'] ?? null, FILTER_VALIDATE_INT);
            if ($requestId === false || $requestId === null || $requestId < 1) {
                admin_error(400, "ID permintaan reset tidak valid.");
            }
            try {
                $temporaryPassword = kosans_password_reset_issue_temporary_password(
                    $pdo,
                    (int) $requestId,
                    (string) $_SESSION['user_id']
                );
            } catch (DomainException $exception) {
                admin_error(409, $exception->getMessage());
            } catch (Throwable $exception) {
                $reference = admin_log_exception($exception, 'approve_password_reset');
                admin_json(500, [
                    "success" => false,
                    "message" => "Password sementara tidak dapat diterbitkan.",
                    "reference" => $reference
                ]);
            }
            admin_json(200, [
                "success" => true,
                "temporaryPassword" => $temporaryPassword,
                "expiresInHours" => 24
            ]);

        case 'reject_password_reset':
            if (!kosans_password_reset_schema_enabled($pdo)) {
                admin_error(503, "Fitur reset password belum diaktifkan.");
            }
            $requestId = filter_var($data['requestId'] ?? null, FILTER_VALIDATE_INT);
            if ($requestId === false || $requestId === null || $requestId < 1) {
                admin_error(400, "ID permintaan reset tidak valid.");
            }
            try {
                kosans_password_reset_reject_request(
                    $pdo,
                    (int) $requestId,
                    (string) $_SESSION['user_id']
                );
            } catch (DomainException $exception) {
                admin_error(409, $exception->getMessage());
            } catch (Throwable $exception) {
                $reference = admin_log_exception($exception, 'reject_password_reset');
                admin_json(500, [
                    "success" => false,
                    "message" => "Permintaan reset tidak dapat ditolak.",
                    "reference" => $reference
                ]);
            }
            admin_json(200, [
                "success" => true,
                "message" => "Permintaan reset password ditolak."
            ]);
        case 'update_resident':
            $allowedFields = ['id', 'name', 'email', 'phone'];
            if (array_diff(array_keys($data), $allowedFields)) {
                admin_error(400, "Field permintaan tidak diizinkan.");
            }
            if (!array_key_exists('phone', $data)) {
                admin_error(400, "Nomor telepon wajib dikirim; gunakan string kosong untuk menghapusnya.");
            }

            $id = admin_id($data['id'] ?? null, 'ID penghuni');
            $name = admin_required_text($data['name'] ?? null, 'Nama', 50);
            $email = admin_required_text($data['email'] ?? null, 'Email', 50);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                admin_error(400, "Format email tidak valid.");
            }

            $phone = admin_optional_text($data['phone'], 'Nomor telepon', 20);
            if ($phone !== '') {
                $digits = preg_replace('/\D/', '', $phone);
                if (!preg_match('/^\+?[0-9][0-9 ()-]*$/', $phone) || strlen($digits) < 7) {
                    admin_error(400, "Format nomor telepon tidak valid.");
                }
            }

            $pdo->beginTransaction();
            $residentQuery = $pdo->prepare("SELECT id_customer FROM customer WHERE id_customer = ? FOR UPDATE");
            $residentQuery->execute([$id]);
            if (!$residentQuery->fetch()) {
                $pdo->rollBack();
                admin_error(404, "Penghuni tidak ditemukan.");
            }

            $emailQuery = $pdo->prepare("SELECT id_customer FROM customer WHERE LOWER(TRIM(email)) = LOWER(?) AND id_customer <> ? LIMIT 1 FOR UPDATE");
            $emailQuery->execute([$email, $id]);
            if ($emailQuery->fetch()) {
                $pdo->rollBack();
                admin_error(409, "Email sudah digunakan akun lain.");
            }

            $update = $pdo->prepare("UPDATE customer SET nama = ?, email = ?, no_telepon = ? WHERE id_customer = ?");
            $update->execute([$name, $email, $phone === '' ? null : $phone, $id]);
            $pdo->commit();
            admin_json(200, [
                "success" => true,
                "message" => "Data penghuni berhasil diperbarui."
            ]);

        case 'del_resident':
            $id = admin_id($data['id'] ?? null, 'ID penghuni');
            $pdo->beginTransaction();

            $customerQuery = $pdo->prepare("SELECT id_customer FROM customer WHERE id_customer = ? FOR UPDATE");
            $customerQuery->execute([$id]);
            if (!$customerQuery->fetch()) {
                $pdo->rollBack();
                admin_error(404, "Penghuni tidak ditemukan.");
            }

            $leasesQuery = $pdo->prepare("SELECT id_sewa, id_kamar FROM detail_sewa WHERE id_customer = ? AND status = 'Aktif' FOR UPDATE");
            $leasesQuery->execute([$id]);
            $leases = $leasesQuery->fetchAll();

            foreach ($leases as $lease) {
                $roomQuery = $pdo->prepare("SELECT status FROM kamar WHERE id_kamar = ? FOR UPDATE");
                $roomQuery->execute([$lease['id_kamar']]);
                $roomStatus = $roomQuery->fetchColumn();

                $leaseUpdate = $pdo->prepare("UPDATE detail_sewa SET status = 'Selesai', tanggal_keluar = CURDATE() WHERE id_sewa = ? AND status = 'Aktif'");
                $leaseUpdate->execute([$lease['id_sewa']]);
                if ($leaseUpdate->rowCount() !== 1) {
                    throw new RuntimeException('Kontrak aktif berubah saat penghuni dinonaktifkan.');
                }

                if ($roomStatus === 'Terisi') {
                    $pdo->prepare("UPDATE kamar SET status = 'Kosong' WHERE id_kamar = ? AND status = 'Terisi'")
                        ->execute([$lease['id_kamar']]);
                }
            }

            $pdo->prepare("UPDATE customer SET status_akun = 'Nonaktif' WHERE id_customer = ?")->execute([$id]);
            $pdo->commit();
            admin_json(200, [
                "success" => true,
                "message" => "Akun dinonaktifkan; riwayat sewa dan transaksi tetap dipertahankan."
            ]);

        case 'add_bill':
            $residentId = admin_id($data['residentId'] ?? null, 'ID penghuni');
            $period = admin_required_text($data['period'] ?? null, 'Periode', 50);
            $amount = admin_money($data['amount'] ?? null);
            $due = admin_date($data['due'] ?? null, 'Tanggal jatuh tempo');
            $note = admin_optional_text($data['note'] ?? null, 'Catatan', 5000);

            $pdo->beginTransaction();
            $leaseQuery = $pdo->prepare("SELECT id_sewa FROM detail_sewa WHERE id_customer = ? AND status = 'Aktif' LIMIT 1 FOR UPDATE");
            $leaseQuery->execute([$residentId]);
            $lease = $leaseQuery->fetch();
            if (!$lease) {
                $pdo->rollBack();
                admin_error(409, "Penghuni belum memiliki kontrak sewa aktif.");
            }

            $idPayment = kosans_allocate_id($pdo, 'tagihan');
            $displayId = $idPayment;
            $insert = $pdo->prepare("INSERT INTO pembayaran (id_pembayaran, kode_tagihan, id_sewa, periode, nominal, jatuh_tempo, status, catatan) VALUES (?, ?, ?, ?, ?, ?, 'Menunggu', ?)");
            $insert->execute([$idPayment, $displayId, $lease['id_sewa'], $period, $amount, $due, $note]);
            $pdo->commit();
            admin_json(201, ["success" => true, "displayId" => $displayId]);

        case 'confirm_payment':
            $id = admin_id($data['id'] ?? null, 'ID pembayaran');
            $method = admin_required_text($data['method'] ?? null, 'Metode pembayaran', 20);
            if (!in_array($method, ['QRIS', 'Offline'], true)) {
                admin_error(400, "Metode pembayaran tidak valid.");
            }
            $adminId = admin_id($_SESSION['user_id'] ?? null, 'ID admin');
            try {
                $result = admin_confirm_payment_and_issue_invoice($pdo, $id, $adminId, $method);
            } catch (KosansInvoiceActionException $exception) {
                admin_error($exception->httpStatus, $exception->getMessage());
            }
            admin_json(200, array_merge(["success" => true], $result));

        case 'approve_installment':
        case 'reject_installment':
        case 'revise_installment':
            if (!installment_schema_is_available($pdo)) {
                admin_error(503, 'Fitur cicilan belum diaktifkan pada database ini.');
            }
            $adminId = admin_id($_SESSION['user_id'] ?? null, 'ID admin');
            try {
                $result = installment_admin_decision($pdo, $adminId, $action, $data);
            } catch (KosansInstallmentException $exception) {
                admin_error($exception->httpStatus, $exception->getMessage());
            }
            $message = $result['activated']
                ? ($result['documentsReady']
                    ? 'Jadwal cicilan aktif dan Surat Tagihan Cicilan telah diterbitkan.'
                    : 'Jadwal cicilan aktif, tetapi sebagian Surat Tagihan Cicilan gagal dibuat. Admin dapat mencoba kembali.')
                : ($action === 'revise_installment'
                    ? 'Usulan baru tersimpan dan menunggu persetujuan penghuni.'
                    : ($action === 'reject_installment'
                        ? 'Pengajuan cicilan ditolak.'
                        : 'Pengajuan cicilan disetujui.'));
            admin_json(200, array_merge([
                "success" => true,
                "message" => $message
            ], $result));

        case 'retry_installment_letters':
            if (!installment_schema_is_available($pdo)) {
                admin_error(503, 'Fitur cicilan belum diaktifkan pada database ini.');
            }
            $adminId = admin_id($_SESSION['user_id'] ?? null, 'ID admin');
            try {
                $result = installment_retry_letters($pdo, $adminId, $data);
            } catch (KosansInstallmentException $exception) {
                admin_error($exception->httpStatus, $exception->getMessage());
            }
            admin_json(200, array_merge([
                "success" => true,
                "message" => $result['documentsReady']
                    ? 'Surat Tagihan Cicilan tersedia.'
                    : 'Sebagian Surat Tagihan Cicilan belum berhasil dibuat.'
            ], $result));

        case 'reject_payment':
            $id = admin_id($data['id'] ?? null, 'ID pembayaran');
            $reason = admin_required_text($data['reason'] ?? null, 'Alasan penolakan', 1000);
            $pdo->beginTransaction();
            $parentId = installment_lock_parent_for_payment($pdo, $id);
            $paymentQuery = $pdo->prepare("SELECT status, catatan FROM pembayaran WHERE id_pembayaran = ? FOR UPDATE");
            $paymentQuery->execute([$id]);
            $payment = $paymentQuery->fetch();
            if (!$payment) {
                $pdo->rollBack();
                admin_error(404, "Pembayaran tidak ditemukan.");
            }
            if ($parentId === null && installment_is_open_parent($pdo, $id)) {
                $pdo->rollBack();
                admin_error(409, "Tolak pengajuan cicilan, bukan tagihan induk yang sedang dalam proses cicilan.");
            }
            if ($payment['status'] === 'Lunas') {
                $pdo->rollBack();
                admin_error(409, "Pembayaran Lunas tidak dapat ditolak.");
            }
            if ($payment['status'] === 'Ditolak') {
                $pdo->rollBack();
                admin_error(409, "Pembayaran sudah ditolak.");
            }
            if (!in_array($payment['status'], ['Menunggu', 'Menunggu verifikasi admin'], true)) {
                $pdo->rollBack();
                admin_error(409, "Status pembayaran tidak dapat ditolak.");
            }

            $existingNote = trim((string) ($payment['catatan'] ?? ''));
            $rejectionNote = "Alasan penolakan admin: " . $reason;
            $combinedNote = $existingNote === ''
                ? $rejectionNote
                : $existingNote . "\n" . $rejectionNote;
            $update = $pdo->prepare("UPDATE pembayaran SET status = 'Ditolak', catatan = ? WHERE id_pembayaran = ?");
            $update->execute([$combinedNote, $id]);
            $pdo->commit();
            admin_json(200, ["success" => true, "message" => "Pembayaran ditolak; alasan tersedia untuk penghuni."]);

        case 'retry_invoice':
            $id = admin_id($data['id'] ?? null, 'ID pembayaran');
            $method = $data['method'] ?? null;
            if ($method !== null && !in_array($method, ['QRIS', 'Offline'], true)) {
                admin_error(400, "Metode pembayaran tidak valid.");
            }
            try {
                $adminId = admin_id($_SESSION['user_id'] ?? null, 'ID admin');
                $result = admin_retry_invoice($pdo, $id, $method, $adminId);
            } catch (KosansInvoiceActionException $exception) {
                admin_error($exception->httpStatus, $exception->getMessage());
            }
            admin_json(200, array_merge(["success" => true], $result));

        case 'correct_invoice_snapshot':
            $id = admin_id($data['id'] ?? null, 'ID invoice');
            $changesValue = $data['changes'] ?? null;
            $changes = is_object($changesValue)
                ? (array) $changesValue
                : (is_array($changesValue) ? $changesValue : []);
            $reason = admin_required_text($data['reason'] ?? null, 'Alasan koreksi', 2000);
            $evidence = admin_required_text($data['evidence'] ?? null, 'Sumber bukti', 1000);
            $adminId = admin_id($_SESSION['user_id'] ?? null, 'ID admin');
            try {
                $result = invoice_record_snapshot_correction($pdo, $id, $changes, $reason, $evidence, $adminId);
            } catch (KosansInvoiceActionException $exception) {
                admin_error($exception->httpStatus, $exception->getMessage());
            }
            admin_json(201, [
                "success" => true,
                "revision" => $result['revision'],
                "message" => "Koreksi snapshot dicatat tanpa mengubah snapshot asli atau riwayat pembayaran."
            ]);

        case 'update_reservation':
            $id = admin_id($data['id'] ?? null, 'ID reservasi');
            $status = admin_required_text($data['status'] ?? null, 'Status', 20);
            if (!in_array($status, ['Menunggu', 'Disetujui', 'Ditolak'], true)) {
                admin_error(400, "Status reservasi tidak valid.");
            }
            if ($status === 'Menunggu') {
                admin_json(409, [
                    "success" => false,
                    "code" => "invalid_transition",
                    "message" => "Transisi status reservasi tidak diizinkan."
                ]);
            }

            $update = $pdo->prepare("UPDATE reservasi SET status = ? WHERE id_reservasi = ? AND status = 'Menunggu'");
            $update->execute([$status, $id]);
            if ($update->rowCount() === 1) {
                admin_json(200, [
                    "success" => true,
                    "message" => "Status reservasi berhasil diperbarui."
                ]);
            }

            $exists = $pdo->prepare("SELECT 1 FROM reservasi WHERE id_reservasi = ? LIMIT 1");
            $exists->execute([$id]);
            if (!$exists->fetchColumn()) {
                admin_error(404, "Reservasi tidak ditemukan.");
            }
            admin_json(409, [
                "success" => false,
                "code" => "status_conflict",
                "message" => "Status reservasi sudah berubah. Data terbaru perlu dimuat ulang."
            ]);

        case 'del_reservation':
            $id = admin_id($data['id'] ?? null, 'ID reservasi');
            $delete = $pdo->prepare("DELETE FROM reservasi WHERE id_reservasi = ?");
            $delete->execute([$id]);
            if ($delete->rowCount() !== 1) {
                admin_error(404, "Reservasi tidak ditemukan.");
            }
            admin_json(200, ["success" => true]);

        case 'update_repair':
            $id = admin_id($data['id'] ?? null, 'ID keluhan');
            $status = admin_required_text($data['status'] ?? null, 'Status', 30);
            if (!in_array($status, ['Belum ditangani', 'Diproses', 'Selesai'], true)) {
                admin_error(400, "Status keluhan tidak valid.");
            }
            if ($status === 'Belum ditangani') {
                admin_json(409, [
                    "success" => false,
                    "code" => "invalid_transition",
                    "message" => "Transisi status keluhan tidak diizinkan."
                ]);
            }

            $expectedStatus = $status === 'Diproses' ? 'Belum ditangani' : 'Diproses';
            $update = $pdo->prepare("UPDATE keluhan SET status = ? WHERE id_keluhan = ? AND status = ?");
            $update->execute([$status, $id, $expectedStatus]);
            if ($update->rowCount() === 1) {
                admin_json(200, [
                    "success" => true,
                    "message" => "Status keluhan berhasil diperbarui."
                ]);
            }

            $exists = $pdo->prepare("SELECT 1 FROM keluhan WHERE id_keluhan = ? LIMIT 1");
            $exists->execute([$id]);
            if (!$exists->fetchColumn()) {
                admin_error(404, "Keluhan tidak ditemukan.");
            }
            admin_json(409, [
                "success" => false,
                "code" => "status_conflict",
                "message" => "Status keluhan sudah berubah. Data terbaru perlu dimuat ulang."
            ]);

        case 'del_repair':
            $id = admin_id($data['id'] ?? null, 'ID keluhan');
            $delete = $pdo->prepare("DELETE FROM keluhan WHERE id_keluhan = ?");
            $delete->execute([$id]);
            if ($delete->rowCount() !== 1) {
                admin_error(404, "Keluhan tidak ditemukan.");
            }
            admin_json(200, ["success" => true]);

        case 'add_ann':
            $title = admin_required_text($data['title'] ?? null, 'Judul', 150);
            $date = admin_date($data['date'] ?? null, 'Tanggal');
            $body = admin_required_text($data['body'] ?? null, 'Isi pengumuman', 60000);
            $idAnnouncement = kosans_allocate_id($pdo, 'pengumuman');
            $insert = $pdo->prepare("INSERT INTO pengumuman (id_pengumuman, judul, tanggal, isi) VALUES (?, ?, ?, ?)");
            $insert->execute([$idAnnouncement, $title, $date, $body]);
            admin_json(201, ["success" => true]);

        case 'del_ann':
            $id = admin_id($data['id'] ?? null, 'ID pengumuman');
            $delete = $pdo->prepare("DELETE FROM pengumuman WHERE id_pengumuman = ?");
            $delete->execute([$id]);
            if ($delete->rowCount() !== 1) {
                admin_error(404, "Pengumuman tidak ditemukan.");
            }
            admin_json(200, ["success" => true]);

        case 'read_msg':
            $id = admin_id($data['id'] ?? null, 'ID pesan');
            $exists = $pdo->prepare("SELECT 1 FROM pesan_kontak WHERE id_pesan = ? LIMIT 1");
            $exists->execute([$id]);
            if (!$exists->fetchColumn()) {
                admin_error(404, "Pesan tidak ditemukan.");
            }
            $pdo->prepare("UPDATE pesan_kontak SET status = 'Dibaca' WHERE id_pesan = ?")->execute([$id]);
            admin_json(200, ["success" => true]);

        case 'del_msg':
            $id = admin_id($data['id'] ?? null, 'ID pesan');
            $delete = $pdo->prepare("DELETE FROM pesan_kontak WHERE id_pesan = ?");
            $delete->execute([$id]);
            if ($delete->rowCount() !== 1) {
                admin_error(404, "Pesan tidak ditemukan.");
            }
            admin_json(200, ["success" => true]);

        case 'reset_password':
            $residentId = admin_id($data['residentId'] ?? null, 'ID penghuni');
            $newPassword = $data['password'] ?? null;
            if (!is_string($newPassword) || strlen($newPassword) < 6 || strlen($newPassword) > 72) {
                admin_error(400, "Password harus berisi 6-72 byte.");
            }
            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
            if (!is_string($passwordHash)) {
                admin_error(500, "Password penghuni tidak dapat diperbarui.");
            }
            if (kosans_password_reset_schema_enabled($pdo)) {
                $pdo->beginTransaction();
                $accountLock = $pdo->prepare(
                    "SELECT id_customer FROM customer WHERE id_customer = ? FOR UPDATE"
                );
                $accountLock->execute([$residentId]);
                if ($accountLock->fetchColumn() === false) {
                    $pdo->rollBack();
                    admin_error(404, "Akun penghuni tidak ditemukan.");
                }

                $staleRequests = $pdo->prepare(
                    "SELECT id_reset_request
                     FROM password_reset_requests
                     WHERE id_customer = ? AND status IN ('pending', 'approved')
                     FOR UPDATE"
                );
                $staleRequests->execute([$residentId]);
                $requestIds = $staleRequests->fetchAll(PDO::FETCH_COLUMN);
                $expireRequest = $pdo->prepare(
                    "UPDATE password_reset_requests
                     SET status = 'expired',
                         processed_by_admin = ?,
                         decided_at = CURRENT_TIMESTAMP,
                         temporary_password_hash = NULL
                     WHERE id_reset_request = ? AND id_customer = ?"
                );
                foreach ($requestIds as $requestId) {
                    $expireRequest->execute([$_SESSION['user_id'], $requestId, $residentId]);
                    kosans_password_reset_write_audit(
                        $pdo,
                        $residentId,
                        (int) $requestId,
                        'request_expired',
                        'admin',
                        (string) $_SESSION['user_id']
                    );
                }

                $update = $pdo->prepare(
                    "UPDATE customer
                     SET password = ?,
                         password_change_required = 0,
                         auth_version = auth_version + 1
                     WHERE id_customer = ?"
                );
                $update->execute([$passwordHash, $residentId]);
                if ($update->rowCount() !== 1) {
                    $pdo->rollBack();
                    admin_error(404, "Akun penghuni tidak ditemukan.");
                }
                kosans_password_reset_write_audit(
                    $pdo,
                    $residentId,
                    null,
                    'password_changed',
                    'admin',
                    (string) $_SESSION['user_id']
                );
                $pdo->commit();
            } else {
                $update = $pdo->prepare("UPDATE customer SET password = ? WHERE id_customer = ?");
                $update->execute([$passwordHash, $residentId]);
                if ($update->rowCount() !== 1) {
                    admin_error(404, "Akun penghuni tidak ditemukan.");
                }
            }
            admin_json(200, ["success" => true, "message" => "Password penghuni berhasil diperbarui."]);

        case 'update_room_status':
            $roomId = admin_id($data['id_kamar'] ?? null, 'ID kamar');
            $status = admin_required_text($data['status'] ?? null, 'Status', 30);
            $allowedStatuses = ['Kosong', 'Diperbaiki', 'Tidak Dapat Ditempati'];
            if (!in_array($status, $allowedStatuses, true)) {
                admin_error(400, "Status kamar tidak valid.");
            }

            $pdo->beginTransaction();
            $roomQuery = $pdo->prepare("SELECT status FROM kamar WHERE id_kamar = ? FOR UPDATE");
            $roomQuery->execute([$roomId]);
            $currentRoomStatus = $roomQuery->fetchColumn();
            if ($currentRoomStatus === false) {
                $pdo->rollBack();
                admin_error(404, "Kamar tidak ditemukan.");
            }
            $activeLease = $pdo->prepare("SELECT 1 FROM detail_sewa WHERE id_kamar = ? AND status = 'Aktif' LIMIT 1 FOR UPDATE");
            $activeLease->execute([$roomId]);
            if ($activeLease->fetchColumn()) {
                $pdo->rollBack();
                admin_error(409, "Status kamar tidak dapat diubah karena masih memiliki penghuni aktif.");
            }
            $pdo->prepare("UPDATE kamar SET status = ? WHERE id_kamar = ?")->execute([$status, $roomId]);
            $pdo->commit();
            admin_json(200, ["success" => true, "message" => "Status kamar berhasil diperbarui."]);

        default:
            admin_error(404, "Aksi API tidak ditemukan.");
    }
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    foreach ($createdFiles as $createdFile) {
        if (is_file($createdFile) && !unlink($createdFile)) {
            error_log('KOSANS could not remove an orphaned private upload after a database error.');
        }
    }

    $reference = admin_log_exception($exception, $action);
    if ($exception instanceof PDOException && $exception->getCode() === '23000') {
        admin_json(409, [
            "success" => false,
            "message" => "Data bertentangan dengan catatan yang sudah ada.",
            "reference" => $reference
        ]);
    }

    admin_json(500, [
        "success" => false,
        "message" => "Permintaan admin gagal diproses.",
        "reference" => $reference
    ]);
}
