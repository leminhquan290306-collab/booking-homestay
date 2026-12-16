<?php
session_start();

// Xóa toàn bộ thông tin đăng nhập
$_SESSION = [];

// Hủy session
session_destroy();

// Quay về trang đăng nhập Admin
header('Location: dang-nhap.php');
exit;