<?php
require_once __DIR__ . '/admin_support.php';

class KosansExpenseException extends RuntimeException
{
    public $httpStatus;

    public function __construct($httpStatus, $message)
    {
        parent::__construct($message);
        $this->httpStatus = $httpStatus;
    }
}

function expense_log_exception(Throwable $exception, $action)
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
        'KOSANS expense error ref=%s action=%s type=%s sqlstate=%s driver_code=%s',
        $reference,
        preg_replace('/[^A-Za-z0-9_-]/', '', (string) $action),
        get_class($exception),
        $sqlState,
        $driverCode
    ));

    return $reference;
}

function expense_required_text($value, $field, $maxLength)
{
    if (!is_string($value)) {
        throw new KosansExpenseException(400, $field . ' wajib diisi.');
    }
    $value = trim($value);
    if ($value === '' || strlen($value) > $maxLength) {
        throw new KosansExpenseException(400, $field . ' wajib diisi dan maksimal ' . $maxLength . ' karakter.');
    }
    return $value;
}

function expense_optional_text($value, $field, $maxLength)
{
    if ($value === null || $value === '') {
        return null;
    }
    if (!is_string($value) || strlen($value) > $maxLength) {
        throw new KosansExpenseException(400, $field . ' terlalu panjang atau tidak valid.');
    }
    $value = trim($value);
    return $value === '' ? null : $value;
}

