<?php
require_once __DIR__ . '/admin_support.php';
require_once __DIR__ . '/id_sequence.php';

class KosansInstallmentException extends RuntimeException
{
    public $httpStatus;

    public function __construct($httpStatus, $message)
    {
        parent::__construct($message);
        $this->httpStatus = $httpStatus;
    }
}

function installment_schema_is_available(PDO $pdo)
{
    static $available = null;
    if ($available !== null) {
        return $available;
    }

    $query = $pdo->query("
        SELECT
            (
                SELECT COUNT(*)
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'pembayaran'
                  AND COLUMN_NAME IN (
                      'id_pembayaran_induk',
                      'nomor_cicilan',
                      'percobaan_cicilan'
                  )
            ) AS payment_columns,
            (
                SELECT COUNT(*)
                FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME IN (
                      'cicilan_pengajuan',
                      'cicilan_usulan',
                      'cicilan_usulan_detail',
                      'cicilan_persetujuan',
                      'cicilan_idempotensi',
                      'cicilan_jadwal',
                      'surat_tagihan_cicilan'
                  )
            ) AS installment_tables
    ");
    $schema = $query->fetch();
    $available = $schema
        && (int) $schema['payment_columns'] === 3
        && (int) $schema['installment_tables'] === 7;

    return $available;
}

function installment_log_request_exception(Throwable $exception)
{
    $reference = bin2hex(random_bytes(8));
    $sqlState = 'n/a';
    $driverCode = 'n/a';

    if ($exception instanceof PDOException) {
        $errorInfo = $exception->errorInfo ?? [];
        $candidateState = $errorInfo[0] ?? $exception->getCode();
        $candidateDriverCode = $errorInfo[1] ?? null;

        if (is_string($candidateState) && preg_match('/^[A-Z0-9]{5}$/D', $candidateState)) {
            $sqlState = $candidateState;
        }
        if (is_int($candidateDriverCode) || (is_string($candidateDriverCode) && ctype_digit($candidateDriverCode))) {
            $driverCode = (string) $candidateDriverCode;
        }
    }

    error_log(sprintf(
        'KOSANS installment request failure ref=%s type=%s sqlstate=%s driver_code=%s',
        $reference,
        get_class($exception),
        $sqlState,
        $driverCode
    ));

    return $reference;
}

function installment_required_id($value, $field)
{
    if (!is_string($value) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,49}$/D', $value)) {
        throw new KosansInstallmentException(400, $field . ' tidak valid.');
    }

    return $value;
}

function installment_required_uuid($value)
{
    if (
        !is_string($value) ||
        !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $value)
    ) {
        throw new KosansInstallmentException(400, 'Kunci idempotensi tidak valid.');
    }

    return strtolower($value);
}

function installment_payload_hash(array $payload)
{
    $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($encoded)) {
        throw new RuntimeException('Permintaan cicilan tidak dapat dinormalisasi.');
    }

    return hash('sha256', $encoded);
}

function installment_idempotency_lookup(
    PDO $pdo,
    $key,
    $action,
    $role,
    $actorId,
    $payloadHash
) {
    $query = $pdo->prepare("
        SELECT aksi, aktor_role, aktor_id, payload_sha256, resource_id
        FROM cicilan_idempotensi
        WHERE idempotency_key = ?
        FOR UPDATE
    ");
    $query->execute([$key]);
    $record = $query->fetch();
    if (!$record) {
        return null;
    }

    if (
        $record['aksi'] !== $action ||
        $record['aktor_role'] !== $role ||
        $record['aktor_id'] !== $actorId ||
        !hash_equals($record['payload_sha256'], $payloadHash)
    ) {
        throw new KosansInstallmentException(
            409,
            'Kunci idempotensi sudah digunakan untuk permintaan yang berbeda.'
        );
    }

    return $record['resource_id'];
}

function installment_idempotency_record(
    PDO $pdo,
    $key,
    $action,
    $role,
    $actorId,
    $payloadHash,
    $resourceId
) {
    $insert = $pdo->prepare("
        INSERT INTO cicilan_idempotensi (
            idempotency_key, aksi, aktor_role, aktor_id, payload_sha256, resource_id
        ) VALUES (?, ?, ?, ?, ?, ?)
    ");
    $insert->execute([$key, $action, $role, $actorId, $payloadHash, $resourceId]);
}

function installment_parse_schedule($value, $parentAmount)
{
    if (!is_array($value) || count($value) < 2 || count($value) > 24) {
        throw new KosansInstallmentException(400, 'Jadwal harus berisi 2 sampai 24 cicilan.');
    }

    $schedule = [];
    $total = 0;
    $previousDate = null;
    $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));

    foreach (array_values($value) as $index => $item) {
        if (!is_array($item)) {
            throw new KosansInstallmentException(400, 'Rincian jadwal cicilan tidak valid.');
        }

        $rawAmount = $item['amount'] ?? null;
        if (
            (!is_string($rawAmount) && !is_int($rawAmount)) ||
            !preg_match('/^[0-9]+$/D', (string) $rawAmount)
        ) {
            throw new KosansInstallmentException(400, 'Nominal setiap cicilan harus berupa bilangan bulat.');
        }
        $amount = filter_var($rawAmount, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 2147483647]
        ]);
        if ($amount === false || $total > 2147483647 - $amount) {
            throw new KosansInstallmentException(400, 'Nominal cicilan berada di luar batas yang didukung.');
        }

        $rawDate = $item['due'] ?? null;
        if (!is_string($rawDate)) {
            throw new KosansInstallmentException(400, 'Tanggal setiap cicilan wajib diisi.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $rawDate);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (
            !$date ||
            ($dateErrors && ($dateErrors['warning_count'] || $dateErrors['error_count'])) ||
            $date->format('Y-m-d') !== $rawDate ||
            $date < $today ||
            ($previousDate !== null && $date <= $previousDate)
        ) {
            throw new KosansInstallmentException(
                400,
                'Tanggal cicilan harus valid, tidak di masa lalu, dan berurutan menaik.'
            );
        }

        $total += $amount;
        $previousDate = $date;
        $schedule[] = [
            'number' => $index + 1,
            'amount' => $amount,
            'due' => $rawDate
        ];
    }

    if ($total !== (int) $parentAmount) {
        throw new KosansInstallmentException(
            400,
            'Jumlah nominal seluruh cicilan harus sama dengan saldo tagihan induk.'
        );
    }

    return $schedule;
}

