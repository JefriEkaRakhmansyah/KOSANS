<?php
function admin_json($status, array $payload)
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function admin_error($status, $message)
{
    admin_json($status, ["success" => false, "message" => $message]);
}

function admin_read_json()
{
    $contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($contentType !== 'application/json') {
        admin_error(415, "Format permintaan tidak didukung.");
    }

    $decoded = json_decode(file_get_contents('php://input'));
    if (!is_object($decoded) || json_last_error() !== JSON_ERROR_NONE) {
        admin_error(400, "Format JSON tidak valid.");
    }

    return (array) $decoded;
}

function admin_required_text($value, $field, $maxLength)
{
    if (!is_string($value)) {
        admin_error(400, "$field wajib diisi.");
    }

    $value = trim($value);
    if ($value === '' || strlen($value) > $maxLength) {
        admin_error(400, "$field wajib diisi dan maksimal $maxLength karakter.");
    }

    return $value;
}

function admin_optional_text($value, $field, $maxLength)
{
    if ($value === null) {
        return '';
    }

    if (!is_string($value) || strlen($value) > $maxLength) {
        admin_error(400, "$field tidak valid atau terlalu panjang.");
    }

    return trim($value);
}

function admin_id($value, $field = 'ID')
{
    $value = admin_required_text($value, $field, 50);
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $value)) {
        admin_error(400, "$field tidak valid.");
    }

    return $value;
}

function admin_date($value, $field)
{
    $value = admin_required_text($value, $field, 10);
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    $errors = DateTime::getLastErrors();

    if (
        !$date ||
        ($errors && ($errors['warning_count'] || $errors['error_count'])) ||
        $date->format('Y-m-d') !== $value
    ) {
        admin_error(400, "$field harus berupa tanggal valid dengan format YYYY-MM-DD.");
    }

    return $value;
}

function admin_money($value)
{
    if ((!is_string($value) && !is_int($value)) || !preg_match('/^[0-9]+$/', (string) $value)) {
        admin_error(400, "Nominal harus berupa bilangan bulat positif.");
    }

    $amount = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 2147483647]
    ]);
    if ($amount === false) {
        admin_error(400, "Nominal harus antara 1 dan 2147483647.");
    }

    return $amount;
}

function admin_path_is_within($path, $directory)
{
    $realPath = realpath($path);
    $realDirectory = realpath($directory);
    if ($realPath === false || $realDirectory === false) {
        return false;
    }

    $realPath = rtrim(str_replace('\\', '/', $realPath), '/') . '/';
    $realDirectory = rtrim(str_replace('\\', '/', $realDirectory), '/') . '/';
    return stripos($realPath, $realDirectory) === 0;
}

function admin_private_upload_directory($create = false)
{
    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $configured = getenv('KOSANS_PRIVATE_UPLOAD_DIR');
    if ($configured === false || trim($configured) === '') {
        if ($documentRoot === false) {
            throw new RuntimeException('Document root tidak tersedia untuk penyimpanan dokumen.');
        }
        $configured = dirname($documentRoot) . DIRECTORY_SEPARATOR . 'kosans-private-uploads';
    }

    if (!is_dir($configured) && $create && !@mkdir($configured, 0700, true) && !is_dir($configured)) {
        throw new RuntimeException('Direktori penyimpanan dokumen tidak dapat dibuat.');
    }

    $realDirectory = realpath($configured);
    if ($realDirectory === false) {
        return null;
    }
    if ($documentRoot !== false && admin_path_is_within($realDirectory, $documentRoot)) {
        throw new RuntimeException('Direktori dokumen harus berada di luar document root.');
    }
    if ($create && DIRECTORY_SEPARATOR !== '\\' && !@chmod($realDirectory, 0700)) {
        throw new RuntimeException('Izin direktori dokumen privat tidak dapat diatur.');
    }

    return $realDirectory;
}

function admin_validate_upload($field)
{
    if (!isset($_FILES[$field])) {
        return null;
    }
    if (
        !is_array($_FILES[$field]) ||
        !isset($_FILES[$field]['error'], $_FILES[$field]['tmp_name'], $_FILES[$field]['name']) ||
        !is_string($_FILES[$field]['tmp_name']) ||
        !is_string($_FILES[$field]['name'])
    ) {
        admin_error(400, "File $field tidak valid.");
    }

    $file = $_FILES[$field];
    if ((int) $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ((int) $file['error'] === UPLOAD_ERR_INI_SIZE || (int) $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        admin_error(413, "File $field melebihi batas ukuran.");
    }
    if (in_array((int) $file['error'], [UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION], true)) {
        throw new RuntimeException("Konfigurasi server gagal memproses upload $field.");
    }
    if ((int) $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        admin_error(400, "Upload file $field gagal.");
    }

    $size = filesize($file['tmp_name']);
    if ($size === false || $size < 1) {
        admin_error(400, "File $field kosong atau tidak dapat dibaca.");
    }
    if ($size > 5 * 1024 * 1024) {
        admin_error(413, "Ukuran file $field maksimal 5 MB.");
    }

    $extensions = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'pdf' => 'application/pdf'
    ];
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!isset($extensions[$extension])) {
        admin_error(400, "Tipe file $field harus JPG, PNG, atau PDF.");
    }

    if (!class_exists('finfo')) {
        throw new RuntimeException('Ekstensi fileinfo tidak tersedia.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if ($mime === false || $mime !== $extensions[$extension]) {
        admin_error(400, "Isi file $field tidak cocok dengan ekstensi yang diizinkan.");
    }

    return [
        'tmp_name' => $file['tmp_name'],
        'mime' => $mime,
        'extension' => $mime === 'image/jpeg' ? 'jpg' : $extension
    ];
}

function admin_store_upload(array $upload)
{
    $directory = admin_private_upload_directory(true);
    $filename = bin2hex(random_bytes(16)) . '.' . $upload['extension'];
    $destination = $directory . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($upload['tmp_name'], $destination)) {
        throw new RuntimeException('File yang lolos validasi gagal dipindahkan ke penyimpanan privat.');
    }

    if (DIRECTORY_SEPARATOR !== '\\' && !@chmod($destination, 0600)) {
        if (!unlink($destination)) {
            error_log('KOSANS could not remove a private upload after a permission-setting failure.');
        }
        throw new RuntimeException('Izin file privat tidak dapat diatur.');
    }

    return [
        'database_path' => 'uploads/' . $filename,
        'private_path' => $destination
    ];
}

function admin_log_exception(Throwable $exception, $action)
{
    $reference = bin2hex(random_bytes(8));
    error_log(sprintf(
        'KOSANS admin API error ref=%s action=%s type=%s message=%s',
        $reference,
        preg_replace('/[^A-Za-z0-9_-]/', '', (string) $action),
        get_class($exception),
        $exception->getMessage()
    ));

    return $reference;
}
