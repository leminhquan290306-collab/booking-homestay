<?php
$checkKey = 'BH-2026-Q7mP9xT4vN8kL2wR6sD5hJ3cF';

if (
    !isset($_GET['key']) ||
    !hash_equals($checkKey, $_GET['key'])
) {
    http_response_code(403);
    exit('Access denied');
}

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/inc/config.php';

try {
    $sql = "
        SELECT COLUMN_NAME
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'homestays'
          AND COLUMN_NAME IN ('image_data', 'image_mime')
        ORDER BY COLUMN_NAME
    ";

    $stmt = $conn->query($sql);
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);

    echo "KET QUA KIEM TRA HOMESTAYS\n";

    foreach (['image_data', 'image_mime'] as $column) {
        echo $column . ': ' .
            (in_array($column, $columns, true)
                ? 'DA TON TAI'
                : 'CHUA TON TAI') . "\n";
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Khong the kiem tra database.';
    error_log($e->getMessage());
}

