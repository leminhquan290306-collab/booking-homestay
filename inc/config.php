<?php

$databaseUrl = getenv('DATABASE_URL');

if ($databaseUrl) {
    $db = parse_url($databaseUrl);

    $host = $db['host'];
    $port = $db['port'] ?? 3306;
    $dbname = ltrim($db['path'], '/');
    $username = rawurldecode($db['user']);
    $password = rawurldecode($db['pass']);

} else {
    // Cấu hình chạy XAMPP trên máy local
    $host = 'localhost';
    $port = 3306;
    $dbname = 'booking_homestay';
    $username = 'root';
    $password = '';
}

try {
    $conn = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );

    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log($e->getMessage());
    die("Không thể kết nối cơ sở dữ liệu.");
}
