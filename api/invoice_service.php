<?php
require_once __DIR__ . '/admin_support.php';
require_once __DIR__ . '/id_sequence.php';
require_once __DIR__ . '/installment_service.php';

class KosansInvoiceActionException extends RuntimeException
{
    public $httpStatus;

    public function __construct($httpStatus, $message)
    {
        parent::__construct($message);
        $this->httpStatus = $httpStatus;
    }
}

function invoice_id_is_valid($invoiceId)
{
    return is_string($invoiceId) &&
        preg_match('/^(?:INV[0-9]{3,}|INVPDF-[a-f0-9]{32})$/D', $invoiceId) === 1;
}

function invoice_storage_directory($create = false)
{
    $base = admin_private_upload_directory($create);
    if ($base === null) {
        return null;
    }

    $directory = $base . DIRECTORY_SEPARATOR . 'invoices';
    if (!is_dir($directory) && $create && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Direktori invoice privat tidak dapat dibuat.');
    }

    $realDirectory = realpath($directory);
    if ($realDirectory === false) {
        return null;
    }
    if (!admin_path_is_within($realDirectory, $base)) {
        throw new RuntimeException('Direktori invoice berada di luar penyimpanan privat.');
    }
    if ($create && DIRECTORY_SEPARATOR !== '\\' && !@chmod($realDirectory, 0700)) {
        throw new RuntimeException('Izin direktori invoice privat tidak dapat diatur.');
    }

    return $realDirectory;
}

function invoice_private_file($storedPath)
{
    $filename = invoice_pdf_filename($storedPath);
    if ($filename === false) {
        return false;
    }

    $directory = invoice_storage_directory(false);
    if ($directory === null) {
        return false;
    }

    $candidate = $directory . DIRECTORY_SEPARATOR . $filename;
    if (!is_file($candidate) || !is_readable($candidate) || !admin_path_is_within($candidate, $directory)) {
        return false;
    }

    return realpath($candidate);
}

function invoice_pdf_filename($storedPath)
{
    if (
        !is_string($storedPath) ||
        !preg_match('~^invoices/((?:INVPDF-[a-f0-9]{32}|[a-f0-9]{32}))\.pdf$~D', $storedPath, $matches)
    ) {
        return false;
    }

    return $matches[1] . '.pdf';
}

function invoice_pdf_file_is_valid($path, $expectedSize = null, $directory = null)
{
    $directory = $directory === null ? dirname($path) : $directory;
    if (
        !is_file($path) ||
        !is_readable($path) ||
        !admin_path_is_within($path, $directory)
    ) {
        return false;
    }

    $size = filesize($path);
    if ($size === false || $size < 8 || ($expectedSize !== null && $size !== $expectedSize)) {
        return false;
    }

    $handle = @fopen($path, 'rb');
    if ($handle === false) {
        return false;
    }

    $header = fread($handle, 5);
    $tailSize = min(1024, $size);
    $tail = fseek($handle, -$tailSize, SEEK_END) === 0 ? fread($handle, $tailSize) : false;
    fclose($handle);

    return $header === '%PDF-' && is_string($tail) && strpos($tail, '%%EOF') !== false;
}

function invoice_pdf_reference_is_valid(PDO $pdo, $invoiceId, $storedPath, $path)
{
    if (
        !invoice_id_is_valid($invoiceId) ||
        $path === false ||
        !invoice_pdf_file_is_valid($path, null, dirname($path))
    ) {
        return false;
    }

    $version = $pdo->prepare("
        SELECT sha256
        FROM invoice_pdf_version
        WHERE id_invoice = ? AND file_pdf = ?
        LIMIT 1
    ");
    $version->execute([$invoiceId, $storedPath]);
    $expectedHash = $version->fetchColumn();
    if ($expectedHash === false) {
        return true;
    }

    $actualHash = hash_file('sha256', $path);
    return $actualHash !== false && hash_equals((string) $expectedHash, $actualHash);
}

function invoice_pdf_latest_template_version(PDO $pdo, $invoiceId)
{
    $query = $pdo->prepare("
        SELECT versi_template_pdf
        FROM invoice_pdf_version
        WHERE id_invoice = ?
        ORDER BY id_versi_pdf DESC
        LIMIT 1
    ");
    $query->execute([$invoiceId]);
    $version = $query->fetchColumn();
    return $version === false ? null : (string) $version;
}

function invoice_pdf_template_version_for($installmentParentId)
{
    return $installmentParentId === null ? 'v1' : 'v2-cicilan';
}

function invoice_log_orphan_candidate($storedPath, $reason)
{
    $safePath = is_string($storedPath)
        ? preg_replace('~[^A-Za-z0-9_./-]~', '', $storedPath)
        : 'unknown';
    $safeReason = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $reason);
    error_log(sprintf(
        'KOSANS invoice PDF orphan candidate path=%s reason=%s',
        $safePath,
        $safeReason
    ));
}

function invoice_cleanup_temporary_file($path, $reason)
{
    if (is_file($path) && !@unlink($path)) {
        invoice_log_orphan_candidate(basename($path), $reason);
    }
}

function invoice_store_pdf($pdf)
{
    if (
        !is_string($pdf) ||
        substr($pdf, 0, 5) !== '%PDF-' ||
        strpos($pdf, '%%EOF') === false
    ) {
        throw new RuntimeException('Data PDF invoice tidak valid.');
    }

    $directory = invoice_storage_directory(true);
    if ($directory === null) {
        throw new RuntimeException('Direktori invoice privat tidak tersedia.');
    }

    $temporary = null;
    $handle = false;
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $temporary = $directory . DIRECTORY_SEPARATOR . '.invoice-' . bin2hex(random_bytes(16)) . '.tmp';
        $handle = @fopen($temporary, 'xb');
        if ($handle !== false) {
            break;
        }
        if (!file_exists($temporary)) {
            throw new RuntimeException('File sementara PDF invoice tidak dapat dibuat.');
        }
    }
    if ($handle === false) {
        throw new RuntimeException('Nama file sementara PDF invoice tidak dapat dialokasikan.');
    }

    $pdfLength = strlen($pdf);
    $offset = 0;
    $writeFailed = false;
    while ($offset < $pdfLength) {
        $written = fwrite($handle, substr($pdf, $offset, 8192));
        if ($written === false || $written === 0) {
            $writeFailed = true;
            break;
        }
        $offset += $written;
    }
    if (!fflush($handle)) {
        $writeFailed = true;
    }
    fclose($handle);

    if ($writeFailed || $offset !== $pdfLength) {
        invoice_cleanup_temporary_file($temporary, 'partial_write_cleanup_failed');
        throw new RuntimeException('PDF invoice gagal ditulis ke file sementara.');
    }

    if (DIRECTORY_SEPARATOR !== '\\' && !@chmod($temporary, 0600)) {
        invoice_cleanup_temporary_file($temporary, 'temporary_permission_cleanup_failed');
        throw new RuntimeException('Izin file invoice privat tidak dapat diatur.');
    }

    clearstatcache(true, $temporary);
    if (!invoice_pdf_file_is_valid($temporary, $pdfLength, $directory)) {
        invoice_cleanup_temporary_file($temporary, 'invalid_temporary_pdf_cleanup_failed');
        throw new RuntimeException('File sementara PDF invoice gagal divalidasi.');
    }

    $destination = null;
    $filename = null;
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $filename = bin2hex(random_bytes(16)) . '.pdf';
        $destination = $directory . DIRECTORY_SEPARATOR . $filename;
        if (file_exists($destination)) {
            continue;
        }
        if (@rename($temporary, $destination)) {
            break;
        }
        if (!file_exists($destination)) {
            invoice_cleanup_temporary_file($temporary, 'rename_failure_cleanup_failed');
            throw new RuntimeException('PDF invoice tidak dapat dipindahkan ke file final.');
        }
        $destination = null;
    }

    if ($destination === null || is_file($temporary)) {
        invoice_cleanup_temporary_file($temporary, 'destination_collision_cleanup_failed');
        throw new RuntimeException('Nama file final PDF invoice tidak dapat dialokasikan.');
    }

    clearstatcache(true, $destination);
    $storedPath = 'invoices/' . $filename;
    if (DIRECTORY_SEPARATOR !== '\\' && !@chmod($destination, 0600)) {
        invoice_log_orphan_candidate($storedPath, 'final_permission_setting_failed');
        throw new RuntimeException('Izin file invoice privat tidak dapat diatur.');
    }

    if (!invoice_pdf_file_is_valid($destination, $pdfLength, $directory)) {
        invoice_log_orphan_candidate($storedPath, 'final_pdf_validation_failed');
        throw new RuntimeException('File final PDF invoice gagal divalidasi.');
    }

    return $storedPath;
}

