<?php
session_start();
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/mail.php';

$loi = '';
$thanhCong = '';

if (empty($_SESSION['csrf_register'])) {
    $_SESSION['csrf_register'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !is_string($_POST['csrf_token'] ?? null) ||
        !hash_equals($_SESSION['csrf_register'], $_POST['csrf_token'])
    ) {
        die('Yêu cầu không hợp lệ.');
    }

    $hoTen = trim($_POST['full_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $soDienThoai = trim($_POST['phone'] ?? '');
    $matKhau = $_POST['password'] ?? '';
    $xacNhan = $_POST['confirm_password'] ?? '';

    if ($hoTen === '' || $email === '' || $matKhau === '') {
        $loi = 'Vui lòng nhập đầy đủ thông tin bắt buộc.';
    } elseif (mb_strlen($hoTen) > 100) {
        $loi = 'Họ tên không được vượt quá 100 ký tự.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $loi = 'Địa chỉ email không hợp lệ.';
    } elseif (strlen($matKhau) < 8) {
        $loi = 'Mật khẩu phải có ít nhất 8 ký tự.';
    } elseif ($matKhau !== $xacNhan) {
        $loi = 'Mật khẩu xác nhận không khớp.';
    } elseif (
        $soDienThoai !== '' &&
        !preg_match('/^[0-9+\s().-]{9,15}$/', $soDienThoai)
    ) {
        $loi = 'Số điện thoại không hợp lệ.';
    } else {

        // Kiểm tra email đã đăng ký chưa
        $check = $conn->prepare("
            SELECT id FROM users WHERE email = ? LIMIT 1
        ");
        $check->execute([$email]);

        if ($check->fetch()) {
            $loi = 'Email đã được sử dụng.';
        } else {

            // Giới hạn gửi OTP: 60 giây/lần
            $lanGuiCuoi = (int) ($_SESSION['otp_register_last_sent'] ?? 0);
            $thoiGianCho = 60 - (time() - $lanGuiCuoi);

            if ($thoiGianCho > 0) {
                $loi = "Vui lòng chờ {$thoiGianCho} giây trước khi gửi OTP mới.";
            } else {

                $maOTP = (string) random_int(100000, 999999);
                $passwordHash = password_hash($matKhau, PASSWORD_DEFAULT);

                // Gửi mã OTP thật về Gmail
if (!guiMaOTP($email, $maOTP)) {
    $loi = 'Không gửi được mã OTP. Vui lòng kiểm tra cấu hình Gmail.';
} else {
                    try {
                        $delete = $conn->prepare("
                            DELETE FROM email_verifications WHERE email = ?
                        ");
                        $delete->execute([$email]);

                        $stmt = $conn->prepare("
                            INSERT INTO email_verifications
                            (email, full_name, password_hash, phone, role,
                             code_hash, expires_at, attempts)
                           VALUES (?, ?, ?, ?, 'customer', ?, DATE_ADD(NOW(), INTERVAL 5 MINUTE), 0)
                        ");

                        $stmt->execute([
                            $email,
                            $hoTen,
                            $passwordHash,
                            $soDienThoai !== '' ? $soDienThoai : null,
                            hash('sha256', $maOTP)
                        ]);

                        // Chỉ ghi nhận sau khi gửi và lưu OTP thành công
                        $_SESSION['otp_register_last_sent'] = time();
                        $_SESSION['otp_email'] = $email;
                        

                        header('Location: xac-thuc-otp.php');
                        exit;

                    } catch (Throwable $e) {
                        error_log('Lỗi đăng ký khách hàng: ' . $e->getMessage());
                        $loi = 'Không thể tạo yêu cầu xác nhận. Vui lòng thử lại.';
                    }
                }
            }
        }
        }
}

$thoiGianConLai = 0;

if (isset($_SESSION['otp_register_last_sent'])) {
    $thoiGianConLai = max(
        0,
        60 - (time() - (int) $_SESSION['otp_register_last_sent'])
    );
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đăng ký - Booking Homestay</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">

    <style>
        body {
            background: #f3f6fb;
            font-family: Arial, sans-serif;
        }

        .register-wrapper {
            max-width: 480px;
            margin: 55px auto;
            padding: 35px;
            background: white;
            border-radius: 18px;
            box-shadow: 0 8px 30px rgba(0,0,0,.08);
        }

        .register-title {
            color: #123b6d;
            font-weight: 700;
        }

        .form-control {
            padding: 12px;
            border-radius: 9px;
        }

        .btn-register {
            background: #123b6d;
            color: white;
            padding: 12px;
            border-radius: 9px;
            font-weight: 600;
        }

        .btn-register:hover {
            background: #0b294d;
            color: white;
        }

        .back-home {
            color: #123b6d;
            text-decoration: none;
        }
    </style>
</head>

<body>

<div class="container">
    <div class="register-wrapper">

        <div class="text-center mb-4">
            <h2 class="register-title">Booking Homestay</h2>
            <p class="text-muted">Tạo tài khoản để bắt đầu hành trình của bạn</p>
        </div>

        <?php if ($loi): ?>
            <div class="alert alert-danger">
                <?= htmlspecialchars($loi) ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_register']) ?>">

            <div class="mb-3">
                <label class="form-label">Họ và tên *</label>
                <input type="text" name="full_name"
                       class="form-control" required maxlength="100"
                       value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>">
            </div>

            <div class="mb-3">
                <label class="form-label">Email *</label>
                <input type="email" name="email"
                       class="form-control" required
                       value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
            </div>

            <div class="mb-3">
                <label class="form-label">Số điện thoại</label>
                <input type="tel" name="phone"
                       class="form-control"
                       value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
            </div>

            <div class="mb-3">
                <label class="form-label">Mật khẩu *</label>
                <input type="password" name="password"
                       class="form-control" minlength="8" required>
            </div>

            <div class="mb-4">
                <label class="form-label">Xác nhận mật khẩu *</label>
                <input type="password" name="confirm_password"
                       class="form-control" minlength="8" required>
            </div>

            <button type="submit" id="sendOtpBtn" class="btn btn-register w-100">
    Đăng ký và nhận mã OTP
</button>

<div id="otpCountdown" class="text-center text-muted small mt-2"
     aria-live="polite"></div>

        </form>

        <div class="text-center mt-4">
            Đã có tài khoản?
            <a href="dang-nhap.php" class="back-home">Đăng nhập</a>
        </div>

        <div class="text-center mt-3">
            <a href="index.php" class="back-home">← Quay về trang chủ</a>
        </div>

    </div>
</div>
<script>
    let seconds = <?= (int) $thoiGianConLai ?>;

    const btn = document.getElementById('sendOtpBtn');
    const countdown = document.getElementById('otpCountdown');

    function capNhatDemNguoc() {
        if (seconds > 0) {
            btn.disabled = true;
            btn.textContent = 'Vui lòng chờ...';

            const phut = Math.floor(seconds / 60);
            const giay = seconds % 60;

            countdown.textContent =
                'Gửi lại mã OTP sau ' +
                String(phut).padStart(2, '0') + ':' +
                String(giay).padStart(2, '0');

            seconds--;
        } else {
            btn.disabled = false;
            btn.textContent = 'Đăng ký và nhận mã OTP';
            countdown.textContent = '';
        }
    }

    capNhatDemNguoc();

    const timer = setInterval(function () {
        capNhatDemNguoc();

        if (seconds < 0) {
            clearInterval(timer);
        }
    }, 1000);
</script>
</body>
</html>