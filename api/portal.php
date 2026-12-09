<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/invoice_service.php';
require_once __DIR__ . '/installment_service.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$idCust = $_SESSION['user_id'] ?? '';

kosans_require_role('tenant');

if ($method !== 'GET' && $method !== 'POST') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Method tidak diizinkan."]);
    exit;
}

$accountQuery = $pdo->prepare("SELECT status_akun FROM customer WHERE id_customer = ? LIMIT 1");
$accountQuery->execute([$idCust]);
if ($accountQuery->fetchColumn() !== 'Aktif') {
    http_response_code(403);
    echo json_encode(["success" => false, "message" => "Akun tidak aktif atau tidak ditemukan."]);
    exit;
}

if ($method === 'POST') {
    kosans_require_same_origin();
}

// 1. AMBIL SEMUA DATA PORTAL BERDASARKAN ID_CUSTOMER
if ($method === 'GET' && $action === 'init') {
    $profileQuery = $pdo->prepare("
        SELECT
            c.id_customer,
            c.nama AS name,
            COALESCE(k.no_kamar, '') AS room
        FROM customer c
        LEFT JOIN detail_sewa ds ON c.id_customer = ds.id_customer AND ds.status = 'Aktif'
        LEFT JOIN kamar k ON ds.id_kamar = k.id_kamar
        WHERE c.id_customer = ?
        LIMIT 1
    ");
    $profileQuery->execute([$idCust]);
    $profile = $profileQuery->fetch();
    if (!$profile) {
        http_response_code(403);
        echo json_encode(["success" => false, "message" => "Profil penghuni tidak ditemukan."]);
        exit;
    }

    // Ambil tagihan (pembayaran) milik penghuni ini
    $installmentSchemaAvailable = installment_schema_is_available($pdo);
    $installmentBillFields = $installmentSchemaAvailable
        ? "
            p.id_pembayaran_induk,
            p.nomor_cicilan,
            p.percobaan_cicilan,
            CASE
                WHEN p.id_pembayaran_induk IS NOT NULL AND p.percobaan_cicilan = (
                    SELECT MAX(latest_attempt.percobaan_cicilan)
                    FROM pembayaran latest_attempt
                    WHERE latest_attempt.id_pembayaran_induk = p.id_pembayaran_induk
                      AND latest_attempt.nomor_cicilan = p.nomor_cicilan
                ) THEN 1
                ELSE 0
            END AS latest_installment_attempt,
            CASE
                WHEN p.id_pembayaran_induk IS NULL THEN parent_ca.status
                ELSE child_ca.status
            END AS installment_status,
            EXISTS (
                SELECT 1
                FROM cicilan_jadwal completed_j
                WHERE completed_j.id_pembayaran_induk = p.id_pembayaran
            ) AS has_installments,
            st.id_surat AS installment_letter_id,
            st.nomor_surat AS installment_letter_number,
            st.status_penerbitan AS installment_letter_status
        "
        : "
            NULL AS id_pembayaran_induk,
            NULL AS nomor_cicilan,
            NULL AS percobaan_cicilan,
            0 AS latest_installment_attempt,
            NULL AS installment_status,
            0 AS has_installments,
            NULL AS installment_letter_id,
            NULL AS installment_letter_number,
            NULL AS installment_letter_status
        ";
    $installmentBillJoins = $installmentSchemaAvailable
        ? "
            LEFT JOIN cicilan_pengajuan parent_ca
                ON parent_ca.id_pembayaran_induk = p.id_pembayaran
               AND parent_ca.status IN ('Menunggu admin', 'Menunggu penghuni', 'Aktif')
            LEFT JOIN cicilan_pengajuan child_ca
                ON child_ca.id_pembayaran_induk = p.id_pembayaran_induk
               AND child_ca.status IN ('Aktif', 'Selesai')
            LEFT JOIN cicilan_jadwal cj
                ON cj.id_pembayaran_induk = p.id_pembayaran_induk
               AND cj.nomor_cicilan = p.nomor_cicilan
            LEFT JOIN surat_tagihan_cicilan st ON st.id_jadwal = cj.id_jadwal
        "
        : '';

    $stmtBills = $pdo->prepare("
        SELECT
            p.id_pembayaran AS id,
            p.kode_tagihan AS display_id,
            p.periode AS period,
            p.nominal AS amount,
            p.jatuh_tempo AS due,
            p.status,
            p.catatan AS note,
            p.metode_pembayaran AS method,
            p.tanggal_bayar AS reported_at,
            p.tanggal_konfirmasi AS confirmed_at,
            k.no_kamar AS room,
            i.id_invoice AS invoice_id,
            i.kode_invoice AS display_invoice_id,
            i.nomor_invoice AS invoice_number,
            i.status_penerbitan AS invoice_status,
            i.file_pdf AS invoice_file_pdf,
            $installmentBillFields
        FROM pembayaran p
        JOIN detail_sewa ds ON p.id_sewa = ds.id_sewa
        JOIN kamar k ON ds.id_kamar = k.id_kamar
        LEFT JOIN invoice i ON i.id_pembayaran = p.id_pembayaran
        $installmentBillJoins
        WHERE ds.id_customer = ?
        ORDER BY p.created_at DESC
    ");
    $stmtBills->execute([$idCust]);
    $bills = $stmtBills->fetchAll();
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
        ? installment_application_data($pdo, $idCust)
        : [];

    // Ambil riwayat reservasi milik penghuni ini
    $stmtRes = $pdo->prepare("
        SELECT id_reservasi AS id, jenis_pengajuan AS type, tanggal_mulai AS date, durasi_keterangan AS duration, catatan AS note, status
        FROM reservasi
        WHERE id_customer = ?
        ORDER BY created_at DESC
    ");
    $stmtRes->execute([$idCust]);
    $reservations = $stmtRes->fetchAll();

    // Ambil riwayat keluhan milik penghuni ini
    $stmtRep = $pdo->prepare("
        SELECT id_keluhan AS id, lokasi AS area, deskripsi AS `desc`, status
        FROM keluhan
        WHERE id_customer = ?
        ORDER BY tanggal_lapor DESC
    ");
    $stmtRep->execute([$idCust]);
    $repairs = $stmtRep->fetchAll();

    // Ambil semua pengumuman dari admin
    $announcements = $pdo->query("
        SELECT id_pengumuman AS id, judul AS title, tanggal AS date, isi AS body
        FROM pengumuman
        ORDER BY tanggal DESC, created_at DESC
    ")->fetchAll();

    echo json_encode([
        "success" => true,
        "profile" => $profile,
        "bills" => $bills,
        "installment_applications" => $installmentApplications,
        "reservations" => $reservations,
        "repairs" => $repairs,
        "announcements" => $announcements
    ]);
    exit;
}

// 2. AKSI PENGHUNI (POST)
if ($method === 'POST') {
    $d = json_decode(file_get_contents("php://input"), true) ?? [];
    if (
        in_array($action, ['request_installment', 'respond_installment', 'retry_installment_payment'], true) &&
        !installment_schema_is_available($pdo)
    ) {
        http_response_code(503);
        echo json_encode([
            "success" => false,
            "message" => "Fitur cicilan belum diaktifkan pada database ini."
        ]);
        exit;
    }

    if ($action === 'set_payment_method') {
        $paymentId = $d['id'] ?? null;
        $paymentMethod = $d['method'] ?? null;
        if (!is_string($paymentId) || !preg_match('/^[A-Za-z0-9_-]{1,50}$/', $paymentId)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID tagihan tidak valid."]);
            exit;
        }
        if (!in_array($paymentMethod, ['QRIS', 'Offline'], true)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Metode pembayaran tidak valid."]);
            exit;
        }

        try {
            $pdo->beginTransaction();
            $parentId = installment_lock_parent_for_payment($pdo, $paymentId);
            $installmentPaymentFields = installment_schema_is_available($pdo)
                ? 'p.id_pembayaran_induk, st.status_penerbitan AS letter_status'
                : 'NULL AS id_pembayaran_induk, NULL AS letter_status';
            $installmentPaymentJoins = installment_schema_is_available($pdo)
                ? "
                    LEFT JOIN cicilan_jadwal cj
                        ON cj.id_pembayaran_induk = p.id_pembayaran_induk
                       AND cj.nomor_cicilan = p.nomor_cicilan
                    LEFT JOIN surat_tagihan_cicilan st ON st.id_jadwal = cj.id_jadwal
                "
                : '';
            $paymentQuery = $pdo->prepare("
                SELECT p.status, $installmentPaymentFields
                FROM pembayaran p
                JOIN detail_sewa ds ON p.id_sewa = ds.id_sewa
                $installmentPaymentJoins
                WHERE p.id_pembayaran = ? AND ds.id_customer = ?
                FOR UPDATE
            ");
            $paymentQuery->execute([$paymentId, $idCust]);
            $payment = $paymentQuery->fetch();
            if (!$payment) {
                $pdo->rollBack();
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Tagihan tidak ditemukan."]);
                exit;
            }
            if ($parentId === null && installment_is_open_parent($pdo, $paymentId)) {
                $pdo->rollBack();
                http_response_code(409);
                echo json_encode(["success" => false, "message" => "Tagihan induk sedang diproses melalui jadwal cicilan."]);
                exit;
            }
            if (
                $payment['id_pembayaran_induk'] !== null &&
                $payment['letter_status'] !== 'Berhasil'
            ) {
                $pdo->rollBack();
                http_response_code(409);
                echo json_encode(["success" => false, "message" => "Surat Tagihan Cicilan belum tersedia; pembayaran belum dapat dimulai."]);
                exit;
            }
            if ($payment['status'] !== 'Menunggu') {
                $pdo->rollBack();
                http_response_code(409);
                echo json_encode(["success" => false, "message" => "Metode pembayaran tidak dapat diubah setelah pembayaran dilaporkan."]);
                exit;
            }

            $update = $pdo->prepare("UPDATE pembayaran SET metode_pembayaran = ? WHERE id_pembayaran = ?");
            $update->execute([$paymentMethod, $paymentId]);
            $pdo->commit();
            echo json_encode(["success" => true, "method" => $paymentMethod]);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log(sprintf(
                'KOSANS portal set_payment_method failed type=%s message=%s',
                get_class($exception),
                $exception->getMessage()
            ));
            http_response_code(500);
            echo json_encode(["success" => false, "message" => "Metode pembayaran tidak dapat disimpan."]);
        }
        exit;
    }

    // Idempotently report that the resident has paid; only an admin can mark it paid.
    if ($action === 'pay_bill') {
        $paymentId = $d['id'] ?? null;
        if (!is_string($paymentId) || !preg_match('/^[A-Za-z0-9_-]{1,50}$/', $paymentId)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID tagihan tidak valid."]);
            exit;
        }

        try {
            $pdo->beginTransaction();
            $parentId = installment_lock_parent_for_payment($pdo, $paymentId);
            $installmentPaymentFields = installment_schema_is_available($pdo)
                ? 'p.id_pembayaran_induk, st.status_penerbitan AS letter_status'
                : 'NULL AS id_pembayaran_induk, NULL AS letter_status';
            $installmentPaymentJoins = installment_schema_is_available($pdo)
                ? "
                    LEFT JOIN cicilan_jadwal cj
                        ON cj.id_pembayaran_induk = p.id_pembayaran_induk
                       AND cj.nomor_cicilan = p.nomor_cicilan
                    LEFT JOIN surat_tagihan_cicilan st ON st.id_jadwal = cj.id_jadwal
                "
                : '';
            $paymentQuery = $pdo->prepare("
                SELECT
                    p.status,
                    p.metode_pembayaran,
                    $installmentPaymentFields
                FROM pembayaran p
                JOIN detail_sewa ds ON p.id_sewa = ds.id_sewa
                $installmentPaymentJoins
                WHERE p.id_pembayaran = ? AND ds.id_customer = ?
                FOR UPDATE
            ");
            $paymentQuery->execute([$paymentId, $idCust]);
            $payment = $paymentQuery->fetch();
            if (!$payment) {
                $pdo->rollBack();
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Tagihan tidak ditemukan."]);
                exit;
            }
            if ($parentId === null && installment_is_open_parent($pdo, $paymentId)) {
                $pdo->rollBack();
                http_response_code(409);
                echo json_encode(["success" => false, "message" => "Tagihan induk sedang diproses melalui jadwal cicilan."]);
                exit;
            }
            $isInstallment = $payment['id_pembayaran_induk'] !== null;
            $requestKey = null;
            $payloadHash = null;
            if ($isInstallment) {
                try {
                    $requestKey = installment_required_uuid($d['idempotencyKey'] ?? null);
                } catch (KosansInstallmentException $exception) {
                    $pdo->rollBack();
                    http_response_code($exception->httpStatus);
                    echo json_encode(["success" => false, "message" => $exception->getMessage()]);
                    exit;
                }
                $payloadHash = installment_payload_hash(['paymentId' => $paymentId]);
                $existingRequest = installment_payment_report_idempotency(
                    $pdo,
                    $requestKey,
                    $idCust,
                    $payloadHash
                );
                if ($existingRequest !== null) {
                    $pdo->commit();
                    echo json_encode(["success" => true, "replayed" => true]);
                    exit;
                }
                if ($payment['letter_status'] !== 'Berhasil') {
                    $pdo->rollBack();
                    http_response_code(409);
                    echo json_encode(["success" => false, "message" => "Surat Tagihan Cicilan belum tersedia; pembayaran belum dapat dilaporkan."]);
                    exit;
                }
            }
            if ($payment['status'] === 'Menunggu verifikasi admin' && $isInstallment) {
                installment_record_payment_report(
                    $pdo,
                    $requestKey,
                    $idCust,
                    $paymentId,
                    $payloadHash
                );
                $pdo->commit();
                echo json_encode(["success" => true, "replayed" => true]);
                exit;
            }
            if ($payment['status'] !== 'Menunggu') {
                $pdo->rollBack();
                http_response_code(409);
                echo json_encode(["success" => false, "message" => "Tagihan ini sudah dilaporkan atau tidak dapat dilaporkan lagi."]);
                exit;
            }
            if (!in_array($payment['metode_pembayaran'], ['QRIS', 'Offline'], true)) {
                $pdo->rollBack();
                http_response_code(409);
                echo json_encode(["success" => false, "message" => "Pilih metode pembayaran terlebih dahulu."]);
                exit;
            }

            $stmt = $pdo->prepare("
                UPDATE pembayaran
                SET status = 'Menunggu verifikasi admin', tanggal_bayar = NOW()
                WHERE id_pembayaran = ? AND status = 'Menunggu'
            ");
            $stmt->execute([$paymentId]);
            if ($stmt->rowCount() !== 1) {
                $pdo->rollBack();
                http_response_code(409);
                echo json_encode(["success" => false, "message" => "Laporan pembayaran sudah diproses. Muat ulang halaman."]);
                exit;
            }
            if ($isInstallment) {
                installment_record_payment_report(
                    $pdo,
                    $requestKey,
                    $idCust,
                    $paymentId,
                    $payloadHash
                );
            }
            $pdo->commit();
            echo json_encode(["success" => true]);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log(sprintf(
                'KOSANS portal pay_bill failed type=%s message=%s',
                get_class($exception),
                $exception->getMessage()
            ));
            http_response_code(500);
            echo json_encode(["success" => false, "message" => "Laporan pembayaran tidak dapat disimpan."]);
        }
        exit;
    }

    if ($action === 'request_installment') {
        try {
            $result = installment_create_request($pdo, $idCust, $d);
        } catch (KosansInstallmentException $exception) {
            http_response_code($exception->httpStatus);
            echo json_encode(["success" => false, "message" => $exception->getMessage()]);
            exit;
        } catch (Throwable $exception) {
            $reference = installment_log_request_exception($exception);
            http_response_code(500);
            echo json_encode([
                "success" => false,
                "message" => "Pengajuan cicilan tidak dapat diproses.",
                "reference" => $reference
            ]);
            exit;
        }
        echo json_encode([
            "success" => true,
            "id_pengajuan" => $result['id'],
            "message" => "Pengajuan cicilan berhasil dikirim dan menunggu keputusan admin."
        ]);
        exit;
    }

    if ($action === 'respond_installment') {
        try {
            $result = installment_tenant_response($pdo, $idCust, $d);
        } catch (KosansInstallmentException $exception) {
            http_response_code($exception->httpStatus);
            echo json_encode(["success" => false, "message" => $exception->getMessage()]);
            exit;
        } catch (Throwable $exception) {
            $reference = admin_log_exception($exception, 'installment_response');
            http_response_code(500);
            echo json_encode([
                "success" => false,
                "message" => "Keputusan cicilan tidak dapat disimpan.",
                "reference" => $reference
            ]);
            exit;
        }
        echo json_encode([
            "success" => true,
            "activated" => $result['activated'],
            "documentsReady" => $result['documentsReady'],
            "message" => $result['activated']
                ? ($result['documentsReady']
                    ? 'Jadwal cicilan disetujui dan Surat Tagihan Cicilan telah diterbitkan.'
                    : 'Jadwal cicilan aktif, tetapi sebagian Surat Tagihan Cicilan gagal dibuat. Admin sedang perlu mencoba kembali.')
                : 'Keputusan Anda berhasil dicatat.'
        ]);
        exit;
    }

    if ($action === 'retry_installment_payment') {
        try {
            $result = installment_create_retry_payment($pdo, $idCust, $d);
        } catch (KosansInstallmentException $exception) {
            http_response_code($exception->httpStatus);
            echo json_encode(["success" => false, "message" => $exception->getMessage()]);
            exit;
        } catch (Throwable $exception) {
            $reference = admin_log_exception($exception, 'installment_retry_payment');
            http_response_code(500);
            echo json_encode([
                "success" => false,
                "message" => "Pembayaran ulang cicilan tidak dapat disiapkan.",
                "reference" => $reference
            ]);
            exit;
        }
        echo json_encode([
            "success" => true,
            "payment_id" => $result['id'],
            "message" => $result['replayed']
                ? 'Permintaan pembayaran ulang sebelumnya sudah diproses.'
                : 'Pembayaran ulang siap dilakukan.'
        ]);
        exit;
    }

    // Ajukan Reservasi / Perpanjangan Sewa
    if ($action === 'add_reservation') {
        $idRes = kosans_allocate_id($pdo, 'reservasi');
        $stmt = $pdo->prepare("INSERT INTO reservasi (id_reservasi, id_customer, jenis_pengajuan, tanggal_mulai, durasi_keterangan, catatan, status) VALUES (?, ?, ?, ?, ?, ?, 'Menunggu')");
        $stmt->execute([
            $idRes,
            $idCust,
            $d['type'],
            $d['date'],
            $d['duration'],
            $d['note'] ?? ''
        ]);
        echo json_encode(["success" => true]);
        exit;
    }

    // Kirim Laporan Perbaikan / Keluhan
    if ($action === 'add_repair') {
        $area = $d['area'] ?? null;
        $description = $d['desc'] ?? null;
        if (
            !is_string($area) ||
            trim($area) === '' ||
            strlen(trim($area)) > 100 ||
            !is_string($description) ||
            trim($description) === ''
        ) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Lokasi dan deskripsi keluhan wajib diisi dengan format yang valid."]);
            exit;
        }

        try {
            $idKel = kosans_allocate_id($pdo, 'keluhan');
            $stmt = $pdo->prepare("INSERT INTO keluhan (id_keluhan, id_customer, lokasi, deskripsi, status) VALUES (?, ?, ?, ?, 'Belum ditangani')");
            $stmt->execute([
                $idKel,
                $idCust,
                trim($area),
                trim($description)
            ]);
        } catch (Throwable $exception) {
            error_log(sprintf(
                'KOSANS portal add_repair failed type=%s message=%s',
                get_class($exception),
                $exception->getMessage()
            ));
            http_response_code(500);
            echo json_encode(["success" => false, "message" => "Keluhan gagal disimpan. Silakan coba lagi."]);
            exit;
        }

        echo json_encode(["success" => true, "message" => "Laporan perbaikan berhasil dikirim."]);
        exit;
    }
}