function installment_lock_parent_for_payment(PDO $pdo, $paymentId)
{
    if (!installment_schema_is_available($pdo)) {
        return null;
    }

    $lookup = $pdo->prepare("
        SELECT id_pembayaran_induk
        FROM pembayaran
        WHERE id_pembayaran = ?
    ");
    $lookup->execute([$paymentId]);
    $parentId = $lookup->fetchColumn();
    if ($parentId === false || $parentId === null) {
        return null;
    }

    $lock = $pdo->prepare("
        SELECT id_pembayaran
        FROM pembayaran
        WHERE id_pembayaran = ?
        FOR UPDATE
    ");
    $lock->execute([$parentId]);
    if ($lock->fetchColumn() === false) {
        throw new RuntimeException('Tagihan induk cicilan tidak ditemukan.');
    }

    return $parentId;
}

function installment_lock_application(PDO $pdo, $applicationId)
{
    $applicationId = installment_required_id($applicationId, 'ID pengajuan cicilan');
    if (!preg_match('/^CIC[0-9]{3,}$/D', $applicationId)) {
        throw new KosansInstallmentException(400, 'ID pengajuan cicilan tidak valid.');
    }

    $lookup = $pdo->prepare("
        SELECT id_pembayaran_induk
        FROM cicilan_pengajuan
        WHERE id_pengajuan = ?
    ");
    $lookup->execute([$applicationId]);
    $parentId = $lookup->fetchColumn();
    if ($parentId === false) {
        throw new KosansInstallmentException(404, 'Pengajuan cicilan tidak ditemukan.');
    }

    $parentLock = $pdo->prepare("
        SELECT id_pembayaran
        FROM pembayaran
        WHERE id_pembayaran = ?
        FOR UPDATE
    ");
    $parentLock->execute([$parentId]);
    if ($parentLock->fetchColumn() === false) {
        throw new RuntimeException('Tagihan induk pengajuan tidak ditemukan.');
    }

    $query = $pdo->prepare("
        SELECT id_pengajuan, id_pembayaran_induk, id_customer, status, revisi_aktif
        FROM cicilan_pengajuan
        WHERE id_pengajuan = ?
        FOR UPDATE
    ");
    $query->execute([$applicationId]);
    $application = $query->fetch();
    if (!$application) {
        throw new KosansInstallmentException(404, 'Pengajuan cicilan tidak ditemukan.');
    }

    return $application;
}

function installment_insert_details(PDO $pdo, $proposalId, array $schedule)
{
    $insert = $pdo->prepare("
        INSERT INTO cicilan_usulan_detail (id_usulan, nomor_cicilan, nominal, jatuh_tempo)
        VALUES (?, ?, ?, ?)
    ");
    foreach ($schedule as $item) {
        $insert->execute([
            $proposalId,
            $item['number'],
            $item['amount'],
            $item['due']
        ]);
    }
}

function installment_insert_approval(PDO $pdo, $proposalId, $party, $decision, $actorId, $note = null)
{
    $insert = $pdo->prepare("
        INSERT INTO cicilan_persetujuan (
            id_usulan, pihak, keputusan, catatan, id_customer, id_admin
        ) VALUES (?, ?, ?, ?, ?, ?)
    ");
    $insert->execute([
        $proposalId,
        $party,
        $decision,
        $note,
        $party === 'penghuni' ? $actorId : null,
        $party === 'admin' ? $actorId : null
    ]);
}

function installment_save_approval(PDO $pdo, $proposalId, $party, $decision, $actorId, $note = null)
{
    $query = $pdo->prepare("
        SELECT keputusan, id_customer, id_admin
        FROM cicilan_persetujuan
        WHERE id_usulan = ? AND pihak = ?
        FOR UPDATE
    ");
    $query->execute([$proposalId, $party]);
    $existing = $query->fetch();
    if ($existing) {
        $sameActor = $party === 'penghuni'
            ? $existing['id_customer'] === $actorId
            : $existing['id_admin'] === $actorId;
        if ($existing['keputusan'] === $decision && $sameActor) {
            return false;
        }
        throw new KosansInstallmentException(409, 'Keputusan pihak tersebut untuk revisi ini sudah dicatat.');
    }

    installment_insert_approval($pdo, $proposalId, $party, $decision, $actorId, $note);
    return true;
}

function installment_has_approval(PDO $pdo, $proposalId, $party, $decision)
{
    $query = $pdo->prepare("
        SELECT keputusan
        FROM cicilan_persetujuan
        WHERE id_usulan = ? AND pihak = ?
    ");
    $query->execute([$proposalId, $party]);
    return $query->fetchColumn() === $decision;
}

function installment_create_request(PDO $pdo, $tenantId, array $data)
{
    $paymentId = installment_required_id($data['id'] ?? null, 'ID tagihan');
    $requestKey = installment_required_uuid($data['idempotencyKey'] ?? null);
    $payloadHash = installment_payload_hash([
        'paymentId' => $paymentId,
        'schedule' => $data['schedule'] ?? null
    ]);

    try {
        $pdo->beginTransaction();
        $parentLock = $pdo->prepare("
            SELECT
                p.id_pembayaran,
                p.id_sewa,
                p.nominal,
                p.status,
                p.tanggal_bayar,
                p.id_pembayaran_induk,
                ds.id_customer
            FROM pembayaran p
            JOIN detail_sewa ds
                ON ds.id_sewa = p.id_sewa
            WHERE p.id_pembayaran = ?
              AND ds.id_customer = ?
            FOR UPDATE
        ");
        $parentLock->execute([$paymentId, $tenantId]);
        $parent = $parentLock->fetch();
        if (!$parent || $parent['id_pembayaran_induk'] !== null) {
            throw new KosansInstallmentException(404, 'Tagihan tidak ditemukan atau bukan milik Anda.');
        }

        $existing = installment_idempotency_lookup(
            $pdo,
            $requestKey,
            'request',
            'penghuni',
            $tenantId,
            $payloadHash
        );
        if ($existing !== null) {
            $pdo->commit();
            return ['id' => $existing, 'replayed' => true];
        }

        if ($parent['status'] !== 'Menunggu' || $parent['tanggal_bayar'] !== null) {
            throw new KosansInstallmentException(409, 'Tagihan sudah dibayar, dilaporkan, atau tidak memenuhi syarat cicilan.');
        }
        $invoiceQuery = $pdo->prepare("SELECT 1 FROM invoice WHERE id_pembayaran = ? LIMIT 1");
        $invoiceQuery->execute([$paymentId]);
        if ($invoiceQuery->fetchColumn()) {
            throw new KosansInstallmentException(409, 'Tagihan yang sudah memiliki invoice tidak dapat diajukan sebagai cicilan.');
        }

        $schedule = installment_parse_schedule($data['schedule'] ?? null, $parent['nominal']);
        $activeQuery = $pdo->prepare("
            SELECT id_pengajuan
            FROM cicilan_pengajuan
            WHERE id_pembayaran_induk = ?
              AND status IN ('Menunggu admin', 'Menunggu penghuni', 'Aktif')
            LIMIT 1
            FOR UPDATE
        ");
        $activeQuery->execute([$paymentId]);
        if ($activeQuery->fetchColumn()) {
            throw new KosansInstallmentException(409, 'Tagihan sudah memiliki pengajuan cicilan yang belum selesai.');
        }

        $applicationId = kosans_allocate_id($pdo, 'cicilan_pengajuan');
        $insertApplication = $pdo->prepare("
            INSERT INTO cicilan_pengajuan (
                id_pengajuan, id_pembayaran_induk, id_customer, status, revisi_aktif
            ) VALUES (?, ?, ?, 'Menunggu admin', NULL)
        ");
        $insertApplication->execute([$applicationId, $paymentId, $tenantId]);

        $proposalInsert = $pdo->prepare("
            INSERT INTO cicilan_usulan (id_pengajuan, nomor_revisi, dibuat_oleh)
            VALUES (?, 1, 'penghuni')
        ");
        $proposalInsert->execute([$applicationId]);
        $proposalId = (int) $pdo->lastInsertId();
        installment_insert_details($pdo, $proposalId, $schedule);
        installment_insert_approval($pdo, $proposalId, 'penghuni', 'setuju', $tenantId);

        $pdo->prepare("
            UPDATE cicilan_pengajuan SET revisi_aktif = 1 WHERE id_pengajuan = ?
        ")->execute([$applicationId]);
        installment_idempotency_record(
            $pdo,
            $requestKey,
            'request',
            'penghuni',
            $tenantId,
            $payloadHash,
            $applicationId
        );
        $pdo->commit();
        return ['id' => $applicationId, 'replayed' => false];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function installment_application_parent(PDO $pdo, $applicationId)
{
    $query = $pdo->prepare("
        SELECT
            p.id_pembayaran,
            p.id_sewa,
            p.periode,
            p.nominal,
            p.status,
            p.tanggal_bayar,
            p.id_pembayaran_induk,
            c.nama AS nama_penghuni,
            k.no_kamar
        FROM cicilan_pengajuan ca
        JOIN pembayaran p ON p.id_pembayaran = ca.id_pembayaran_induk
        JOIN detail_sewa ds
            ON ds.id_sewa = p.id_sewa
           AND ds.id_customer = ca.id_customer
        JOIN customer c
            ON c.id_customer = ca.id_customer
           AND c.id_customer = ds.id_customer
        JOIN kamar k ON k.id_kamar = ds.id_kamar
        WHERE ca.id_pengajuan = ?
    ");
    $query->execute([$applicationId]);
    return $query->fetch();
}

function installment_activate(PDO $pdo, array $application, $proposalId)
{
    $parent = installment_application_parent($pdo, $application['id_pengajuan']);
    if (!$parent || $parent['id_pembayaran'] !== $application['id_pembayaran_induk']) {
        throw new RuntimeException('Tagihan induk pengajuan tidak konsisten.');
    }
    if ($parent['status'] !== 'Menunggu' || $parent['tanggal_bayar'] !== null) {
        throw new KosansInstallmentException(409, 'Tagihan induk tidak lagi dapat diaktifkan sebagai cicilan.');
    }

    $proposalQuery = $pdo->prepare("
        SELECT id_usulan, nomor_revisi
        FROM cicilan_usulan
        WHERE id_pengajuan = ? AND id_usulan = ?
        FOR UPDATE
    ");
    $proposalQuery->execute([$application['id_pengajuan'], $proposalId]);
    $proposal = $proposalQuery->fetch();
    if (
        !$proposal ||
        (int) $proposal['nomor_revisi'] !== (int) $application['revisi_aktif'] ||
        !installment_has_approval($pdo, $proposalId, 'penghuni', 'setuju') ||
        !installment_has_approval($pdo, $proposalId, 'admin', 'setuju')
    ) {
        throw new KosansInstallmentException(409, 'Kedua pihak belum menyetujui revisi usulan yang sedang berlaku.');
    }

    $detailsQuery = $pdo->prepare("
        SELECT nomor_cicilan, nominal, jatuh_tempo
        FROM cicilan_usulan_detail
        WHERE id_usulan = ?
        ORDER BY nomor_cicilan
        FOR UPDATE
    ");
    $detailsQuery->execute([$proposalId]);
    $details = $detailsQuery->fetchAll();
    $total = 0;
    foreach ($details as $detail) {
        $total += (int) $detail['nominal'];
    }
    if (count($details) < 2 || $total !== (int) $parent['nominal']) {
        throw new KosansInstallmentException(409, 'Jumlah usulan cicilan tidak lagi sama dengan nominal tagihan induk.');
    }

    $insertSchedule = $pdo->prepare("
        INSERT INTO cicilan_jadwal (
            id_pengajuan, id_usulan, id_pembayaran_induk,
            nomor_cicilan, periode, nominal, jatuh_tempo
        ) VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $insertPayment = $pdo->prepare("
        INSERT INTO pembayaran (
            id_pembayaran, kode_tagihan, id_sewa, periode, nominal, jatuh_tempo,
            status, catatan, id_pembayaran_induk, nomor_cicilan, percobaan_cicilan
        ) VALUES (?, ?, ?, ?, ?, ?, 'Menunggu', ?, ?, ?, 1)
    ");
    $insertLetter = $pdo->prepare("
        INSERT INTO surat_tagihan_cicilan (
            id_jadwal, nomor_surat, nama_penghuni, nomor_kamar,
            periode, nominal, jatuh_tempo, status_penerbitan
        ) VALUES (?, ?, ?, ?, ?, ?, ?, 'Menunggu')
    ");

    foreach ($details as $detail) {
        $number = (int) $detail['nomor_cicilan'];
        $insertSchedule->execute([
            $application['id_pengajuan'],
            $proposalId,
            $parent['id_pembayaran'],
            $number,
            $parent['periode'],
            $detail['nominal'],
            $detail['jatuh_tempo']
        ]);
        $scheduleId = (int) $pdo->lastInsertId();
        $paymentId = kosans_allocate_id($pdo, 'tagihan');
        $insertPayment->execute([
            $paymentId,
            $paymentId,
            $parent['id_sewa'],
            $parent['periode'],
            $detail['nominal'],
            $detail['jatuh_tempo'],
            'Pembayaran cicilan ' . $number . ' dari pengajuan ' . $application['id_pengajuan'],
            $parent['id_pembayaran'],
            $number
        ]);

        $letterNumber = kosans_allocate_monthly_installment_letter_number($pdo);
        $insertLetter->execute([
            $scheduleId,
            $letterNumber,
            $parent['nama_penghuni'],
            $parent['no_kamar'],
            $parent['periode'],
            $detail['nominal'],
            $detail['jatuh_tempo']
        ]);
    }

    $update = $pdo->prepare("
        UPDATE cicilan_pengajuan SET status = 'Aktif' WHERE id_pengajuan = ?
    ");
    $update->execute([$application['id_pengajuan']]);
}

function installment_application_activation_state(PDO $pdo, $applicationId)
{
    $query = $pdo->prepare("
        SELECT
            ca.status,
            COUNT(s.id_surat) AS letter_count,
            SUM(CASE WHEN s.status_penerbitan = 'Berhasil' THEN 1 ELSE 0 END) AS ready_count
        FROM cicilan_pengajuan ca
        LEFT JOIN cicilan_jadwal j ON j.id_pengajuan = ca.id_pengajuan
        LEFT JOIN surat_tagihan_cicilan s ON s.id_jadwal = j.id_jadwal
        WHERE ca.id_pengajuan = ?
        GROUP BY ca.id_pengajuan, ca.status
    ");
    $query->execute([$applicationId]);
    $state = $query->fetch();
    return [
        'activated' => $state && in_array($state['status'], ['Aktif', 'Selesai'], true),
        'documentsReady' => $state &&
            (int) $state['letter_count'] > 0 &&
            (int) $state['letter_count'] === (int) $state['ready_count']
    ];
}

function installment_lock_current_proposal(PDO $pdo, array $application, $proposalId)
{
    if (!is_string($proposalId) && !is_int($proposalId)) {
        throw new KosansInstallmentException(400, 'ID revisi usulan tidak valid.');
    }
    $proposalId = (string) $proposalId;
    if (!preg_match('/^[1-9][0-9]{0,18}$/D', $proposalId)) {
        throw new KosansInstallmentException(400, 'ID revisi usulan tidak valid.');
    }

    $query = $pdo->prepare("
        SELECT id_usulan, nomor_revisi, dibuat_oleh
        FROM cicilan_usulan
        WHERE id_pengajuan = ? AND nomor_revisi = ?
        FOR UPDATE
    ");
    $query->execute([$application['id_pengajuan'], $application['revisi_aktif']]);
    $proposal = $query->fetch();
    if (!$proposal || (string) $proposal['id_usulan'] !== $proposalId) {
        throw new KosansInstallmentException(409, 'Usulan telah berubah. Muat ulang data sebelum melanjutkan.');
    }

    return $proposal;
}

function installment_admin_decision(PDO $pdo, $adminId, $action, array $data)
{
    $applicationId = installment_required_id($data['id_pengajuan'] ?? null, 'ID pengajuan cicilan');
    $proposalId = $data['id_usulan'] ?? null;
    $requestKey = installment_required_uuid($data['idempotencyKey'] ?? null);
    $payloadHash = installment_payload_hash([
        'applicationId' => $applicationId,
        'proposalId' => $proposalId,
        'action' => $action,
        'schedule' => $data['schedule'] ?? null,
        'reason' => $data['reason'] ?? null
    ]);

    try {
        $pdo->beginTransaction();
        $application = installment_lock_application($pdo, $applicationId);
        $existing = installment_idempotency_lookup(
            $pdo,
            $requestKey,
            $action,
            'admin',
            $adminId,
            $payloadHash
        );
        if ($existing !== null) {
            $activationState = installment_application_activation_state($pdo, $existing);
            $pdo->commit();
            return array_merge(
                ['id' => $existing, 'replayed' => true],
                $activationState
            );
        }

        $proposal = installment_lock_current_proposal($pdo, $application, $proposalId);
        if (!in_array($application['status'], ['Menunggu admin', 'Menunggu penghuni'], true)) {
            throw new KosansInstallmentException(409, 'Pengajuan tidak lagi menunggu keputusan admin.');
        }

        if ($action === 'revise_installment') {
            $parent = installment_application_parent($pdo, $applicationId);
            if (!$parent || $parent['status'] !== 'Menunggu' || $parent['tanggal_bayar'] !== null) {
                throw new KosansInstallmentException(409, 'Tagihan induk tidak lagi memenuhi syarat revisi.');
            }
            $schedule = installment_parse_schedule($data['schedule'] ?? null, $parent['nominal']);
            $revision = (int) $proposal['nomor_revisi'] + 1;
            $insert = $pdo->prepare("
                INSERT INTO cicilan_usulan (id_pengajuan, nomor_revisi, dibuat_oleh)
                VALUES (?, ?, 'admin')
            ");
            $insert->execute([$applicationId, $revision]);
            $newProposalId = (int) $pdo->lastInsertId();
            installment_insert_details($pdo, $newProposalId, $schedule);
            installment_save_approval($pdo, $newProposalId, 'admin', 'setuju', $adminId);
            $pdo->prepare("
                UPDATE cicilan_pengajuan
                SET revisi_aktif = ?, status = 'Menunggu penghuni'
                WHERE id_pengajuan = ?
            ")->execute([$revision, $applicationId]);
            $resourceId = $applicationId;
            $activated = false;
        } elseif ($action === 'reject_installment') {
            if ($application['status'] !== 'Menunggu admin') {
                throw new KosansInstallmentException(409, 'Usulan ini sudah menunggu persetujuan penghuni atau telah diproses.');
            }
            $reason = $data['reason'] ?? null;
            if (!is_string($reason) || trim($reason) === '' || strlen($reason) > 1000) {
                throw new KosansInstallmentException(400, 'Alasan penolakan wajib diisi dan maksimal 1000 karakter.');
            }
            installment_save_approval(
                $pdo,
                $proposal['id_usulan'],
                'admin',
                'tolak',
                $adminId,
                trim($reason)
            );
            $pdo->prepare("
                UPDATE cicilan_pengajuan SET status = 'Ditolak' WHERE id_pengajuan = ?
            ")->execute([$applicationId]);
            $resourceId = $applicationId;
            $activated = false;
        } elseif ($action === 'approve_installment') {
            if ($application['status'] !== 'Menunggu admin') {
                throw new KosansInstallmentException(409, 'Usulan ini tidak lagi menunggu keputusan admin.');
            }
            installment_save_approval($pdo, $proposal['id_usulan'], 'admin', 'setuju', $adminId);
            if (!installment_has_approval($pdo, $proposal['id_usulan'], 'penghuni', 'setuju')) {
                throw new KosansInstallmentException(409, 'Persetujuan penghuni untuk revisi ini belum tercatat.');
            }
            installment_activate($pdo, $application, $proposal['id_usulan']);
            $resourceId = $applicationId;
            $activated = true;
        } else {
            throw new KosansInstallmentException(400, 'Aksi pengajuan cicilan tidak dikenal.');
        }

        installment_idempotency_record(
            $pdo,
            $requestKey,
            $action,
            'admin',
            $adminId,
            $payloadHash,
            $resourceId
        );
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    $documentsReady = true;
    if ($activated) {
        $documentsReady = installment_generate_application_letters($pdo, $applicationId);
    }
    return [
        'id' => $resourceId,
        'replayed' => false,
        'activated' => $activated,
        'documentsReady' => $documentsReady
    ];
}

function installment_tenant_response(PDO $pdo, $tenantId, array $data)
{
    $applicationId = installment_required_id($data['id_pengajuan'] ?? null, 'ID pengajuan cicilan');
    $proposalId = $data['id_usulan'] ?? null;
    $decision = $data['decision'] ?? null;
    if (!in_array($decision, ['setuju', 'tolak'], true)) {
        throw new KosansInstallmentException(400, 'Keputusan penghuni tidak valid.');
    }
    $requestKey = installment_required_uuid($data['idempotencyKey'] ?? null);
    $payloadHash = installment_payload_hash([
        'applicationId' => $applicationId,
        'proposalId' => $proposalId,
        'decision' => $decision,
        'note' => $data['note'] ?? null
    ]);

    try {
        $pdo->beginTransaction();
        $application = installment_lock_application($pdo, $applicationId);
        if ($application['id_customer'] !== $tenantId) {
            throw new KosansInstallmentException(404, 'Pengajuan cicilan tidak ditemukan.');
        }
        $existing = installment_idempotency_lookup(
            $pdo,
            $requestKey,
            'respond_installment',
            'penghuni',
            $tenantId,
            $payloadHash
        );
        if ($existing !== null) {
            $activationState = installment_application_activation_state($pdo, $existing);
            $pdo->commit();
            return array_merge(
                ['id' => $existing, 'replayed' => true],
                $activationState
            );
        }

        $proposal = installment_lock_current_proposal($pdo, $application, $proposalId);
        if ($application['status'] !== 'Menunggu penghuni' || $proposal['dibuat_oleh'] !== 'admin') {
            throw new KosansInstallmentException(409, 'Usulan saat ini tidak menunggu persetujuan ulang penghuni.');
        }

        $note = $data['note'] ?? null;
        if ($note !== null && (!is_string($note) || strlen($note) > 1000)) {
            throw new KosansInstallmentException(400, 'Catatan penghuni maksimal 1000 karakter.');
        }
        installment_save_approval(
            $pdo,
            $proposal['id_usulan'],
            'penghuni',
            $decision,
            $tenantId,
            $note === null ? null : trim($note)
        );
        $activated = false;
        if ($decision === 'tolak') {
            $pdo->prepare("
                UPDATE cicilan_pengajuan SET status = 'Ditolak' WHERE id_pengajuan = ?
            ")->execute([$applicationId]);
        } else {
            if (!installment_has_approval($pdo, $proposal['id_usulan'], 'admin', 'setuju')) {
                throw new KosansInstallmentException(409, 'Persetujuan admin untuk revisi ini belum tercatat.');
            }
            installment_activate($pdo, $application, $proposal['id_usulan']);
            $activated = true;
        }

        installment_idempotency_record(
            $pdo,
            $requestKey,
            'respond_installment',
            'penghuni',
            $tenantId,
            $payloadHash,
            $applicationId
        );
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    $documentsReady = true;
    if ($activated) {
        $documentsReady = installment_generate_application_letters($pdo, $applicationId);
    }
    return [
        'id' => $applicationId,
        'replayed' => false,
        'activated' => $activated,
        'documentsReady' => $documentsReady
    ];
}

function installment_pdf_escape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function installment_letter_pdf_bytes(array $letter)
{
    $autoload = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
    if (!is_file($autoload)) {
        throw new RuntimeException('Library PDF belum tersedia. Jalankan composer install pada server.');
    }
    require_once $autoload;

    foreach (['nomor_surat', 'nama_penghuni', 'nomor_kamar', 'periode', 'nominal', 'jatuh_tempo'] as $field) {
        if (!isset($letter[$field]) || !is_scalar($letter[$field]) || (string) $letter[$field] === '') {
            throw new RuntimeException('Data Surat Tagihan Cicilan belum lengkap.');
        }
    }
    $dueDate = DateTimeImmutable::createFromFormat('!Y-m-d', $letter['jatuh_tempo']);
    if (!$dueDate || $dueDate->format('Y-m-d') !== $letter['jatuh_tempo']) {
        throw new RuntimeException('Tanggal jatuh tempo Surat Tagihan Cicilan tidak valid.');
    }

    $number = number_format((int) $letter['nominal'], 0, ',', '.');
    $html = '<!doctype html><html lang="id"><head><meta charset="utf-8"><style>
        @page { margin: 36px 44px; }
        body { font-family: "DejaVu Sans", sans-serif; color: #27392e; font-size: 12px; }
        .header { background: #294b39; color: #fff; padding: 22px 24px; }
        .brand { font-size: 21px; font-weight: bold; letter-spacing: 1px; }
        .subtitle { margin-top: 12px; color: #dce8df; font-size: 11px; }
        h1 { margin: 28px 0 6px; color: #294b39; font-size: 22px; }
        .number { color: #6a796f; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; margin-top: 24px; }
        td { padding: 11px 12px; border-bottom: 1px solid #e4eae5; }
        td:first-child { width: 38%; color: #66746a; }
        .total { margin-top: 20px; padding: 16px; background: #f0f5f0; border-left: 4px solid #567d60; }
        .total span { display: block; color: #65756a; font-size: 11px; }
        .total strong { display: block; margin-top: 5px; color: #294b39; font-size: 22px; }
        .notice { margin-top: 24px; padding: 13px; border: 1px solid #d6c48b; color: #695b28; }
        .footer { margin-top: 30px; color: #718076; font-size: 10px; line-height: 1.6; }
    </style></head><body>
        <div class="header"><div class="brand">KOSAN&#039;S</div><div class="subtitle">TAGIHAN SEWA · CICILAN</div></div>
        <h1>Surat Tagihan Cicilan</h1>
        <div class="number">Nomor surat: <strong>' . installment_pdf_escape($letter['nomor_surat']) . '</strong></div>
        <table>
            <tr><td>Nama penghuni</td><td>' . installment_pdf_escape($letter['nama_penghuni']) . '</td></tr>
            <tr><td>Nomor kamar</td><td>' . installment_pdf_escape($letter['nomor_kamar']) . '</td></tr>
            <tr><td>Periode sewa</td><td>' . installment_pdf_escape($letter['periode']) . '</td></tr>
            <tr><td>Jadwal cicilan</td><td>' . installment_pdf_escape($letter['nomor_cicilan']) . ' dari ' . installment_pdf_escape($letter['jumlah_cicilan']) . '</td></tr>
            <tr><td>Jatuh tempo</td><td>' . $dueDate->format('d/m/Y') . '</td></tr>
            <tr><td>Status</td><td><strong>TAGIHAN BELUM DIBAYAR</strong></td></tr>
        </table>
        <div class="total"><span>Nominal cicilan yang harus dibayar</span><strong>Rp' . installment_pdf_escape($number) . '</strong></div>
        <div class="notice">Dokumen ini adalah surat tagihan, bukan bukti pembayaran. Pembayaran akan tercatat setelah diverifikasi admin.</div>
        <div class="footer">Dokumen diterbitkan oleh sistem KOSAN&#039;S. Simpan surat ini untuk referensi pembayaran cicilan.</div>
    </body></html>';

    $options = new \Dompdf\Options();
    $options->set('isRemoteEnabled', false);
    $options->set('isPhpEnabled', false);
    $options->set('isJavascriptEnabled', false);
    $options->set('defaultFont', 'DejaVu Sans');
    $dompdf = new \Dompdf\Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    $pdf = $dompdf->output();
    if (!is_string($pdf) || substr($pdf, 0, 5) !== '%PDF-' || strpos($pdf, '%%EOF') === false) {
        throw new RuntimeException('Library PDF menghasilkan Surat Tagihan Cicilan yang tidak valid.');
    }

    return $pdf;
}

function installment_letter_directory($create = false)
{
    $base = admin_private_upload_directory($create);
    if ($base === null) {
        return null;
    }
    $directory = $base . DIRECTORY_SEPARATOR . 'installment-letters';
    if (!is_dir($directory) && $create && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Direktori Surat Tagihan Cicilan privat tidak dapat dibuat.');
    }
    $realDirectory = realpath($directory);
    if ($realDirectory === false || !admin_path_is_within($realDirectory, $base)) {
        return null;
    }
    if ($create && DIRECTORY_SEPARATOR !== '\\' && !@chmod($realDirectory, 0700)) {
        throw new RuntimeException('Izin direktori Surat Tagihan Cicilan tidak dapat diatur.');
    }

    return $realDirectory;
}

function installment_letter_private_file($storedPath)
{
    if (
        !is_string($storedPath) ||
        !preg_match('~^installment-letters/([a-f0-9]{32})\.pdf$~D', $storedPath, $matches)
    ) {
        return false;
    }
    $directory = installment_letter_directory(false);
    if ($directory === null) {
        return false;
    }
    $candidate = $directory . DIRECTORY_SEPARATOR . $matches[1] . '.pdf';
    if (
        !is_file($candidate) ||
        !is_readable($candidate) ||
        !admin_path_is_within($candidate, $directory)
    ) {
        return false;
    }

    return realpath($candidate);
}

function installment_store_letter_pdf($pdf)
{
    if (!is_string($pdf) || substr($pdf, 0, 5) !== '%PDF-' || strpos($pdf, '%%EOF') === false) {
        throw new RuntimeException('Data Surat Tagihan Cicilan tidak valid.');
    }
    $directory = installment_letter_directory(true);
    if ($directory === null) {
        throw new RuntimeException('Direktori Surat Tagihan Cicilan privat tidak tersedia.');
    }

    $name = bin2hex(random_bytes(16));
    $temporary = $directory . DIRECTORY_SEPARATOR . '.' . $name . '.tmp';
    $destination = $directory . DIRECTORY_SEPARATOR . $name . '.pdf';
    $handle = @fopen($temporary, 'xb');
    if ($handle === false) {
        throw new RuntimeException('File sementara Surat Tagihan Cicilan tidak dapat dibuat.');
    }
    try {
        $written = 0;
        $length = strlen($pdf);
        while ($written < $length) {
            $count = fwrite($handle, substr($pdf, $written));
            if ($count === false || $count === 0) {
                throw new RuntimeException('Surat Tagihan Cicilan tidak dapat ditulis seluruhnya.');
            }
            $written += $count;
        }
        if (!fflush($handle)) {
            throw new RuntimeException('Data Surat Tagihan Cicilan tidak dapat disimpan.');
        }
    } catch (Throwable $exception) {
        fclose($handle);
        @unlink($temporary);
        throw $exception;
    }
    fclose($handle);
    if (!@rename($temporary, $destination)) {
        @unlink($temporary);
        throw new RuntimeException('Surat Tagihan Cicilan tidak dapat dipindahkan ke penyimpanan privat.');
    }
    if (DIRECTORY_SEPARATOR !== '\\' && !@chmod($destination, 0600)) {
        throw new RuntimeException('Izin file Surat Tagihan Cicilan tidak dapat diatur.');
    }

    return [
        'storedPath' => 'installment-letters/' . $name . '.pdf',
        'path' => $destination
    ];
}

function installment_generate_application_letters(PDO $pdo, $applicationId)
{
    $query = $pdo->prepare("
        SELECT
            s.id_surat,
            s.nomor_surat,
            s.nama_penghuni,
            s.nomor_kamar,
            s.periode,
            s.nominal,
            s.jatuh_tempo,
            s.status_penerbitan,
            s.file_pdf,
            s.sha256,
            j.nomor_cicilan,
            (SELECT COUNT(*) FROM cicilan_jadwal count_j WHERE count_j.id_pengajuan = j.id_pengajuan) AS jumlah_cicilan
        FROM surat_tagihan_cicilan s
        JOIN cicilan_jadwal j ON j.id_jadwal = s.id_jadwal
        WHERE j.id_pengajuan = ?
        ORDER BY j.nomor_cicilan
    ");
    $query->execute([$applicationId]);
    $letters = $query->fetchAll();
    if (!$letters) {
        return false;
    }

    $allReady = true;
    foreach ($letters as $letter) {
        $existingPath = installment_letter_private_file($letter['file_pdf']);
        if (
            $letter['status_penerbitan'] === 'Berhasil' &&
            $existingPath !== false &&
            is_string($letter['sha256']) &&
            hash_equals($letter['sha256'], (string) hash_file('sha256', $existingPath))
        ) {
            continue;
        }

        $stored = null;
        try {
            $pdf = installment_letter_pdf_bytes($letter);
            $stored = installment_store_letter_pdf($pdf);
            $checksum = hash_file('sha256', $stored['path']);
            if ($checksum === false) {
                throw new RuntimeException('Checksum Surat Tagihan Cicilan tidak dapat dibuat.');
            }
            $update = $pdo->prepare("
                UPDATE surat_tagihan_cicilan
                SET file_pdf = ?, sha256 = ?, status_penerbitan = 'Berhasil',
                    diterbitkan_pada = COALESCE(diterbitkan_pada, NOW())
                WHERE id_surat = ?
            ");
            $update->execute([$stored['storedPath'], $checksum, $letter['id_surat']]);
        } catch (Throwable $exception) {
            $reference = admin_log_exception($exception, 'installment_letter_pdf');
            $pdo->prepare("
                UPDATE surat_tagihan_cicilan
                SET status_penerbitan = 'Gagal'
                WHERE id_surat = ?
            ")->execute([$letter['id_surat']]);
            if ($stored !== null) {
                error_log('KOSANS installment letter orphan candidate path=' . basename($stored['storedPath']));
            }
            error_log('KOSANS installment letter generation failed ref=' . $reference);
            $allReady = false;
        }
    }

    return $allReady;
}

function installment_retry_letters(PDO $pdo, $adminId, array $data)
{
    $applicationId = installment_required_id($data['id_pengajuan'] ?? null, 'ID pengajuan cicilan');
    $requestKey = installment_required_uuid($data['idempotencyKey'] ?? null);
    $payloadHash = installment_payload_hash(['applicationId' => $applicationId]);
    try {
        $pdo->beginTransaction();
        $application = installment_lock_application($pdo, $applicationId);
        $existing = installment_idempotency_lookup(
            $pdo,
            $requestKey,
            'retry_letters',
            'admin',
            $adminId,
            $payloadHash
        );
        if ($existing !== null) {
            $documentsReady = installment_application_activation_state($pdo, $applicationId)['documentsReady'];
            $pdo->commit();
            return ['id' => $existing, 'replayed' => true, 'documentsReady' => $documentsReady];
        }
        if ($application['status'] !== 'Aktif') {
            throw new KosansInstallmentException(409, 'Surat hanya dapat dibuat ulang untuk jadwal cicilan aktif.');
        }
        installment_idempotency_record(
            $pdo,
            $requestKey,
            'retry_letters',
            'admin',
            $adminId,
            $payloadHash,
            $applicationId
        );
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    return [
        'id' => $applicationId,
        'replayed' => false,
        'documentsReady' => installment_generate_application_letters($pdo, $applicationId)
    ];
}

function installment_application_data(PDO $pdo, $tenantId = null)
{
    $sql = "
        SELECT
            ca.id_pengajuan,
            ca.id_pembayaran_induk,
            ca.id_customer,
            ca.status,
            ca.revisi_aktif,
            ca.dibuat_pada,
            p.kode_tagihan,
            p.periode,
            p.nominal AS nominal_induk,
            c.nama AS nama_penghuni,
            k.no_kamar,
            u.id_usulan,
            u.nomor_revisi,
            u.dibuat_oleh
        FROM cicilan_pengajuan ca
        JOIN pembayaran p ON p.id_pembayaran = ca.id_pembayaran_induk
        JOIN detail_sewa ds
            ON ds.id_sewa = p.id_sewa
           AND ds.id_customer = ca.id_customer
        JOIN customer c ON c.id_customer = ca.id_customer
        JOIN kamar k ON k.id_kamar = ds.id_kamar
        LEFT JOIN cicilan_usulan u
            ON u.id_pengajuan = ca.id_pengajuan
           AND u.nomor_revisi = ca.revisi_aktif
    ";
    $params = [];
    if ($tenantId !== null) {
        $sql .= " WHERE ca.id_customer = ?";
        $params[] = $tenantId;
    }
    $sql .= " ORDER BY ca.dibuat_pada DESC, ca.id_pengajuan DESC LIMIT 200";
    $query = $pdo->prepare($sql);
    $query->execute($params);
    $applications = $query->fetchAll();

    $detailsQuery = $pdo->prepare("
        SELECT nomor_cicilan, nominal, jatuh_tempo
        FROM cicilan_usulan_detail
        WHERE id_usulan = ?
        ORDER BY nomor_cicilan
    ");
    $approvalsQuery = $pdo->prepare("
        SELECT pihak, keputusan, catatan, dicatat_pada
        FROM cicilan_persetujuan
        WHERE id_usulan = ?
        ORDER BY dicatat_pada
    ");
    $scheduleQuery = $pdo->prepare("
        SELECT
            j.id_jadwal,
            j.nomor_cicilan,
            j.periode,
            j.nominal,
            j.jatuh_tempo,
            s.id_surat,
            s.nomor_surat,
            s.status_penerbitan AS surat_status,
            p.id_pembayaran AS payment_id,
            p.kode_tagihan AS payment_code,
            p.status AS payment_status,
            p.metode_pembayaran AS method,
            p.tanggal_bayar AS reported_at,
            p.tanggal_konfirmasi AS confirmed_at
        FROM cicilan_jadwal j
        LEFT JOIN surat_tagihan_cicilan s ON s.id_jadwal = j.id_jadwal
        LEFT JOIN pembayaran p
            ON p.id_pembayaran_induk = j.id_pembayaran_induk
           AND p.nomor_cicilan = j.nomor_cicilan
           AND p.percobaan_cicilan = (
                SELECT MAX(p2.percobaan_cicilan)
                FROM pembayaran p2
                WHERE p2.id_pembayaran_induk = j.id_pembayaran_induk
                  AND p2.nomor_cicilan = j.nomor_cicilan
           )
        WHERE j.id_pengajuan = ?
        ORDER BY j.nomor_cicilan
    ");

    foreach ($applications as &$application) {
        $proposalId = $application['id_usulan'];
        $application['details'] = [];
        $application['approvals'] = [];
        $application['schedule'] = [];
        if ($proposalId !== null) {
            $detailsQuery->execute([$proposalId]);
            $application['details'] = $detailsQuery->fetchAll();
            $approvalsQuery->execute([$proposalId]);
            $application['approvals'] = $approvalsQuery->fetchAll();
        }
        if ($application['status'] === 'Aktif' || $application['status'] === 'Selesai') {
            $scheduleQuery->execute([$application['id_pengajuan']]);
            $application['schedule'] = $scheduleQuery->fetchAll();
        }
    }
    unset($application);

    return $applications;
}

function installment_is_open_parent(PDO $pdo, $paymentId)
{
    if (!installment_schema_is_available($pdo)) {
        return false;
    }

    $query = $pdo->prepare("
        SELECT ca.status
        FROM cicilan_pengajuan ca
        WHERE ca.id_pembayaran_induk = ?
          AND ca.status IN ('Menunggu admin', 'Menunggu penghuni', 'Aktif')
        LIMIT 1
        FOR UPDATE
    ");
    $query->execute([$paymentId]);
    return $query->fetchColumn() !== false;
}

function installment_payment_report_idempotency(
    PDO $pdo,
    $key,
    $tenantId,
    $payloadHash
) {
    $existing = installment_idempotency_lookup(
        $pdo,
        $key,
        'report_payment',
        'penghuni',
        $tenantId,
        $payloadHash
    );
    if ($existing !== null) {
        return $existing;
    }
    return null;
}

function installment_record_payment_report(
    PDO $pdo,
    $key,
    $tenantId,
    $paymentId,
    $payloadHash
) {
    installment_idempotency_record(
        $pdo,
        $key,
        'report_payment',
        'penghuni',
        $tenantId,
        $payloadHash,
        $paymentId
    );
}

function installment_create_retry_payment(PDO $pdo, $tenantId, array $data)
{
    $rejectedPaymentId = installment_required_id($data['id'] ?? null, 'ID pembayaran cicilan');
    $requestKey = installment_required_uuid($data['idempotencyKey'] ?? null);
    $payloadHash = installment_payload_hash(['paymentId' => $rejectedPaymentId]);

    try {
        $pdo->beginTransaction();
        $parentId = installment_lock_parent_for_payment($pdo, $rejectedPaymentId);
        if ($parentId === null) {
            throw new KosansInstallmentException(400, 'Pembayaran ini bukan cicilan.');
        }
        $paymentQuery = $pdo->prepare("
            SELECT
                p.id_pembayaran,
                p.id_pembayaran_induk,
                p.id_sewa,
                p.periode,
                p.nomor_cicilan,
                p.percobaan_cicilan,
                p.status,
                ca.id_customer,
                ca.status AS application_status,
                j.nominal AS schedule_amount,
                j.jatuh_tempo,
                s.status_penerbitan AS letter_status
            FROM pembayaran p
            JOIN cicilan_pengajuan ca ON ca.id_pembayaran_induk = p.id_pembayaran_induk
            JOIN cicilan_jadwal j
                ON j.id_pembayaran_induk = p.id_pembayaran_induk
               AND j.nomor_cicilan = p.nomor_cicilan
            JOIN surat_tagihan_cicilan s ON s.id_jadwal = j.id_jadwal
            JOIN detail_sewa ds
                ON ds.id_sewa = p.id_sewa
               AND ds.id_customer = ca.id_customer
            WHERE p.id_pembayaran = ?
              AND ds.id_customer = ?
            FOR UPDATE
        ");
        $paymentQuery->execute([$rejectedPaymentId, $tenantId]);
        $payment = $paymentQuery->fetch();
        if (!$payment || $payment['id_customer'] !== $tenantId) {
            throw new KosansInstallmentException(404, 'Pembayaran cicilan tidak ditemukan.');
        }

        $existing = installment_idempotency_lookup(
            $pdo,
            $requestKey,
            'retry_installment_payment',
            'penghuni',
            $tenantId,
            $payloadHash
        );
        if ($existing !== null) {
            $pdo->commit();
            return ['id' => $existing, 'replayed' => true];
        }
        if (
            $payment['application_status'] !== 'Aktif' ||
            $payment['status'] !== 'Ditolak' ||
            $payment['letter_status'] !== 'Berhasil'
        ) {
            throw new KosansInstallmentException(409, 'Pembayaran ulang hanya tersedia untuk cicilan aktif yang ditolak admin dan memiliki surat tagihan.');
        }

        $latestQuery = $pdo->prepare("
            SELECT id_pembayaran, percobaan_cicilan, status
            FROM pembayaran
            WHERE id_pembayaran_induk = ? AND nomor_cicilan = ?
            ORDER BY percobaan_cicilan DESC
            LIMIT 1
            FOR UPDATE
        ");
        $latestQuery->execute([$parentId, $payment['nomor_cicilan']]);
        $latest = $latestQuery->fetch();
        if (
            !$latest ||
            ($latest['id_pembayaran'] !== $rejectedPaymentId &&
                (
                    (int) $latest['percobaan_cicilan'] <= (int) $payment['percobaan_cicilan'] ||
                    !in_array($latest['status'], ['Menunggu', 'Menunggu verifikasi admin', 'Lunas'], true)
                )) ||
            ($latest['id_pembayaran'] === $rejectedPaymentId && $latest['status'] !== 'Ditolak')
        ) {
            throw new KosansInstallmentException(409, 'Percobaan pembayaran terbaru sudah berubah. Muat ulang portal.');
        }

        if ($latest['id_pembayaran'] !== $rejectedPaymentId) {
            installment_idempotency_record(
                $pdo,
                $requestKey,
                'retry_installment_payment',
                'penghuni',
                $tenantId,
                $payloadHash,
                $latest['id_pembayaran']
            );
            $pdo->commit();
            return ['id' => $latest['id_pembayaran'], 'replayed' => true];
        }

        $newPaymentId = kosans_allocate_id($pdo, 'tagihan');
        $insert = $pdo->prepare("
            INSERT INTO pembayaran (
                id_pembayaran, kode_tagihan, id_sewa, periode, nominal, jatuh_tempo,
                status, catatan, id_pembayaran_induk, nomor_cicilan, percobaan_cicilan
            ) VALUES (?, ?, ?, ?, ?, ?, 'Menunggu', ?, ?, ?, ?)
        ");
        $attempt = (int) $latest['percobaan_cicilan'] + 1;
        $insert->execute([
            $newPaymentId,
            $newPaymentId,
            $payment['id_sewa'],
            $payment['periode'],
            $payment['schedule_amount'],
            $payment['jatuh_tempo'],
            'Percobaan ulang pembayaran cicilan ' . $payment['nomor_cicilan'],
            $parentId,
            $payment['nomor_cicilan'],
            $attempt
        ]);
        installment_idempotency_record(
            $pdo,
            $requestKey,
            'retry_installment_payment',
            'penghuni',
            $tenantId,
            $payloadHash,
            $newPaymentId
        );
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    return ['id' => $newPaymentId, 'replayed' => false];
}

function installment_settle_parent_if_complete(PDO $pdo, $parentId, $adminId)
{
    $parentQuery = $pdo->prepare("
        SELECT nominal, status
        FROM pembayaran
        WHERE id_pembayaran = ?
        FOR UPDATE
    ");
    $parentQuery->execute([$parentId]);
    $parent = $parentQuery->fetch();
    if (!$parent || $parent['status'] === 'Lunas') {
        return false;
    }

    $scheduleQuery = $pdo->prepare("
        SELECT nomor_cicilan, nominal
        FROM cicilan_jadwal
        WHERE id_pembayaran_induk = ?
        ORDER BY nomor_cicilan
        FOR UPDATE
    ");
    $scheduleQuery->execute([$parentId]);
    $schedules = $scheduleQuery->fetchAll();
    if (!$schedules) {
        return false;
    }

    $paymentsQuery = $pdo->prepare("
        SELECT nomor_cicilan, nominal, status
        FROM pembayaran
        WHERE id_pembayaran_induk = ?
        ORDER BY nomor_cicilan, percobaan_cicilan
        FOR UPDATE
    ");
    $paymentsQuery->execute([$parentId]);
    $paid = [];
    foreach ($paymentsQuery->fetchAll() as $payment) {
        if ($payment['status'] === 'Lunas') {
            $number = (int) $payment['nomor_cicilan'];
            if (isset($paid[$number])) {
                return false;
            }
            $paid[$number] = (int) $payment['nominal'];
        }
    }

    $total = 0;
    foreach ($schedules as $schedule) {
        $number = (int) $schedule['nomor_cicilan'];
        if (
            !isset($paid[$number]) ||
            $paid[$number] !== (int) $schedule['nominal']
        ) {
            return false;
        }
        $total += $paid[$number];
    }
    if ($total !== (int) $parent['nominal']) {
        return false;
    }

    $updateParent = $pdo->prepare("
        UPDATE pembayaran
        SET status = 'Lunas', tanggal_konfirmasi = NOW(), id_admin_konfirmasi = ?
        WHERE id_pembayaran = ? AND status <> 'Lunas'
    ");
    $updateParent->execute([$adminId, $parentId]);
    $pdo->prepare("
        UPDATE cicilan_pengajuan SET status = 'Selesai'
        WHERE id_pembayaran_induk = ? AND status = 'Aktif'
    ")->execute([$parentId]);

    return true;
}
