<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';

$thongBao = '';
$loi = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $hoTen = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $matKhau = $_POST['password'] ?? '';
    $xacNhan = $_POST['confirm_password'] ?? '';
    $soDienThoai = trim($_POST['phone'] ?? '');

    if ($hoTen === '' || $email === '' || $matKhau === '') {
        $loi = 'Vui lòng nhập đầy đủ thông tin bắt buộc.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $loi = 'Email không hợp lệ.';
    } elseif (strlen($matKhau) < 8) {
        $loi = 'Mật khẩu phải có ít nhất 8 ký tự.';
    } elseif ($matKhau !== $xacNhan) {
        $loi = 'Mật khẩu xác nhận không khớp.';
    } else {
        $kiemTra = $conn->prepare(
            "SELECT id FROM users WHERE email = ?"
        );
        $kiemTra->execute([$email]);

        if ($kiemTra->fetch()) {
            $loi = 'Email này đã được đăng ký.';
        } else {
            $matKhauMaHoa = password_hash(
                $matKhau,
                PASSWORD_DEFAULT
            );

            $sql = "INSERT INTO users
                    (full_name, email, password, phone, role)
                    VALUES (?, ?, ?, ?, 'customer')";

            $stmt = $conn->prepare($sql);
            $stmt->execute([
                $hoTen,
                $email,
                $matKhauMaHoa,
                $soDienThoai
            ]);

            $thongBao = 'Đăng ký tài khoản thành công!';
        }
    }
}
