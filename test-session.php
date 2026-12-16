<?php
session_start();

if (isset($_GET['set'])) {
    $_SESSION['test_session'] = 'booking-homestay-ok';
}

header('Content-Type: text/plain; charset=utf-8');

echo "Session ID: " . session_id() . PHP_EOL;
echo "Session status: " . session_status() . PHP_EOL;
echo "Session value: " . ($_SESSION['test_session'] ?? 'KHONG CO') . PHP_EOL;
echo "Save path: " . session_save_path() . PHP_EOL;
echo "Cookie name: " . session_name() . PHP_EOL;
echo "Login status: " . (isset($_SESSION['user_id']) ? 'DA DANG NHAP' : 'CHUA DANG NHAP') . PHP_EOL;
echo "Role: " . ($_SESSION['role'] ?? 'KHONG CO') . PHP_EOL;
