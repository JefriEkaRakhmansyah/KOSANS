<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$_SERVER['REQUEST_METHOD'] = 'CLI';
if (empty($_SERVER['DOCUMENT_ROOT'])) {
    $_SERVER['DOCUMENT_ROOT'] = dirname(dirname(__DIR__));
}

require_once __DIR__ . '/../api/config.php';
require_once __DIR__ . '/../api/invoice_service.php';

$options = getopt('', ['database:', 'apply', 'approved-plan:', 'confirm-production:']);
$database = $options['database'] ?? $dbname;
if (!is_string($database) || !preg_match('/^[A-Za-z0-9_]+$/D', $database)) {
    fwrite(STDERR, "Nama database tidak valid.\n");
    exit(2);
}
if ($database !== $dbname) {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$database;charset=utf8mb4",
        $user,
        $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
}

$apply = array_key_exists('apply', $options);
$selectedDatabase = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($apply && $selectedDatabase === 'kosans' && ($options['confirm-production'] ?? '') !== 'kosans') {
    fwrite(STDERR, "Apply ke database kosans memerlukan --confirm-production=kosans.\n");
    exit(2);
}

$autoload = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "Dependency parser PDF belum tersedia; jalankan composer install.\n");
    exit(2);
}
require_once $autoload;

function backfill_table_exists(PDO $pdo, $table)
{
    $query = $pdo->prepare("
        SELECT 1
        FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_name = ?
        LIMIT 1
    ");
    $query->execute([$table]);
    return $query->fetchColumn() !== false;
}

function backfill_normalize_text($value)
{
    return trim(preg_replace('/\s+/u', ' ', (string) $value));
}

function backfill_extract_value($text, $pattern)
{
    if (!preg_match($pattern, $text, $matches)) {
        return null;
    }

    return backfill_normalize_text($matches[1]);
}

function backfill_parse_pdf($path)
{
    $parser = new \Smalot\PdfParser\Parser();
    $document = $parser->parseFile($path);
    $text = backfill_normalize_text($document->getText());
    $fields = [
        'nomor_invoice' => backfill_extract_value($text, '/Nomor invoice:\s*([^\s]+)/u'),
        'tanggal_konfirmasi_pdf' => backfill_extract_value($text, '/Tanggal konfirmasi\s*(\d{2}\/\d{2}\/\d{4}\s+\d{2}:\d{2})/u'),
        'nama_penghuni' => backfill_extract_value($text, '/Nama penghuni\s*(.*?)\s*Nomor kamar/u'),
        'nomor_kamar' => backfill_extract_value($text, '/Nomor kamar\s*(.*?)\s*ID pembayaran/u'),
        'id_pembayaran' => backfill_extract_value($text, '/ID pembayaran\s*([^\s]+)/u'),
        'periode_pembayaran' => backfill_extract_value($text, '/Periode sewa\s*(.*?)\s*Metode pembayaran/u'),
        'metode_pembayaran' => backfill_extract_value($text, '/Metode pembayaran\s*(QRIS|Offline)/u'),
        'nama_admin_pengonfirmasi_pdf' => backfill_extract_value($text, '/Dikonfirmasi oleh\s*(.*?)\s*Total pembayaran diterima/u'),
        'nominal_pdf' => backfill_extract_value($text, '/Total pembayaran diterima\s*Rp\s*([\d.]+)/u')
    ];
    $fields['nominal'] = $fields['nominal_pdf'] === null
        ? null
        : (int) str_replace('.', '', $fields['nominal_pdf']);
    $fields['tanggal_konfirmasi'] = null;
    if ($fields['tanggal_konfirmasi_pdf'] !== null) {
        $date = DateTimeImmutable::createFromFormat('!d/m/Y H:i', $fields['tanggal_konfirmasi_pdf']);
        $errors = DateTimeImmutable::getLastErrors();
        if (
            $date &&
            (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) &&
            $date->format('d/m/Y H:i') === $fields['tanggal_konfirmasi_pdf']
        ) {
            $fields['tanggal_konfirmasi'] = $date->format('Y-m-d H:i:s');
        }
    }

    return ['fields' => $fields, 'details' => $document->getDetails()];
}

function backfill_same($left, $right)
{
    if ($left === null || $right === null) {
        return $left === $right;
    }
    return backfill_normalize_text($left) === backfill_normalize_text($right);
}

function backfill_build_row(array $row)
{
    $path = invoice_private_file($row['file_pdf']);
    if ($path === false || !invoice_pdf_file_is_valid($path, null, dirname($path))) {
        return [
            'id_invoice' => $row['id_invoice'],
            'eligible' => false,
            'error' => 'PDF lama tidak tersedia atau tidak valid.',
            'file_pdf' => $row['file_pdf']
        ];
    }

    try {
        $parsed = backfill_parse_pdf($path);
    } catch (Throwable $exception) {
        return [
            'id_invoice' => $row['id_invoice'],
            'eligible' => false,
            'error' => 'PDF tidak dapat diparse: ' . get_class($exception),
            'file_pdf' => $row['file_pdf']
        ];
    }

    $pdf = $parsed['fields'];
    $comparisons = [
        'nomor_invoice' => backfill_same($pdf['nomor_invoice'], $row['nomor_invoice']),
        'id_pembayaran' => backfill_same($pdf['id_pembayaran'], $row['id_pembayaran']),
        'nama_penghuni' => backfill_same($pdf['nama_penghuni'], $row['nama_penghuni_db']),
        'nomor_kamar' => backfill_same($pdf['nomor_kamar'], $row['nomor_kamar_db']),
        'periode_pembayaran' => backfill_same($pdf['periode_pembayaran'], $row['periode']),
        'nominal' => $pdf['nominal'] !== null && (int) $row['nominal'] === $pdf['nominal'],
        'metode_pembayaran' => backfill_same($pdf['metode_pembayaran'], $row['metode_pembayaran']),
        'tanggal_konfirmasi' => $pdf['tanggal_konfirmasi'] !== null && $row['tanggal_konfirmasi'] !== null
            && substr($pdf['tanggal_konfirmasi'], 0, 16) === substr($row['tanggal_konfirmasi'], 0, 16),
        'nama_admin_pengonfirmasi' => backfill_same($pdf['nama_admin_pengonfirmasi_pdf'], $row['nama_admin_db'])
    ];

    $criticalIdentityMatches =
        ($pdf['nomor_invoice'] === null || $comparisons['nomor_invoice']) &&
        ($pdf['id_pembayaran'] === null || $comparisons['id_pembayaran']);
    $missingPrintedFields = [];
    foreach ([
        'nomor_invoice',
        'id_pembayaran',
        'nama_penghuni',
        'nomor_kamar',
        'periode_pembayaran',
        'nominal',
        'metode_pembayaran',
        'tanggal_konfirmasi',
        'nama_admin_pengonfirmasi_pdf'
    ] as $field) {
        if ($pdf[$field] === null || $pdf[$field] === '') {
            $missingPrintedFields[] = $field;
        }
    }

    $confirmationValue = $comparisons['tanggal_konfirmasi']
        ? $row['tanggal_konfirmasi']
        : $pdf['tanggal_konfirmasi'];
    $adminFromPdf = $pdf['nama_admin_pengonfirmasi_pdf'];
    if ($adminFromPdf === "Admin KOSAN'S") {
        $adminFromPdf = null;
    }
    $fieldValues = [
        'nomor_invoice' => $pdf['nomor_invoice'] ?? $row['nomor_invoice'],
        'id_pembayaran' => $pdf['id_pembayaran'] ?? $row['id_pembayaran'],
        'nama_penghuni' => $pdf['nama_penghuni'],
        'nomor_kamar' => $pdf['nomor_kamar'],
        'periode_pembayaran' => $pdf['periode_pembayaran'],
        'nominal' => $pdf['nominal'],
        'metode_pembayaran' => $pdf['metode_pembayaran'],
        'tanggal_bayar' => $row['tanggal_bayar'],
        'tanggal_konfirmasi' => $confirmationValue,
        'nama_admin_pengonfirmasi' => $adminFromPdf,
        'waktu_penerbitan_pertama' => null,
        'versi_template_pdf' => 'legacy-unverified'
    ];
    $fieldSources = [];
    foreach ([
        'nama_penghuni',
        'nomor_kamar',
        'periode_pembayaran',
        'nominal',
        'metode_pembayaran',
        'tanggal_konfirmasi'
    ] as $field) {
        $fieldSources[$field] = [
            'source' => 'legacy_pdf',
            'verified' => $fieldValues[$field] !== null && $fieldValues[$field] !== '',
            'matches_current_database' => $comparisons[$field]
        ];
    }
    foreach (['nomor_invoice', 'id_pembayaran'] as $identityField) {
        $fieldSources[$identityField] = [
            'source' => $pdf[$identityField] === null ? 'invoice_record' : 'legacy_pdf',
            'verified' => true,
            'matches_current_database' => $pdf[$identityField] === null ? null : $comparisons[$identityField]
        ];
    }
    $fieldSources['tanggal_bayar'] = [
        'source' => 'payment_record',
        'verified' => $row['tanggal_bayar'] !== null,
        'matches_current_database' => true
    ];
    $fieldSources['nama_admin_pengonfirmasi'] = [
        'source' => 'legacy_pdf',
        'verified' => $adminFromPdf !== null,
        'matches_current_database' => $comparisons['nama_admin_pengonfirmasi']
    ];
    $fieldSources['waktu_penerbitan_pertama'] = [
        'source' => 'unknown_legacy_history',
        'verified' => false,
        'matches_current_database' => null
    ];
    $fieldSources['versi_template_pdf'] = [
        'source' => 'unknown_legacy_template',
        'verified' => false,
        'matches_current_database' => null
    ];

    $eligible = $criticalIdentityMatches;
    $comparisonDifferences = [];
    $databaseValues = [
        'nomor_invoice' => $row['nomor_invoice'],
        'id_pembayaran' => $row['id_pembayaran'],
        'nama_penghuni' => $row['nama_penghuni_db'],
        'nomor_kamar' => $row['nomor_kamar_db'],
        'periode_pembayaran' => $row['periode'],
        'nominal' => $row['nominal'],
        'metode_pembayaran' => $row['metode_pembayaran'],
        'tanggal_konfirmasi' => $row['tanggal_konfirmasi'],
        'nama_admin_pengonfirmasi' => $row['nama_admin_db']
    ];
    foreach ($comparisons as $field => $matches) {
        if (!$matches) {
            $comparisonDifferences[$field] = [
                'pdf' => $fieldValues[$field] ?? null,
                'database' => $databaseValues[$field]
            ];
        }
    }

    return [
        'id_invoice' => $row['id_invoice'],
        'id_pembayaran' => $row['id_pembayaran'],
        'file_pdf' => $row['file_pdf'],
        'pdf_sha256' => hash_file('sha256', $path),
        'eligible' => $eligible,
        'snapshot_exists' => (bool) $row['snapshot_exists'],
        'field_values' => $fieldValues,
        'field_sources' => $fieldSources,
        'comparisons' => $comparisons,
        'differences' => $comparisonDifferences,
        'missing_printed_fields' => $missingPrintedFields,
        'status_verifikasi' => 'Tidak lengkap',
        'pdf_created_at_observed' => $parsed['details']['CreationDate'] ?? null,
        'invoice_publication_time_current' => $row['diterbitkan_pada']
    ];
}

$snapshotTableExists = backfill_table_exists($pdo, 'invoice_snapshot');
$versionTableExists = backfill_table_exists($pdo, 'invoice_pdf_version');
$correctionTableExists = backfill_table_exists($pdo, 'invoice_snapshot_correction');
$query = $pdo->query("
    SELECT
        i.id_invoice,
        i.id_pembayaran,
        i.nomor_invoice,
        i.file_pdf,
        i.diterbitkan_pada,
        p.periode,
        p.nominal,
        p.metode_pembayaran,
        p.tanggal_bayar,
        p.tanggal_konfirmasi,
        c.nama AS nama_penghuni_db,
        k.no_kamar AS nomor_kamar_db,
        a.nama AS nama_admin_db,
        " . ($snapshotTableExists
            ? "EXISTS (SELECT 1 FROM invoice_snapshot s WHERE s.id_invoice = i.id_invoice) AS snapshot_exists"
            : "0 AS snapshot_exists") . "
    FROM invoice i
    JOIN pembayaran p ON p.id_pembayaran = i.id_pembayaran
    JOIN detail_sewa ds ON ds.id_sewa = p.id_sewa
    JOIN customer c ON c.id_customer = ds.id_customer
    JOIN kamar k ON k.id_kamar = ds.id_kamar
    LEFT JOIN admin a ON a.id_admin = p.id_admin_konfirmasi
    WHERE i.status_penerbitan = 'Berhasil'
    ORDER BY i.id_invoice
");
$rows = [];
foreach ($query->fetchAll() as $row) {
    $rows[] = backfill_build_row($row);
}
$planJson = json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($planJson === false) {
    fwrite(STDERR, "Rencana backfill tidak dapat diserialisasi.\n");
    exit(2);
}
$planHash = hash('sha256', $planJson);

echo $apply ? "MODE: APPLY\n" : "MODE: DRY-RUN (tidak ada perubahan database)\n";
echo "Database: " . $selectedDatabase . "\n";
echo "Migration tersedia: invoice_snapshot=" . ($snapshotTableExists ? 'ya' : 'tidak')
    . ", invoice_pdf_version=" . ($versionTableExists ? 'ya' : 'tidak')
    . ", invoice_snapshot_correction=" . ($correctionTableExists ? 'ya' : 'tidak') . "\n";
echo "Rencana SHA-256: " . $planHash . "\n";

foreach ($rows as $item) {
    echo "\nInvoice " . $item['id_invoice'] . "\n";
    if (isset($item['error'])) {
        echo "  Tidak dapat diproses: " . $item['error'] . "\n";
        continue;
    }
    echo "  Status rencana: " . ($item['snapshot_exists'] ? 'snapshot sudah ada; lewati' : ($item['eligible'] ? 'siap sebagai snapshot Tidak lengkap' : 'tahan untuk pemeriksaan admin')) . "\n";
    foreach ($item['field_values'] as $field => $value) {
        $source = $item['field_sources'][$field]['source'];
        $verified = $item['field_sources'][$field]['verified'] ? 'terverifikasi' : 'belum terverifikasi';
        echo "  $field: " . ($value === null ? '[tidak diketahui]' : json_encode($value, JSON_UNESCAPED_UNICODE)) . " (sumber: $source; $verified)\n";
    }
    if ($item['differences']) {
        echo "  Perbedaan dengan database saat ini:\n";
        foreach ($item['differences'] as $field => $difference) {
            echo "    $field: PDF=" . json_encode($difference['pdf'], JSON_UNESCAPED_UNICODE)
                . "; DB=" . json_encode($difference['database'], JSON_UNESCAPED_UNICODE) . "\n";
        }
    }
    if ($item['missing_printed_fields']) {
        echo "  Field PDF tidak terbaca: " . implode(', ', $item['missing_printed_fields']) . "\n";
    }
    echo "  Metadata waktu PDF (versi saat ini, bukan bukti waktu penerbitan pertama): "
        . ($item['pdf_created_at_observed'] ?? '[tidak tersedia]') . "\n";
    echo "  Waktu penerbitan di tabel invoice saat ini (dapat berubah saat retry): "
        . ($item['invoice_publication_time_current'] ?? '[NULL]') . "\n";
}

$failedQuery = $pdo->query("
    SELECT i.id_invoice, i.id_pembayaran, i.nomor_invoice, p.status,
           p.metode_pembayaran, p.tanggal_bayar, p.tanggal_konfirmasi, p.id_admin_konfirmasi
    FROM invoice i
    JOIN pembayaran p ON p.id_pembayaran = i.id_pembayaran
    WHERE i.status_penerbitan = 'Gagal'
    ORDER BY i.id_invoice
");
echo "\nInvoice Gagal (tidak masuk backfill):\n";
foreach ($failedQuery->fetchAll() as $failed) {
    echo "  " . $failed['id_invoice']
        . " pembayaran=" . $failed['id_pembayaran']
        . " status_pembayaran=" . $failed['status']
        . " metode=" . ($failed['metode_pembayaran'] ?? '[NULL]')
        . " tanggal_bayar=" . ($failed['tanggal_bayar'] ?? '[NULL]')
        . " tanggal_konfirmasi=" . ($failed['tanggal_konfirmasi'] ?? '[NULL]')
        . " id_admin_konfirmasi=" . ($failed['id_admin_konfirmasi'] ?? '[NULL]') . "\n";
}

if (!$apply) {
    exit(0);
}
if (!$snapshotTableExists || !$versionTableExists || !$correctionTableExists) {
    fwrite(STDERR, "Apply ditolak: seluruh migration snapshot, koreksi, dan versi PDF harus sudah tersedia.\n");
    exit(2);
}
if (!isset($options['approved-plan']) || !hash_equals($planHash, (string) $options['approved-plan'])) {
    fwrite(STDERR, "Apply ditolak: --approved-plan harus cocok dengan SHA-256 dry-run yang telah ditinjau.\n");
    exit(2);
}
foreach ($rows as $item) {
    if (isset($item['error']) || !$item['eligible']) {
        fwrite(STDERR, "Apply ditolak: ada invoice yang tidak lolos validasi PDF atau identitas.\n");
        exit(2);
    }
}

try {
    $pdo->beginTransaction();
    $insertSnapshot = $pdo->prepare("
        INSERT INTO invoice_snapshot (
            id_invoice, nomor_invoice, id_pembayaran, nama_penghuni, nomor_kamar,
            periode_pembayaran, nominal, metode_pembayaran, tanggal_bayar,
            tanggal_konfirmasi, nama_admin_pengonfirmasi, waktu_penerbitan_pertama,
            versi_template_pdf, status_verifikasi, sumber_data_snapshot, sumber_data_per_field
        )
        SELECT ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
        FROM DUAL
        WHERE NOT EXISTS (SELECT 1 FROM invoice_snapshot WHERE id_invoice = ?)
    ");
    $insertVersion = $pdo->prepare("
        INSERT INTO invoice_pdf_version (
            id_invoice, file_pdf, sha256, versi_template_pdf, sumber_versi,
            dibuat_pada, id_admin
        )
        SELECT ?, ?, ?, ?, 'backfill', NULL, NULL
        FROM DUAL
        WHERE NOT EXISTS (SELECT 1 FROM invoice_pdf_version WHERE file_pdf = ?)
    ");
    foreach ($rows as $item) {
        if ($item['snapshot_exists']) {
            continue;
        }
        $values = $item['field_values'];
        $sources = json_encode($item['field_sources'], JSON_UNESCAPED_UNICODE);
        $insertSnapshot->execute([
            $item['id_invoice'],
            $values['nomor_invoice'],
            $values['id_pembayaran'],
            $values['nama_penghuni'],
            $values['nomor_kamar'],
            $values['periode_pembayaran'],
            $values['nominal'],
            $values['metode_pembayaran'],
            $values['tanggal_bayar'],
            $values['tanggal_konfirmasi'],
            $values['nama_admin_pengonfirmasi'],
            $values['waktu_penerbitan_pertama'],
            $values['versi_template_pdf'],
            $item['status_verifikasi'],
            'backfill_pdf',
            $sources,
            $item['id_invoice']
        ]);
        if ($insertSnapshot->rowCount() !== 1) {
            throw new RuntimeException('Snapshot tidak berhasil dimasukkan untuk invoice ' . $item['id_invoice']);
        }
        $insertVersion->execute([
            $item['id_invoice'],
            $item['file_pdf'],
            $item['pdf_sha256'],
            $values['versi_template_pdf'],
            $item['file_pdf']
        ]);
        if ($insertVersion->rowCount() !== 1) {
            throw new RuntimeException('Riwayat PDF tidak berhasil dicatat untuk invoice ' . $item['id_invoice']);
        }
    }
    $pdo->commit();
    echo "\nApply selesai; snapshot historis dimasukkan tanpa mengubah invoice atau pembayaran.\n";
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Apply gagal dan transaksi dibatalkan: " . get_class($exception) . "\n");
    exit(1);
}
