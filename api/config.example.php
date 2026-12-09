
<?php
header("Content-Type: application/json; charset=UTF-8");

// Environment variables override these local-development defaults.
$host = getenv('KOSANS_DB_HOST');
$dbname = getenv('KOSANS_DB_NAME');
$user = getenv('KOSANS_DB_USER');
$pass = getenv('KOSANS_DB_PASSWORD');
$host = $host === false || $host === '' ? 'localhost' : $host;
$dbname = $dbname === false || $dbname === '' ? 'kosans' : $dbname;
$user = $user === false || $user === '' ? 'root' : $user;
$pass = $pass === false ? '' : $pass;

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $reference = bin2hex(random_bytes(8));
    error_log(sprintf(
        'KOSANS example database connection failed ref=%s type=%s message=%s',
        $reference,
        get_class($e),
        $e->getMessage()
    ));
    http_response_code(500);
    echo json_encode([
        "error" => "Koneksi database gagal.",
        "reference" => $reference
    ]);
    exit;
}