function expense_valid_date($value)
{
    if (!is_string($value)) {
        throw new KosansExpenseException(400, 'Tanggal transaksi wajib diisi.');
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    if (
        !$date ||
        ($errors && ($errors['warning_count'] || $errors['error_count'])) ||
        $date->format('Y-m-d') !== $value
    ) {
        throw new KosansExpenseException(400, 'Tanggal transaksi harus tanggal valid dengan format YYYY-MM-DD.');
    }
    return $value;
}

function expense_valid_id($value, $field)
{
    if (
        (!is_string($value) && !is_int($value)) ||
        !preg_match('/^[1-9][0-9]{0,18}$/D', (string) $value)
    ) {
        throw new KosansExpenseException(400, $field . ' tidak valid.');
    }
    return (string) $value;
}

function expense_normalize_input(PDO $pdo, array $input)
{
    $allowed = [
        'date',
        'category',
        'title',
        'description',
        'amount',
        'method',
        'room',
        'note'
    ];
    if (array_diff(array_keys($input), $allowed)) {
        throw new KosansExpenseException(400, 'Permintaan memuat field yang tidak diizinkan.');
    }

    $date = expense_valid_date($input['date'] ?? null);
    $category = expense_valid_id($input['category'] ?? null, 'Kategori');
    $categoryQuery = $pdo->prepare("
        SELECT aktif
        FROM pengeluaran_kategori
        WHERE id_kategori = ?
        LIMIT 1
    ");
    $categoryQuery->execute([$category]);
    if ((int) $categoryQuery->fetchColumn() !== 1) {
        throw new KosansExpenseException(400, 'Kategori pengeluaran tidak tersedia.');
    }

    $title = expense_required_text($input['title'] ?? null, 'Judul pengeluaran', 150);
    $description = expense_optional_text($input['description'] ?? null, 'Deskripsi', 5000);
    $amountValue = $input['amount'] ?? null;
    if ((!is_string($amountValue) && !is_int($amountValue)) || !preg_match('/^[0-9]{1,15}$/D', (string) $amountValue)) {
        throw new KosansExpenseException(400, 'Nominal harus berupa Rupiah bilangan bulat yang lebih besar dari nol.');
    }
    $amount = (int) $amountValue;
    if ($amount < 1 || (string) $amount !== ltrim((string) $amountValue, '0')) {
        throw new KosansExpenseException(400, 'Nominal harus lebih besar dari nol dan maksimal 999.999.999.999.999.');
    }

    $method = $input['method'] ?? null;
    if (!is_string($method) || !in_array($method, ['Tunai', 'Transfer bank', 'QRIS', 'Lainnya'], true)) {
        throw new KosansExpenseException(400, 'Metode pembayaran tidak valid.');
    }

    $room = expense_optional_text($input['room'] ?? null, 'Lokasi/kamar', 50);
    if ($room !== null) {
        $roomQuery = $pdo->prepare('SELECT 1 FROM kamar WHERE id_kamar = ? LIMIT 1');
        $roomQuery->execute([$room]);
        if (!$roomQuery->fetchColumn()) {
            throw new KosansExpenseException(400, 'Kamar yang dipilih tidak ditemukan.');
        }
    }

    return [
        'tanggal_transaksi' => $date,
        'id_kategori' => $category,
        'judul' => $title,
        'deskripsi' => $description,
        'nominal' => (string) $amountValue,
        'metode_pembayaran' => $method,
        'id_kamar' => $room,
        'catatan' => expense_optional_text($input['note'] ?? null, 'Catatan tambahan', 1000)
    ];
}

function expense_safe_original_name($name)
{
    $name = is_string($name) ? basename(str_replace('\\', '/', $name)) : '';
    $name = preg_replace('/[\x00-\x1F\x7F]/', '', $name);
    $name = trim(substr($name, 0, 255));
    return $name === '' ? 'Bukti transaksi' : $name;
}

function expense_cleanup_uploaded_file(array $storedUpload)
{
    $path = $storedUpload['private_path'] ?? null;
    $directory = admin_private_upload_directory(false);
    if (
        is_string($path) &&
        $directory !== null &&
        is_file($path) &&
        admin_path_is_within($path, $directory) &&
        !@unlink($path)
    ) {
        error_log('KOSANS could not remove a new expense upload after a database error.');
    }
}

function expense_insert_evidence(PDO $pdo, $expenseId, $adminId, array $storedUpload, array $upload)
{
    $pdo->prepare("
        UPDATE pengeluaran_bukti
        SET bukti_aktif = NULL
        WHERE id_pengeluaran = ? AND bukti_aktif = 1
    ")->execute([$expenseId]);

    $insert = $pdo->prepare("
        INSERT INTO pengeluaran_bukti (
            id_pengeluaran, file_path, nama_asli, mime_type, bukti_aktif, diunggah_oleh
        ) VALUES (?, ?, ?, ?, 1, ?)
    ");
    $insert->execute([
        $expenseId,
        $storedUpload['database_path'],
        expense_safe_original_name($upload['original_name'] ?? ''),
        $upload['mime'],
        $adminId
    ]);
}

function expense_audit_snapshot(PDO $pdo, $expenseId)
{
    $query = $pdo->prepare("
        SELECT
            e.tanggal_transaksi,
            e.id_kategori,
            c.nama AS kategori,
            e.judul,
            e.deskripsi,
            e.nominal,
            e.metode_pembayaran,
            e.id_kamar,
            k.no_kamar AS nomor_kamar,
            e.catatan,
            e.status,
            e.alasan_pembatalan,
            e.id_admin_pencatat,
            e.diperbarui_oleh,
            e.dibatalkan_oleh,
            e.dibatalkan_pada,
            b.id_bukti AS bukti_aktif
        FROM pengeluaran e
        JOIN pengeluaran_kategori c ON c.id_kategori = e.id_kategori
        LEFT JOIN kamar k ON k.id_kamar = e.id_kamar
        LEFT JOIN pengeluaran_bukti b
            ON b.id_pengeluaran = e.id_pengeluaran
           AND b.bukti_aktif = 1
        WHERE e.id_pengeluaran = ?
    ");
    $query->execute([$expenseId]);
    $snapshot = $query->fetch(PDO::FETCH_ASSOC);
    if (!$snapshot) {
        throw new KosansExpenseException(404, 'Pengeluaran tidak ditemukan.');
    }
    return $snapshot;
}

function expense_append_audit(PDO $pdo, $expenseId, $action, array $before, array $after, $adminId)
{
    $beforeJson = json_encode($before, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    $afterJson = json_encode($after, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if (!is_string($beforeJson) || !is_string($afterJson)) {
        throw new RuntimeException('Riwayat pengeluaran tidak dapat diserialisasi.');
    }
    $insert = $pdo->prepare("
        INSERT INTO pengeluaran_audit (
            id_pengeluaran, aksi, data_sebelum, data_sesudah, id_admin
        ) VALUES (?, ?, ?, ?, ?)
    ");
    $insert->execute([$expenseId, $action, $beforeJson, $afterJson, $adminId]);
}

function expense_create(PDO $pdo, $adminId, array $input, $upload = null)
{
    $values = expense_normalize_input($pdo, $input);
    $storedUpload = $upload === null ? null : admin_store_upload($upload);
    try {
        $pdo->beginTransaction();
        $insert = $pdo->prepare("
            INSERT INTO pengeluaran (
                tanggal_transaksi, id_kategori, judul, deskripsi, nominal,
                metode_pembayaran, id_kamar, catatan, id_admin_pencatat
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insert->execute([
            $values['tanggal_transaksi'],
            $values['id_kategori'],
            $values['judul'],
            $values['deskripsi'],
            $values['nominal'],
            $values['metode_pembayaran'],
            $values['id_kamar'],
            $values['catatan'],
            $adminId
        ]);
        $expenseId = (string) $pdo->lastInsertId();
        if ($storedUpload !== null) {
            expense_insert_evidence($pdo, $expenseId, $adminId, $storedUpload, $upload);
        }
        $after = expense_audit_snapshot($pdo, $expenseId);
        expense_append_audit($pdo, $expenseId, 'Dibuat', [], $after, $adminId);
        $pdo->commit();
        return ['id' => $expenseId];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($storedUpload !== null) {
            expense_cleanup_uploaded_file($storedUpload);
        }
        throw $exception;
    }
}

function expense_update(PDO $pdo, $adminId, $expenseId, array $input, $upload = null)
{
    $expenseId = expense_valid_id($expenseId, 'ID pengeluaran');
    $values = expense_normalize_input($pdo, $input);
    $storedUpload = $upload === null ? null : admin_store_upload($upload);
    try {
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT status FROM pengeluaran WHERE id_pengeluaran = ? FOR UPDATE');
        $lock->execute([$expenseId]);
        $status = $lock->fetchColumn();
        if ($status === false) {
            throw new KosansExpenseException(404, 'Pengeluaran tidak ditemukan.');
        }
        if ($status !== 'Aktif') {
            throw new KosansExpenseException(409, 'Pengeluaran yang sudah dibatalkan tidak dapat diedit.');
        }
        $before = expense_audit_snapshot($pdo, $expenseId);
        $update = $pdo->prepare("
            UPDATE pengeluaran
            SET tanggal_transaksi = ?, id_kategori = ?, judul = ?, deskripsi = ?,
                nominal = ?, metode_pembayaran = ?, id_kamar = ?, catatan = ?,
                diperbarui_oleh = ?
            WHERE id_pengeluaran = ?
        ");
        $update->execute([
            $values['tanggal_transaksi'],
            $values['id_kategori'],
            $values['judul'],
            $values['deskripsi'],
            $values['nominal'],
            $values['metode_pembayaran'],
            $values['id_kamar'],
            $values['catatan'],
            $adminId,
            $expenseId
        ]);
        if ($storedUpload !== null) {
            expense_insert_evidence($pdo, $expenseId, $adminId, $storedUpload, $upload);
        }
        $after = expense_audit_snapshot($pdo, $expenseId);
        expense_append_audit($pdo, $expenseId, 'Diubah', $before, $after, $adminId);
        $pdo->commit();
        return ['id' => $expenseId];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($storedUpload !== null) {
            expense_cleanup_uploaded_file($storedUpload);
        }
        throw $exception;
    }
}

function expense_cancel(PDO $pdo, $adminId, $expenseId, $reason)
{
    $expenseId = expense_valid_id($expenseId, 'ID pengeluaran');
    $reason = expense_required_text($reason, 'Alasan pembatalan', 1000);
    try {
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT status FROM pengeluaran WHERE id_pengeluaran = ? FOR UPDATE');
        $lock->execute([$expenseId]);
        $status = $lock->fetchColumn();
        if ($status === false) {
            throw new KosansExpenseException(404, 'Pengeluaran tidak ditemukan.');
        }
        if ($status !== 'Aktif') {
            throw new KosansExpenseException(409, 'Pengeluaran ini sudah dibatalkan.');
        }
        $before = expense_audit_snapshot($pdo, $expenseId);
        $update = $pdo->prepare("
            UPDATE pengeluaran
            SET status = 'Dibatalkan',
                alasan_pembatalan = ?,
                dibatalkan_oleh = ?,
                dibatalkan_pada = NOW(),
                diperbarui_oleh = ?
            WHERE id_pengeluaran = ?
        ");
        $update->execute([$reason, $adminId, $adminId, $expenseId]);
        $after = expense_audit_snapshot($pdo, $expenseId);
        expense_append_audit($pdo, $expenseId, 'Dibatalkan', $before, $after, $adminId);
        $pdo->commit();
        return ['id' => $expenseId];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function expense_list_filters(array $input)
{
    $query = $input['q'] ?? '';
    if (!is_string($query) || strlen($query) > 100) {
        throw new KosansExpenseException(400, 'Kata pencarian maksimal 100 karakter.');
    }
    $category = $input['category'] ?? '';
    if ($category !== '') {
        $category = expense_valid_id($category, 'Kategori');
    }
    $from = ($input['from'] ?? '') === '' ? null : expense_valid_date($input['from']);
    $to = ($input['to'] ?? '') === '' ? null : expense_valid_date($input['to']);
    if ($from !== null && $to !== null && $from > $to) {
        throw new KosansExpenseException(400, 'Tanggal awal tidak boleh melewati tanggal akhir.');
    }
    $status = $input['status'] ?? 'Aktif';
    if (!is_string($status) || !in_array($status, ['Aktif', 'Dibatalkan', 'Semua'], true)) {
        throw new KosansExpenseException(400, 'Filter status tidak valid.');
    }
    $page = filter_var($input['page'] ?? '1', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 100000]
    ]);
    if ($page === false) {
        throw new KosansExpenseException(400, 'Nomor halaman tidak valid.');
    }
    return [
        'q' => trim($query),
        'category' => $category,
        'from' => $from,
        'to' => $to,
        'status' => $status,
        'page' => $page
    ];
}

function expense_where(array $filters, $forceActive = false)
{
    $conditions = [];
    $params = [];
    if ($forceActive || $filters['status'] !== 'Semua') {
        $conditions[] = 'e.status = ?';
        $params[] = $forceActive ? 'Aktif' : $filters['status'];
    }
    if ($filters['category'] !== '') {
        $conditions[] = 'e.id_kategori = ?';
        $params[] = $filters['category'];
    }
    if ($filters['from'] !== null) {
        $conditions[] = 'e.tanggal_transaksi >= ?';
        $params[] = $filters['from'];
    }
    if ($filters['to'] !== null) {
        $conditions[] = 'e.tanggal_transaksi <= ?';
        $params[] = $filters['to'];
    }
    if ($filters['q'] !== '') {
        $like = '%' . $filters['q'] . '%';
        $conditions[] = '(e.judul LIKE ? OR e.deskripsi LIKE ? OR c.nama LIKE ? OR k.no_kamar LIKE ? OR CAST(e.id_pengeluaran AS CHAR) = ?)';
        array_push($params, $like, $like, $like, $like, $filters['q']);
    }
    return [
        'sql' => $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '',
        'params' => $params
    ];
}

function expense_init_data(PDO $pdo, array $query)
{
    $filters = expense_list_filters($query);
    $categories = $pdo->query("
        SELECT id_kategori, nama
        FROM pengeluaran_kategori
        WHERE aktif = 1
        ORDER BY nama
    ")->fetchAll(PDO::FETCH_ASSOC);
    $rooms = $pdo->query("
        SELECT id_kamar, no_kamar, status
        FROM kamar
        ORDER BY no_kamar
    ")->fetchAll(PDO::FETCH_ASSOC);
    $where = expense_where($filters);
    $count = $pdo->prepare("
        SELECT COUNT(*)
        FROM pengeluaran e
        JOIN pengeluaran_kategori c ON c.id_kategori = e.id_kategori
        LEFT JOIN kamar k ON k.id_kamar = e.id_kamar
        $where[sql]
    ");
    $count->execute($where['params']);
    $totalRows = (int) $count->fetchColumn();
    $pageSize = 50;
    $offset = ($filters['page'] - 1) * $pageSize;
    $itemsQuery = $pdo->prepare("
        SELECT
            e.id_pengeluaran,
            e.tanggal_transaksi,
            c.nama AS kategori,
            e.judul,
            e.nominal,
            e.metode_pembayaran,
            k.no_kamar AS lokasi,
            e.status,
            e.dibuat_pada,
            a.nama AS admin_pencatat,
            b.id_bukti AS bukti_id,
            b.nama_asli AS bukti_nama
        FROM pengeluaran e
        JOIN pengeluaran_kategori c ON c.id_kategori = e.id_kategori
        LEFT JOIN kamar k ON k.id_kamar = e.id_kamar
        JOIN admin a ON a.id_admin = e.id_admin_pencatat
        LEFT JOIN pengeluaran_bukti b
            ON b.id_pengeluaran = e.id_pengeluaran
           AND b.bukti_aktif = 1
        $where[sql]
        ORDER BY e.tanggal_transaksi DESC, e.id_pengeluaran DESC
        LIMIT $pageSize OFFSET $offset
    ");
    $itemsQuery->execute($where['params']);

    $summaryFilters = $filters;
    $summaryFilters['status'] = 'Aktif';
    $summaryWhere = expense_where($summaryFilters, true);
    $summaryQuery = $pdo->prepare("
        SELECT COUNT(*) AS jumlah_transaksi, COALESCE(SUM(e.nominal), 0) AS total_pengeluaran
        FROM pengeluaran e
        JOIN pengeluaran_kategori c ON c.id_kategori = e.id_kategori
        LEFT JOIN kamar k ON k.id_kamar = e.id_kamar
        $summaryWhere[sql]
    ");
    $summaryQuery->execute($summaryWhere['params']);
    $summary = $summaryQuery->fetch(PDO::FETCH_ASSOC);

    $categoryQuery = $pdo->prepare("
        SELECT c.id_kategori, c.nama AS kategori, COUNT(*) AS jumlah_transaksi,
               COALESCE(SUM(e.nominal), 0) AS total_pengeluaran
        FROM pengeluaran e
        JOIN pengeluaran_kategori c ON c.id_kategori = e.id_kategori
        LEFT JOIN kamar k ON k.id_kamar = e.id_kamar
        $summaryWhere[sql]
        GROUP BY c.id_kategori, c.nama
        ORDER BY total_pengeluaran DESC, c.nama
    ");
    $categoryQuery->execute($summaryWhere['params']);

    $recentQuery = $pdo->prepare("
        SELECT e.id_pengeluaran, e.tanggal_transaksi, e.judul, e.nominal,
               c.nama AS kategori, k.no_kamar AS lokasi
        FROM pengeluaran e
        JOIN pengeluaran_kategori c ON c.id_kategori = e.id_kategori
        LEFT JOIN kamar k ON k.id_kamar = e.id_kamar
        $summaryWhere[sql]
        ORDER BY e.tanggal_transaksi DESC, e.id_pengeluaran DESC
        LIMIT 5
    ");
    $recentQuery->execute($summaryWhere['params']);

    return [
        'categories' => $categories,
        'rooms' => $rooms,
        'items' => $itemsQuery->fetchAll(PDO::FETCH_ASSOC),
        'summary' => [
            'total_pengeluaran' => (string) $summary['total_pengeluaran'],
            'jumlah_transaksi' => (int) $summary['jumlah_transaksi'],
            'kategori' => $categoryQuery->fetchAll(PDO::FETCH_ASSOC),
            'terbaru' => $recentQuery->fetchAll(PDO::FETCH_ASSOC)
        ],
        'pagination' => [
            'page' => $filters['page'],
            'page_size' => $pageSize,
            'total_rows' => $totalRows,
            'total_pages' => max(1, (int) ceil($totalRows / $pageSize))
        ]
    ];
}

function expense_detail(PDO $pdo, $expenseId)
{
    $expenseId = expense_valid_id($expenseId, 'ID pengeluaran');
    $query = $pdo->prepare("
        SELECT
            e.id_pengeluaran,
            e.tanggal_transaksi,
            e.id_kategori,
            c.nama AS kategori,
            e.judul,
            e.deskripsi,
            e.nominal,
            e.metode_pembayaran,
            e.id_kamar,
            k.no_kamar AS lokasi,
            e.catatan,
            e.status,
            e.alasan_pembatalan,
            e.dibuat_pada,
            e.diperbarui_pada,
            a.nama AS admin_pencatat,
            editor.nama AS admin_pengubah,
            canceller.nama AS admin_pembatal
        FROM pengeluaran e
        JOIN pengeluaran_kategori c ON c.id_kategori = e.id_kategori
        LEFT JOIN kamar k ON k.id_kamar = e.id_kamar
        JOIN admin a ON a.id_admin = e.id_admin_pencatat
        LEFT JOIN admin editor ON editor.id_admin = e.diperbarui_oleh
        LEFT JOIN admin canceller ON canceller.id_admin = e.dibatalkan_oleh
        WHERE e.id_pengeluaran = ?
    ");
    $query->execute([$expenseId]);
    $expense = $query->fetch(PDO::FETCH_ASSOC);
    if (!$expense) {
        throw new KosansExpenseException(404, 'Pengeluaran tidak ditemukan.');
    }

    $evidenceQuery = $pdo->prepare("
        SELECT
            b.id_bukti,
            b.nama_asli,
            b.mime_type,
            b.bukti_aktif,
            b.diunggah_pada,
            a.nama AS diunggah_oleh
        FROM pengeluaran_bukti b
        JOIN admin a ON a.id_admin = b.diunggah_oleh
        WHERE b.id_pengeluaran = ?
        ORDER BY b.diunggah_pada DESC, b.id_bukti DESC
    ");
    $evidenceQuery->execute([$expenseId]);
    $auditQuery = $pdo->prepare("
        SELECT h.aksi, h.data_sebelum, h.data_sesudah, h.dicatat_pada, a.nama AS admin
        FROM pengeluaran_audit h
        JOIN admin a ON a.id_admin = h.id_admin
        WHERE h.id_pengeluaran = ?
        ORDER BY h.dicatat_pada DESC, h.id_audit DESC
    ");
    $auditQuery->execute([$expenseId]);
    $audit = $auditQuery->fetchAll(PDO::FETCH_ASSOC);
    foreach ($audit as &$entry) {
        $entry['data_sebelum'] = json_decode($entry['data_sebelum'], true);
        $entry['data_sesudah'] = json_decode($entry['data_sesudah'], true);
    }
    unset($entry);

    return [
        'expense' => $expense,
        'evidence' => $evidenceQuery->fetchAll(PDO::FETCH_ASSOC),
        'audit' => $audit
    ];
}

function expense_evidence(PDO $pdo, $evidenceId)
{
    $evidenceId = expense_valid_id($evidenceId, 'ID bukti');
    $query = $pdo->prepare("
        SELECT b.file_path, b.nama_asli, b.mime_type
        FROM pengeluaran_bukti b
        JOIN pengeluaran e ON e.id_pengeluaran = b.id_pengeluaran
        WHERE b.id_bukti = ?
        LIMIT 1
    ");
    $query->execute([$evidenceId]);
    $evidence = $query->fetch(PDO::FETCH_ASSOC);
    if (!$evidence) {
        throw new KosansExpenseException(404, 'Bukti transaksi tidak ditemukan.');
    }
    return $evidence;
}