function invoice_reconcile_files(PDO $pdo)
{
    $report = [
        'checked_at' => gmdate('c'),
        'storage_directory_available' => false,
        'referenced_files' => [],
        'missing_references' => [],
        'invalid_references' => [],
        'invalid_pdf_files' => [],
        'orphan_pdfs' => [],
        'temporary_files' => [],
        'unsafe_entries' => [],
        'unrecognized_files' => []
    ];

    $rows = $pdo->query("
        SELECT id_invoice, file_pdf
        FROM invoice
        WHERE file_pdf IS NOT NULL AND file_pdf <> ''
    ")->fetchAll();
    $references = [];
    foreach ($rows as $row) {
        $filename = invoice_pdf_filename($row['file_pdf']);
        if ($filename === false) {
            $report['invalid_references'][] = [
                'id_invoice' => $row['id_invoice'],
                'file_pdf' => $row['file_pdf']
            ];
            continue;
        }
        $references[$filename][] = [
            'id_invoice' => $row['id_invoice'],
            'file_pdf' => $row['file_pdf'],
            'reference_type' => 'current_pointer',
            'sha256' => null
        ];
    }
    $versionTable = $pdo->prepare("
        SELECT 1
        FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_name = 'invoice_pdf_version'
        LIMIT 1
    ");
    $versionTable->execute();
    if ($versionTable->fetchColumn()) {
        $versions = $pdo->query("
            SELECT id_invoice, file_pdf, sha256
            FROM invoice_pdf_version
        ")->fetchAll();
        foreach ($versions as $version) {
            $filename = invoice_pdf_filename($version['file_pdf']);
            if ($filename === false) {
                $report['invalid_references'][] = [
                    'id_invoice' => $version['id_invoice'],
                    'file_pdf' => $version['file_pdf'],
                    'reference_type' => 'pdf_version'
                ];
                continue;
            }
            $references[$filename][] = [
                'id_invoice' => $version['id_invoice'],
                'file_pdf' => $version['file_pdf'],
                'reference_type' => 'pdf_version',
                'sha256' => $version['sha256']
            ];
        }
    }

    $directory = invoice_storage_directory(false);
    $report['storage_directory_available'] = $directory !== null;
    if ($directory !== null) {
        foreach (new DirectoryIterator($directory) as $entry) {
            if ($entry->isDot()) {
                continue;
            }

            $filename = $entry->getFilename();
            if ($entry->isLink()) {
                $report['unsafe_entries'][] = $filename;
                continue;
            }
            if (!$entry->isFile()) {
                continue;
            }

            if (preg_match('/\.tmp$/i', $filename)) {
                $report['temporary_files'][] = $filename;
                continue;
            }

            if (invoice_pdf_filename('invoices/' . $filename) === false) {
                $report['unrecognized_files'][] = $filename;
                continue;
            }

            if (isset($references[$filename])) {
                foreach ($references[$filename] as $reference) {
                    $resolvedPath = invoice_private_file($reference['file_pdf']);
                    if ($resolvedPath === false) {
                        $report['missing_references'][] = $reference;
                    } elseif (!invoice_pdf_file_is_valid($resolvedPath, null, $directory)) {
                        $report['invalid_pdf_files'][] = $reference;
                    } elseif (
                        $reference['sha256'] !== null &&
                        !hash_equals($reference['sha256'], (string) hash_file('sha256', $resolvedPath))
                    ) {
                        $reference['invalid_reason'] = 'sha256_mismatch';
                        $report['invalid_pdf_files'][] = $reference;
                    } else {
                        $report['referenced_files'][] = $reference;
                    }
                }
                unset($references[$filename]);
            } else {
                $report['orphan_pdfs'][] = $filename;
            }
        }
    }

    foreach ($references as $remainingReferences) {
        foreach ($remainingReferences as $reference) {
            $report['missing_references'][] = $reference;
        }
    }

    return $report;
}

function invoice_create_snapshot(PDO $pdo, $invoiceId)
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('Snapshot invoice harus dibuat di dalam transaksi.');
    }

    $existingSnapshot = $pdo->prepare("SELECT id_invoice FROM invoice_snapshot WHERE id_invoice = ? FOR UPDATE");
    $existingSnapshot->execute([$invoiceId]);
    if ($existingSnapshot->fetchColumn() !== false) {
        return false;
    }

    $query = $pdo->prepare("
        SELECT
            i.id_invoice,
            i.nomor_invoice,
            p.id_pembayaran,
            c.nama AS nama_penghuni,
            k.no_kamar AS nomor_kamar,
            p.periode AS periode_pembayaran,
            p.nominal,
            p.metode_pembayaran,
            p.tanggal_bayar,
            p.tanggal_konfirmasi,
            a.nama AS nama_admin_pengonfirmasi
        FROM invoice i
        JOIN pembayaran p ON i.id_pembayaran = p.id_pembayaran
        JOIN detail_sewa ds ON p.id_sewa = ds.id_sewa
        JOIN customer c ON ds.id_customer = c.id_customer
        JOIN kamar k ON ds.id_kamar = k.id_kamar
        LEFT JOIN admin a ON p.id_admin_konfirmasi = a.id_admin
        WHERE i.id_invoice = ?
        FOR UPDATE
    ");
    $query->execute([$invoiceId]);
    $snapshot = $query->fetch();
    if (!$snapshot) {
        throw new RuntimeException('Data invoice tidak lengkap untuk membuat snapshot.');
    }

    $snapshot['waktu_penerbitan_pertama'] = date('Y-m-d H:i:s');
    $snapshot['versi_template_pdf'] = 'v1';
    $snapshot['sumber_data_snapshot'] = 'penerbitan_awal';
    $fieldSources = [];
    foreach ([
        'nomor_invoice',
        'id_pembayaran',
        'nama_penghuni',
        'nomor_kamar',
        'periode_pembayaran',
        'nominal',
        'metode_pembayaran',
        'tanggal_bayar',
        'tanggal_konfirmasi',
        'nama_admin_pengonfirmasi',
        'waktu_penerbitan_pertama',
        'versi_template_pdf'
    ] as $field) {
        $value = $snapshot[$field];
        $fieldSources[$field] = [
            'source' => 'database_at_initial_issuance',
            'verified' => $value !== null && (!is_string($value) || trim($value) !== '')
        ];
    }
    $snapshot['sumber_data_per_field'] = json_encode($fieldSources, JSON_UNESCAPED_UNICODE);
    if ($snapshot['sumber_data_per_field'] === false) {
        throw new RuntimeException('Provenance snapshot invoice tidak dapat diserialisasi.');
    }
    $snapshot['status_verifikasi'] = invoice_snapshot_fields_are_complete($snapshot, $fieldSources)
        ? 'Lengkap'
        : 'Tidak lengkap';

    $insert = $pdo->prepare("
        INSERT INTO invoice_snapshot (
            id_invoice,
            nomor_invoice,
            id_pembayaran,
            nama_penghuni,
            nomor_kamar,
            periode_pembayaran,
            nominal,
            metode_pembayaran,
            tanggal_bayar,
            tanggal_konfirmasi,
            nama_admin_pengonfirmasi,
            waktu_penerbitan_pertama,
            versi_template_pdf,
            status_verifikasi,
            sumber_data_snapshot,
            sumber_data_per_field
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $insert->execute([
        $snapshot['id_invoice'],
        $snapshot['nomor_invoice'],
        $snapshot['id_pembayaran'],
        $snapshot['nama_penghuni'],
        $snapshot['nomor_kamar'],
        $snapshot['periode_pembayaran'],
        $snapshot['nominal'],
        $snapshot['metode_pembayaran'],
        $snapshot['tanggal_bayar'],
        $snapshot['tanggal_konfirmasi'],
        $snapshot['nama_admin_pengonfirmasi'],
        $snapshot['waktu_penerbitan_pertama'],
        $snapshot['versi_template_pdf'],
        $snapshot['status_verifikasi'],
        $snapshot['sumber_data_snapshot'],
        $snapshot['sumber_data_per_field']
    ]);

    return true;
}

function invoice_snapshot_fields_are_complete(array $values, array $fieldSources)
{
    $requiredFields = [
        'nomor_invoice',
        'id_pembayaran',
        'nama_penghuni',
        'nomor_kamar',
        'periode_pembayaran',
        'nominal',
        'metode_pembayaran',
        'tanggal_bayar',
        'tanggal_konfirmasi',
        'nama_admin_pengonfirmasi',
        'waktu_penerbitan_pertama',
        'versi_template_pdf'
    ];
    foreach ($requiredFields as $field) {
        if (
            !array_key_exists($field, $values) ||
            $values[$field] === null ||
            (is_string($values[$field]) && trim($values[$field]) === '') ||
            !isset($fieldSources[$field]['verified']) ||
            $fieldSources[$field]['verified'] !== true
        ) {
            return false;
        }
    }

    return in_array($values['metode_pembayaran'], ['QRIS', 'Offline'], true)
        && invoice_snapshot_timestamp_is_valid($values['tanggal_bayar'])
        && invoice_snapshot_timestamp_is_valid($values['tanggal_konfirmasi'])
        && invoice_snapshot_timestamp_is_valid($values['waktu_penerbitan_pertama'])
        && $values['versi_template_pdf'] === 'v1';
}

function invoice_snapshot_timestamp_is_valid($value)
{
    if (!is_string($value)) {
        return false;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $date !== false
        && (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
        && $date->format('Y-m-d H:i:s') === $value;
}

function invoice_snapshot_effective_values(PDO $pdo, array $snapshot)
{
    $values = [
        'nomor_invoice' => $snapshot['nomor_invoice'],
        'id_pembayaran' => $snapshot['id_pembayaran'],
        'nama_penghuni' => $snapshot['nama_penghuni'],
        'nomor_kamar' => $snapshot['nomor_kamar'],
        'periode_pembayaran' => $snapshot['periode_pembayaran'],
        'nominal' => $snapshot['nominal'],
        'metode_pembayaran' => $snapshot['metode_pembayaran'],
        'tanggal_bayar' => $snapshot['tanggal_bayar'],
        'tanggal_konfirmasi' => $snapshot['tanggal_konfirmasi'],
        'nama_admin_pengonfirmasi' => $snapshot['nama_admin_pengonfirmasi'],
        'waktu_penerbitan_pertama' => $snapshot['waktu_penerbitan_pertama'],
        'versi_template_pdf' => $snapshot['versi_template_pdf']
    ];
    $fieldSources = json_decode($snapshot['sumber_data_per_field'], true);
    if (!is_array($fieldSources)) {
        $fieldSources = [];
    }

    $corrections = $pdo->prepare("
        SELECT nilai_baru
        FROM invoice_snapshot_correction
        WHERE id_invoice = ?
        ORDER BY nomor_revisi ASC
    ");
    $corrections->execute([$snapshot['id_invoice']]);
    foreach ($corrections->fetchAll(PDO::FETCH_COLUMN) as $serializedValues) {
        $correctedValues = json_decode($serializedValues, true);
        if (!is_array($correctedValues)) {
            throw new RuntimeException('Riwayat koreksi snapshot invoice tidak valid.');
        }
        foreach ($correctedValues as $field => $value) {
            $values[$field] = $value;
            $fieldSources[$field] = [
                'source' => 'admin_correction',
                'verified' => true
            ];
        }
    }

    return [
        'values' => $values,
        'field_sources' => $fieldSources,
        'complete' => invoice_snapshot_fields_are_complete($values, $fieldSources)
    ];
}

function invoice_record_snapshot_correction(PDO $pdo, $invoiceId, array $changes, $reason, $evidence, $adminId)
{
    $allowedFields = [
        'nama_penghuni',
        'nomor_kamar',
        'periode_pembayaran',
        'nominal',
        'metode_pembayaran',
        'tanggal_bayar',
        'tanggal_konfirmasi',
        'nama_admin_pengonfirmasi',
        'waktu_penerbitan_pertama',
        'versi_template_pdf'
    ];
    if (!$changes) {
        throw new KosansInvoiceActionException(400, 'Pilih setidaknya satu nilai snapshot untuk dikoreksi.');
    }

    $reason = trim((string) $reason);
    $evidence = trim((string) $evidence);
    if ($reason === '' || strlen($reason) > 2000 || $evidence === '' || strlen($evidence) > 1000) {
        throw new KosansInvoiceActionException(400, 'Alasan dan sumber bukti koreksi wajib diisi.');
    }
    if (!is_string($adminId) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $adminId)) {
        throw new KosansInvoiceActionException(400, 'Admin pengoreksi tidak valid.');
    }

    $normalizedChanges = [];
    $stringLimits = [
        'nama_penghuni' => 50,
        'nomor_kamar' => 50,
        'periode_pembayaran' => 50,
        'nama_admin_pengonfirmasi' => 100,
        'versi_template_pdf' => 32
    ];
    foreach ($changes as $field => $value) {
        if (!in_array($field, $allowedFields, true)) {
            throw new KosansInvoiceActionException(400, 'Kolom snapshot yang dikoreksi tidak diizinkan.');
        }
        if ($field === 'nominal') {
            if ((!is_string($value) && !is_int($value)) || !preg_match('/^[0-9]+$/', (string) $value)) {
                throw new KosansInvoiceActionException(400, 'Nominal koreksi tidak valid.');
            }
            $value = filter_var($value, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 2147483647]
            ]);
            if ($value === false) {
                throw new KosansInvoiceActionException(400, 'Nominal koreksi di luar rentang.');
            }
        } elseif (in_array($field, ['tanggal_bayar', 'tanggal_konfirmasi', 'waktu_penerbitan_pertama'], true)) {
            if (!invoice_snapshot_timestamp_is_valid($value)) {
                throw new KosansInvoiceActionException(400, 'Tanggal koreksi harus berformat YYYY-MM-DD HH:MM:SS.');
            }
        } elseif ($field === 'metode_pembayaran') {
            if (!in_array($value, ['QRIS', 'Offline'], true)) {
                throw new KosansInvoiceActionException(400, 'Metode pembayaran koreksi tidak valid.');
            }
        } elseif (
            !is_string($value) ||
            trim($value) === '' ||
            strlen($value) > ($stringLimits[$field] ?? 100)
        ) {
            throw new KosansInvoiceActionException(400, 'Nilai koreksi tidak valid.');
        } else {
            $value = trim($value);
        }
        $normalizedChanges[$field] = $value;
    }

    try {
        $pdo->beginTransaction();
        $query = $pdo->prepare("SELECT * FROM invoice_snapshot WHERE id_invoice = ? FOR UPDATE");
        $query->execute([$invoiceId]);
        $snapshot = $query->fetch();
        if (!$snapshot) {
            throw new KosansInvoiceActionException(404, 'Snapshot invoice tidak ditemukan.');
        }
        $effective = invoice_snapshot_effective_values($pdo, $snapshot);
        $oldValues = [];
        foreach ($normalizedChanges as $field => $value) {
            $oldValues[$field] = $effective['values'][$field];
        }

        $revisionQuery = $pdo->prepare("
            SELECT COALESCE(MAX(nomor_revisi), 0) + 1
            FROM invoice_snapshot_correction
            WHERE id_invoice = ?
        ");
        $revisionQuery->execute([$invoiceId]);
        $revision = (int) $revisionQuery->fetchColumn();
        $insert = $pdo->prepare("
            INSERT INTO invoice_snapshot_correction (
                id_invoice, nomor_revisi, nilai_lama, nilai_baru, alasan, sumber_bukti, id_admin
            ) VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $insert->execute([
            $invoiceId,
            $revision,
            json_encode($oldValues, JSON_UNESCAPED_UNICODE),
            json_encode($normalizedChanges, JSON_UNESCAPED_UNICODE),
            $reason,
            $evidence,
            $adminId
        ]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    return ['revision' => $revision];
}

function invoice_pdf_bytes(array $invoice)
{
    $autoload = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
    if (!is_file($autoload)) {
        throw new RuntimeException('Library PDF belum tersedia. Jalankan composer install pada server.');
    }
    require_once $autoload;

    $requiredFields = [
        'nomor_invoice',
        'id_pembayaran',
        'resident_name',
        'room',
        'period',
        'amount',
        'method',
        'confirmed_at',
        'payment_status'
    ];
    foreach ($requiredFields as $field) {
        if (!isset($invoice[$field]) || !is_scalar($invoice[$field]) || (string) $invoice[$field] === '') {
            throw new RuntimeException('Data invoice belum lengkap untuk membuat PDF.');
        }
    }
    if ($invoice['payment_status'] !== 'Lunas') {
        throw new RuntimeException('Bukti pembayaran hanya dapat dibuat untuk pembayaran berstatus Lunas.');
    }

    $isInstallment = isset($invoice['installment_parent_id']) &&
        is_string($invoice['installment_parent_id']) &&
        $invoice['installment_parent_id'] !== '';
    if (
        $isInstallment &&
        (
            !isset($invoice['installment_number']) ||
            !is_numeric($invoice['installment_number']) ||
            (int) $invoice['installment_number'] < 1 ||
            !isset($invoice['parent_payment_status']) ||
            !is_string($invoice['parent_payment_status'])
        )
    ) {
        throw new RuntimeException('Data jadwal cicilan tidak lengkap untuk membuat bukti pembayaran.');
    }

    try {
        $confirmationDate = new DateTimeImmutable($invoice['confirmed_at']);
        $formattedConfirmationDate = $confirmationDate->format('d/m/Y H:i');
    } catch (Throwable $exception) {
        throw new RuntimeException('Tanggal konfirmasi invoice tidak valid.', 0, $exception);
    }

    $escape = function ($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    };
    $amount = number_format((int) $invoice['amount'], 0, ',', '.');
    $paymentStatusLabel = $invoice['payment_status'] === 'Lunas' ? 'LUNAS' : 'BELUM LUNAS';
    $adminName = isset($invoice['admin_name']) && $invoice['admin_name'] !== ''
        ? $escape($invoice['admin_name'])
        : 'Admin KOSAN&#039;S';
    $documentTitle = $isInstallment ? 'Bukti Pembayaran Cicilan' : 'Invoice Pembayaran';
    $documentSubtitle = $isInstallment ? 'BUKTI PEMBAYARAN CICILAN' : 'INVOICE PEMBAYARAN SEWA';
    $amountLabel = $isInstallment ? 'Nominal cicilan dibayar' : 'Total pembayaran diterima';
    $paidMessage = $isInstallment
        ? 'Pembayaran cicilan ini telah diterima dan diverifikasi oleh admin KOSAN&#039;S.'
        : 'Pembayaran telah diterima dan dikonfirmasi oleh admin KOSAN&#039;S.';
    $footerMessage = $isInstallment
        ? 'Bukti ini hanya untuk pembayaran cicilan yang tercantum. Status tagihan induk ditampilkan secara terpisah.'
        : 'Simpan invoice ini sebagai bukti pembayaran sewa.';
    $installmentRows = '';
    if ($isInstallment) {
        $paidDate = isset($invoice['paid_at']) && is_string($invoice['paid_at']) && $invoice['paid_at'] !== ''
            ? $invoice['paid_at']
            : null;
        if ($paidDate !== null) {
            try {
                $paidDate = (new DateTimeImmutable($paidDate))->format('d/m/Y H:i');
            } catch (Throwable $exception) {
                throw new RuntimeException('Tanggal pembayaran cicilan tidak valid.', 0, $exception);
            }
        } else {
            $paidDate = 'Tidak tersedia';
        }
        $parentStatus = $invoice['parent_payment_status'] === 'Lunas' ? 'LUNAS' : 'BELUM LUNAS';
        $installmentRows =
            '<tr><td>Tagihan induk</td><td>' . $escape($invoice['installment_parent_id']) . '</td></tr>' .
            '<tr><td>Nomor cicilan</td><td>' . $escape($invoice['installment_number']) . '</td></tr>' .
            '<tr><td>Nominal cicilan</td><td>Rp' . $escape($amount) . '</td></tr>' .
            '<tr><td>Tanggal pembayaran</td><td>' . $escape($paidDate) . '</td></tr>' .
            '<tr><td>Status verifikasi admin</td><td><strong>DIVERIFIKASI</strong></td></tr>' .
            '<tr><td>Status tagihan induk</td><td><strong>' . $parentStatus . '</strong></td></tr>';
    }

    $html = '<!doctype html><html lang="id"><head><meta charset="utf-8"><style>
        @page { margin: 32px 42px; }
        body { font-family: "DejaVu Sans", sans-serif; color: #27392e; font-size: 12px; }
        .header { background: #294b39; color: #fff; padding: 22px 24px; border-radius: 12px; }
        .brand { display: table; }
        .mark, .brand-name { display: table-cell; vertical-align: middle; }
        .brand-name { padding-left: 12px; font-size: 21px; font-weight: bold; letter-spacing: 1px; }
        .subtitle { margin-top: 16px; color: #dce8df; font-size: 11px; }
        h1 { margin: 26px 0 6px; color: #294b39; font-size: 22px; }
        .invoice-number { color: #6a796f; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; margin-top: 24px; }
        td { padding: 11px 12px; border-bottom: 1px solid #e4eae5; }
        td:first-child { width: 38%; color: #66746a; }
        .total { margin-top: 18px; padding: 15px; background: #f0f5f0; border-left: 4px solid #567d60; }
        .total span { display: block; color: #65756a; font-size: 11px; }
        .total strong { display: block; margin-top: 5px; color: #294b39; font-size: 22px; }
        .paid { margin-top: 22px; padding: 12px; border: 1px solid #bfd4c2; border-radius: 8px; color: #315d3b; font-weight: bold; }
        .footer { margin-top: 28px; color: #718076; font-size: 10px; line-height: 1.6; }
    </style></head><body>
        <div class="header">
            <div class="brand">
                <span class="mark">
                    <svg width="48" height="48" viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg">
                        <circle cx="32" cy="32" r="29" fill="none" stroke="#fff" stroke-width="2"/>
                        <path d="M13 31.5 32 15l19 16.5M20 29v20h24V29M27 49V36h10v13" fill="none" stroke="#fff" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <span class="brand-name">KOSAN&#039;S</span>
            </div>
            <div class="subtitle">' . $documentSubtitle . '</div>
        </div>
        <h1>' . $documentTitle . '</h1>
        <div class="invoice-number">Nomor invoice: <strong>' . $escape($invoice['nomor_invoice']) . '</strong></div>
        <table>
            <tr><td>Tanggal konfirmasi</td><td>' . $escape($formattedConfirmationDate) . '</td></tr>
            <tr><td>Nama penghuni</td><td>' . $escape($invoice['resident_name']) . '</td></tr>
            <tr><td>Nomor kamar</td><td>' . $escape($invoice['room']) . '</td></tr>
            <tr><td>ID pembayaran</td><td>' . $escape($invoice['id_pembayaran']) . '</td></tr>
            <tr><td>Periode sewa</td><td>' . $escape($invoice['period']) . '</td></tr>
            <tr><td>Metode pembayaran</td><td>' . $escape($invoice['method']) . '</td></tr>
            <tr><td>Status pembayaran</td><td><strong>' . $paymentStatusLabel . '</strong></td></tr>
            <tr><td>Dikonfirmasi oleh</td><td>' . $adminName . '</td></tr>
            ' . $installmentRows . '
        </table>
        <div class="total"><span>' . $amountLabel . '</span><strong>Rp' . $escape($amount) . '</strong></div>
        <div class="paid">' . $paidMessage . '</div>
        <div class="footer">Dokumen ini diterbitkan secara otomatis oleh sistem KOSAN&#039;S. ' . $footerMessage . '</div>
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
    if (!is_string($pdf) || substr($pdf, 0, 5) !== '%PDF-') {
        throw new RuntimeException('Library PDF menghasilkan dokumen yang tidak valid.');
    }

    return $pdf;
}

function admin_generate_invoice_pdf(PDO $pdo, $invoiceId, $adminId = null)
{
    $storedPath = null;
    $existingPath = false;
    $existingPdfValid = false;
    $previousStoredPath = null;
    $hasInstallmentSchema = installment_schema_is_available($pdo);
    $installmentFields = $hasInstallmentSchema
        ? ",
            p.id_pembayaran_induk AS installment_parent_id,
            p.nomor_cicilan AS installment_number,
            p.nominal AS current_payment_amount,
            installment_parent.status AS parent_payment_status,
            installment_schedule.nominal AS schedule_amount"
        : ",
            NULL AS installment_parent_id,
            NULL AS installment_number,
            p.nominal AS current_payment_amount,
            NULL AS parent_payment_status,
            NULL AS schedule_amount";
    $installmentJoins = $hasInstallmentSchema
        ? "
            LEFT JOIN pembayaran installment_parent
                ON installment_parent.id_pembayaran = p.id_pembayaran_induk
            LEFT JOIN cicilan_jadwal installment_schedule
                ON installment_schedule.id_pembayaran_induk = p.id_pembayaran_induk
               AND installment_schedule.nomor_cicilan = p.nomor_cicilan"
        : '';
    try {
        $pdo->beginTransaction();
        $query = $pdo->prepare("
            SELECT
                i.id_invoice,
                i.kode_invoice AS display_invoice_id,
                i.id_pembayaran,
                i.nomor_invoice,
                i.file_pdf,
                i.status_penerbitan,
                s.id_invoice AS snapshot_id,
                s.nomor_invoice AS snapshot_nomor_invoice,
                s.id_pembayaran AS snapshot_id_pembayaran,
                s.nama_penghuni AS snapshot_nama_penghuni,
                s.nomor_kamar AS snapshot_nomor_kamar,
                s.periode_pembayaran AS snapshot_periode_pembayaran,
                s.nominal AS snapshot_nominal,
                s.metode_pembayaran AS snapshot_metode_pembayaran,
                s.tanggal_konfirmasi AS snapshot_tanggal_konfirmasi,
                s.nama_admin_pengonfirmasi AS snapshot_nama_admin,
                s.tanggal_bayar AS snapshot_tanggal_bayar,
                s.waktu_penerbitan_pertama AS snapshot_waktu_penerbitan,
                s.versi_template_pdf AS snapshot_versi_template,
                s.sumber_data_per_field AS snapshot_sumber_per_field,
                s.status_verifikasi AS snapshot_status_verifikasi,
                s.sumber_data_snapshot AS snapshot_sumber,
                p.status AS payment_status,
                p.periode AS period,
                p.nominal AS amount,
                p.metode_pembayaran AS method,
                p.tanggal_konfirmasi AS confirmed_at,
                p.tanggal_bayar AS current_payment_date,
                p.id_admin_konfirmasi AS verified_admin_id
                $installmentFields,
                i.diterbitkan_pada
            FROM invoice i
            JOIN pembayaran p ON i.id_pembayaran = p.id_pembayaran
            LEFT JOIN invoice_snapshot s ON s.id_invoice = i.id_invoice
            $installmentJoins
            WHERE i.id_invoice = ?
            FOR UPDATE
        ");
        $query->execute([$invoiceId]);
        $invoice = $query->fetch();
        if (!$invoice) {
            throw new KosansInvoiceActionException(404, 'Invoice tidak ditemukan.');
        }
        if ($invoice['payment_status'] !== 'Lunas') {
            throw new KosansInvoiceActionException(409, 'Regenerasi hanya tersedia untuk invoice pembayaran berstatus Lunas.');
        }

        $previousStoredPath = $invoice['file_pdf'];
        $existingPath = invoice_private_file($previousStoredPath);
        $existingPdfValid = invoice_pdf_reference_is_valid(
            $pdo,
            $invoice['id_invoice'],
            $previousStoredPath,
            $existingPath
        );
        $targetTemplateVersion = invoice_pdf_template_version_for($invoice['installment_parent_id']);
        $needsInstallmentPdfRefresh = $invoice['installment_parent_id'] !== null &&
            invoice_pdf_latest_template_version($pdo, $invoice['id_invoice']) !== $targetTemplateVersion;
        if (
            $invoice['status_penerbitan'] === 'Berhasil' &&
            $existingPdfValid &&
            !$needsInstallmentPdfRefresh
        ) {
            $pdo->commit();
            return [
                'invoiceStatus' => 'Berhasil',
                'invoiceId' => $invoice['id_invoice'],
                'displayInvoiceId' => $invoice['display_invoice_id'],
                'invoiceNumber' => $invoice['nomor_invoice'],
                'message' => 'Invoice sudah tersedia.'
            ];
        }

        if ($invoice['snapshot_id'] === null) {
            throw new KosansInvoiceActionException(
                409,
                'Snapshot historis invoice belum tersedia; regenerasi ditolak agar tidak memakai data penghuni atau pembayaran terkini.'
            );
        }

        $snapshot = [
            'id_invoice' => $invoice['snapshot_id'],
            'nomor_invoice' => $invoice['snapshot_nomor_invoice'],
            'id_pembayaran' => $invoice['snapshot_id_pembayaran'],
            'nama_penghuni' => $invoice['snapshot_nama_penghuni'],
            'nomor_kamar' => $invoice['snapshot_nomor_kamar'],
            'periode_pembayaran' => $invoice['snapshot_periode_pembayaran'],
            'nominal' => $invoice['snapshot_nominal'],
            'metode_pembayaran' => $invoice['snapshot_metode_pembayaran'],
            'tanggal_bayar' => $invoice['snapshot_tanggal_bayar'],
            'tanggal_konfirmasi' => $invoice['snapshot_tanggal_konfirmasi'],
            'nama_admin_pengonfirmasi' => $invoice['snapshot_nama_admin'],
            'waktu_penerbitan_pertama' => $invoice['snapshot_waktu_penerbitan'],
            'versi_template_pdf' => $invoice['snapshot_versi_template'],
            'sumber_data_per_field' => $invoice['snapshot_sumber_per_field']
        ];
        $effectiveSnapshot = invoice_snapshot_effective_values($pdo, $snapshot);
        if (!$effectiveSnapshot['complete']) {
            throw new KosansInvoiceActionException(
                409,
                'Snapshot invoice tidak lengkap atau belum terverifikasi; lengkapi melalui koreksi admin berjejak sebelum regenerasi.'
            );
        }
        if (
            $effectiveSnapshot['values']['id_pembayaran'] !== $invoice['id_pembayaran'] ||
            $effectiveSnapshot['values']['nomor_invoice'] !== $invoice['nomor_invoice']
        ) {
            throw new KosansInvoiceActionException(409, 'Identitas snapshot tidak cocok dengan invoice; regenerasi ditolak.');
        }
        if ($effectiveSnapshot['values']['versi_template_pdf'] !== 'v1') {
            throw new KosansInvoiceActionException(409, 'Versi template snapshot belum didukung oleh generator PDF.');
        }
        if ($invoice['installment_parent_id'] !== null) {
            if (
                $invoice['parent_payment_status'] === null ||
                $invoice['installment_number'] === null ||
                $invoice['schedule_amount'] === null ||
                $invoice['verified_admin_id'] === null ||
                $invoice['confirmed_at'] === null ||
                (int) $invoice['current_payment_amount'] !== (int) $invoice['schedule_amount'] ||
                (int) $effectiveSnapshot['values']['nominal'] !== (int) $invoice['schedule_amount']
            ) {
                throw new KosansInvoiceActionException(
                    409,
                    'Data verifikasi atau relasi pembayaran dan jadwal cicilan tidak lengkap; PDF tidak diterbitkan.'
                );
            }
        }

        $invoice['nomor_invoice'] = $effectiveSnapshot['values']['nomor_invoice'];
        $invoice['id_pembayaran'] = $effectiveSnapshot['values']['id_pembayaran'];
        $invoice['resident_name'] = $effectiveSnapshot['values']['nama_penghuni'];
        $invoice['room'] = $effectiveSnapshot['values']['nomor_kamar'];
        $invoice['period'] = $effectiveSnapshot['values']['periode_pembayaran'];
        $invoice['amount'] = $effectiveSnapshot['values']['nominal'];
        $invoice['method'] = $effectiveSnapshot['values']['metode_pembayaran'];
        $invoice['confirmed_at'] = $effectiveSnapshot['values']['tanggal_konfirmasi'];
        $invoice['admin_name'] = $effectiveSnapshot['values']['nama_admin_pengonfirmasi'];
        $invoice['paid_at'] = $effectiveSnapshot['values']['tanggal_bayar'];

        try {
            $pdf = invoice_pdf_bytes($invoice);
            $storedPath = invoice_store_pdf($pdf);
        } catch (Throwable $pdfException) {
            $reference = admin_log_exception($pdfException, 'invoice_pdf');
            $hasPreviousPdf = $existingPdfValid;
            $failureStatus = $hasPreviousPdf ? 'Berhasil' : 'Gagal';
            $failed = $pdo->prepare("UPDATE invoice SET status_penerbitan = ? WHERE id_invoice = ?");
            $failed->execute([$failureStatus, $invoice['id_invoice']]);
            $pdo->commit();
            return [
                'invoiceStatus' => $failureStatus,
                'invoiceId' => $invoice['id_invoice'],
                'displayInvoiceId' => $invoice['display_invoice_id'],
                'invoiceNumber' => $invoice['nomor_invoice'],
                'message' => $hasPreviousPdf
                    ? 'PDF baru gagal dibuat; file invoice sebelumnya tetap tersedia. Referensi: ' . $reference
                    : 'Pembayaran telah dikonfirmasi, tetapi PDF invoice gagal dibuat. Coba terbitkan ulang. Referensi: ' . $reference
            ];
        }

        $templateVersion = $targetTemplateVersion;
        $versionSource = $previousStoredPath === null || $previousStoredPath === ''
            ? 'penerbitan_awal'
            : 'regenerasi';
        $finalPath = invoice_private_file($storedPath);
        if (
            $finalPath === false ||
            !invoice_pdf_reference_is_valid($pdo, $invoice['id_invoice'], $storedPath, $finalPath)
        ) {
            throw new RuntimeException('File final PDF tidak tersedia setelah validasi.');
        }
        $checksum = hash_file('sha256', $finalPath);
        if ($checksum === false) {
            throw new RuntimeException('Checksum PDF invoice tidak dapat dibuat.');
        }
        $version = $pdo->prepare("
            INSERT INTO invoice_pdf_version (
                id_invoice, file_pdf, sha256, versi_template_pdf, sumber_versi, dibuat_pada, id_admin
            ) VALUES (?, ?, ?, ?, ?, NOW(), ?)
        ");
        $version->execute([
            $invoice['id_invoice'],
            $storedPath,
            $checksum,
            $templateVersion,
            $versionSource,
            $adminId
        ]);
        $update = $pdo->prepare("
            UPDATE invoice
            SET file_pdf = ?, status_penerbitan = 'Berhasil',
                diterbitkan_pada = COALESCE(diterbitkan_pada, NOW())
            WHERE id_invoice = ?
        ");
        $update->execute([$storedPath, $invoice['id_invoice']]);
        $pdo->commit();

        return [
            'invoiceStatus' => 'Berhasil',
            'invoiceId' => $invoice['id_invoice'],
            'displayInvoiceId' => $invoice['display_invoice_id'],
            'invoiceNumber' => $invoice['nomor_invoice'],
            'message' => 'Invoice PDF berhasil diterbitkan.'
        ];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($storedPath !== null) {
            invoice_log_orphan_candidate($storedPath, 'database_update_or_commit_failed');
        }
        throw $exception;
    }
}

function admin_confirm_payment_and_issue_invoice(PDO $pdo, $paymentId, $adminId, $method)
{
    if (!in_array($method, ['QRIS', 'Offline'], true)) {
        throw new KosansInvoiceActionException(400, 'Pilih metode pembayaran yang benar-benar diterima.');
    }

    try {
        $pdo->beginTransaction();
        $parentId = installment_lock_parent_for_payment($pdo, $paymentId);
        $installmentPaymentColumns = installment_schema_is_available($pdo)
            ? ', id_pembayaran_induk, nomor_cicilan'
            : ', NULL AS id_pembayaran_induk, NULL AS nomor_cicilan';
        $paymentQuery = $pdo->prepare("
            SELECT
                id_pembayaran,
                status,
                metode_pembayaran
                $installmentPaymentColumns
            FROM pembayaran
            WHERE id_pembayaran = ?
            FOR UPDATE
        ");
        $paymentQuery->execute([$paymentId]);
        $payment = $paymentQuery->fetch();
        if (!$payment) {
            throw new KosansInvoiceActionException(404, 'Pembayaran tidak ditemukan.');
        }
        if ($parentId === null && installment_is_open_parent($pdo, $paymentId)) {
            throw new KosansInvoiceActionException(
                409,
                'Tagihan induk sedang diproses melalui jadwal cicilan.'
            );
        }
        if (
            $payment['id_pembayaran_induk'] !== null &&
            $payment['status'] !== 'Menunggu verifikasi admin' &&
            $payment['status'] !== 'Lunas'
        ) {
            throw new KosansInvoiceActionException(
                409,
                'Pembayaran cicilan harus dilaporkan penghuni sebelum diverifikasi admin.'
            );
        }

        if (in_array($payment['status'], ['Menunggu', 'Menunggu verifikasi admin'], true)) {
            $update = $pdo->prepare("UPDATE pembayaran SET status = 'Lunas', metode_pembayaran = ?, tanggal_konfirmasi = NOW(), id_admin_konfirmasi = ? WHERE id_pembayaran = ?");
            $update->execute([$method, $adminId, $paymentId]);
        } elseif ($payment['status'] === 'Lunas') {
            if ($payment['metode_pembayaran'] === null) {
                $pdo->prepare("UPDATE pembayaran SET metode_pembayaran = ? WHERE id_pembayaran = ?")
                    ->execute([$method, $paymentId]);
            } elseif ($payment['metode_pembayaran'] !== $method) {
                throw new KosansInvoiceActionException(409, 'Metode pembayaran pada transaksi lunas tidak dapat diubah.');
            }
        } elseif ($payment['status'] === 'Ditolak') {
            throw new KosansInvoiceActionException(409, 'Pembayaran yang ditolak tidak dapat dikonfirmasi; buat tagihan baru jika pembayaran diulang.');
        } else {
            throw new KosansInvoiceActionException(409, 'Status pembayaran tidak dapat dikonfirmasi.');
        }

        $invoiceQuery = $pdo->prepare("SELECT id_invoice FROM invoice WHERE id_pembayaran = ? FOR UPDATE");
        $invoiceQuery->execute([$paymentId]);
        $invoiceId = $invoiceQuery->fetchColumn();
        if ($invoiceId === false) {
            $invoiceId = kosans_allocate_id($pdo, 'invoice_pk');
            $invoiceDisplayId = kosans_allocate_id($pdo, 'invoice');
            $invoiceNumber = kosans_allocate_monthly_invoice_number($pdo);
            $insert = $pdo->prepare("INSERT INTO invoice (id_invoice, id_pembayaran, kode_invoice, nomor_invoice, status_penerbitan) VALUES (?, ?, ?, ?, 'Menunggu')");
            $insert->execute([$invoiceId, $paymentId, $invoiceDisplayId, $invoiceNumber]);
            invoice_create_snapshot($pdo, $invoiceId);
        }
        if ($parentId !== null) {
            installment_settle_parent_if_complete($pdo, $parentId, $adminId);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    return admin_generate_invoice_pdf($pdo, $invoiceId, $adminId);
}

function admin_retry_invoice(PDO $pdo, $paymentId, $method = null, $adminId = null)
{
    try {
        $pdo->beginTransaction();
        $paymentQuery = $pdo->prepare("SELECT id_pembayaran, status, metode_pembayaran FROM pembayaran WHERE id_pembayaran = ? FOR UPDATE");
        $paymentQuery->execute([$paymentId]);
        $payment = $paymentQuery->fetch();
        if (!$payment) {
            throw new KosansInvoiceActionException(404, 'Pembayaran tidak ditemukan.');
        }
        if ($payment['status'] !== 'Lunas') {
            throw new KosansInvoiceActionException(409, 'Invoice hanya dapat diterbitkan ulang untuk pembayaran berstatus Lunas.');
        }

        $invoiceQuery = $pdo->prepare("SELECT id_invoice FROM invoice WHERE id_pembayaran = ? FOR UPDATE");
        $invoiceQuery->execute([$paymentId]);
        $invoiceId = $invoiceQuery->fetchColumn();
        if ($invoiceId === false) {
            if ($payment['metode_pembayaran'] === null && in_array($method, ['QRIS', 'Offline'], true)) {
                $pdo->prepare("UPDATE pembayaran SET metode_pembayaran = ? WHERE id_pembayaran = ?")
                    ->execute([$method, $paymentId]);
            } elseif ($method !== null && $payment['metode_pembayaran'] !== $method) {
                throw new KosansInvoiceActionException(409, 'Metode pembayaran pada transaksi lunas tidak dapat diubah.');
            }
        }
        if ($invoiceId === false) {
            $invoiceId = kosans_allocate_id($pdo, 'invoice_pk');
            $invoiceDisplayId = kosans_allocate_id($pdo, 'invoice');
            $invoiceNumber = kosans_allocate_monthly_invoice_number($pdo);
            $insert = $pdo->prepare("INSERT INTO invoice (id_invoice, id_pembayaran, kode_invoice, nomor_invoice, status_penerbitan) VALUES (?, ?, ?, ?, 'Menunggu')");
            $insert->execute([$invoiceId, $paymentId, $invoiceDisplayId, $invoiceNumber]);
            invoice_create_snapshot($pdo, $invoiceId);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    return admin_generate_invoice_pdf($pdo, $invoiceId, $adminId);
}
