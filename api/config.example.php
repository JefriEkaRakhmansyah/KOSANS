
<?php
header("Content-Type: application/json; charset=UTF-8");

// Konfigurasi database lokal
$host   = "localhost";
$dbname = "kosans";
$user   = "root";
$pass   = ""; // Isi sesuai password database masing-masing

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
