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
    $checks = [
        'homestays' => [
            'image_data',
            'image_mime'
        ],
        'room_images' => [
            'image_data',
            'image_mime',
            'image_url'
        ]
    ];

    foreach ($checks as $table => $expectedColumns) {
        $sql = "
            SELECT COLUMN_NAME, IS_NULLABLE
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
        ";

        $stmt = $conn->prepare($sql);
        $stmt->execute([$table]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo "\nKET QUA BANG $table\n";

        foreach ($expectedColumns as $column) {
            $found = null;

            foreach ($rows as $row) {
                if ($row['COLUMN_NAME'] === $column) {
                    $found = $row;
                    break;
                }
            }

            if ($found === null) {
                echo "$column: CHUA TON TAI\n";
            } elseif ($column === 'image_url') {
                echo "$column: " .
                    ($found['IS_NULLABLE'] === 'YES'
                        ? 'CHO PHEP NULL'
                        : 'KHONG CHO PHEP NULL') . "\n";
            } else {
                echo "$column: DA TON TAI\n";
            }
        }
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Khong the kiem tra database.';
    error_log($e->getMessage());
}

