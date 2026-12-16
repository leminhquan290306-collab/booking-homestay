<?php
session_start();

require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/mail.php';

$loi = '';

if (empty($_SESSION['csrf_forgot'])) {
    $_SESSION['csrf_forgot'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !is_string($_POST['csrf_token'] ?? null) ||
        !hash_equals($_SESSION['csrf_forgot'], $_POST['csrf_token'])
    ) {
        die('Yêu cầu không hợp lệ.');
    }

    $email = strtolower(trim($_POST['email'] ?? ''));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $loi = 'Địa chỉ Gmail không hợp lệ.';
    } else {
        $stmt = $conn->prepare("
            SELECT id FROM users WHERE email = ? LIMIT 1
        ");
        $stmt->execute([$email]);

        if (!$stmt->fetch()) {
            $loi = 'Email này chưa được đăng ký tài khoản.';
        } else {

            // Giới hạn gửi OTP: 60 giây/lần
            $lanGuiCuoi = (int) ($_SESSION['otp_forgot_last_sent'] ?? 0);
            $thoiGianCho = 60 - (time() - $lanGuiCuoi);

            if ($thoiGianCho > 0) {
                $loi = "Vui lòng chờ {$thoiGianCho} giây trước khi gửi OTP mới.";
            } else {

                $maOTP = (string) random_int(100000, 999999);

                if (!guiMaOTP($email, $maOTP)) {
                    $loi = 'Không gửi được mã OTP. Vui lòng kiểm tra cấu hình Gmail.';
                } else {
                    try {
                        $stmt = $conn->prepare("
                            DELETE FROM password_resets WHERE email = ?
                        ");
                        $stmt->execute([$email]);

                        $stmt = $conn->prepare("
                            INSERT INTO password_resets
                            (email, code_hash, expires_at, attempts)
                            VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 5 MINUTE), 0)
                        ");

                        $stmt->execute([
                            $email,
                            hash('sha256', $maOTP)
                        ]);

                        $_SESSION['otp_forgot_last_sent'] = time();
                        $_SESSION['reset_email'] = $email;

                        header('Location: dat-lai-mat-khau.php');
                        exit;

                    } catch (Throwable $e) {
                        error_log('Lỗi yêu cầu đặt lại mật khẩu: ' . $e->getMessage());
                        $loi = 'Có lỗi xảy ra. Vui lòng thử lại.';
                    }
                }
            }
        }
    }
}
$thoiGianConLai = 0;

if (isset($_SESSION['otp_forgot_last_sent'])) {
    $thoiGianConLai = max(
        0,
        60 - (time() - (int) $_SESSION['otp_forgot_last_sent'])
    );
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Quên mật khẩu - Booking Homestay</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        body {
            background: #f3f6fb;
        }

        .reset-card {
            max-width: 450px;
            margin: 90px auto;
            padding: 35px;
            background: white;
            border-radius: 18px;
            box-shadow: 0 8px 30px rgba(0,0,0,.08);
        }

        .reset-title {
            color: #123b6d;
            font-weight: 700;
        }
    </style>
</head>

<body>

<div class="container">
    <div class="reset-card">

        <div class="text-center mb-4">
            <h2 class="reset-title">Quên mật khẩu?</h2>
            <p class="text-muted">
                Nhập Gmail đã đăng ký để nhận mã xác nhận.
            </p>
        </div>

        <?php if ($loi): ?>
            <div class="alert alert-danger">
                <?= htmlspecialchars($loi) ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['csrf_forgot'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <div class="mb-4">
                <label class="form-label">Địa chỉ Gmail</label>

                <input
                    type="email"
                    name="email"
                    class="form-control py-2"
                    placeholder="example@gmail.com"
                    value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                    required
                >
            </div>

           <button
    type="submit"
    id="sendOtpBtn"
    class="btn btn-primary w-100 py-2"
>
    Gửi mã OTP
</button>

<div
    id="otpCountdown"
    class="text-center text-muted small mt-2"
    aria-live="polite"
></div>
        </form>

        <div class="text-center mt-4">
            <a href="dang-nhap.php" class="text-decoration-none">
                ← Quay lại đăng nhập
            </a>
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

            let phut = Math.floor(seconds / 60);
            let giay = seconds % 60;

            let thoiGian =
                String(phut).padStart(2, '0') + ':' +
                String(giay).padStart(2, '0');

            countdown.textContent =
                'Gửi lại mã OTP sau ' + thoiGian;

            seconds--;
        } else {
            btn.disabled = false;
            btn.textContent = 'Gửi mã OTP';
            countdown.textContent = '';
        }
    }

    capNhatDemNguoc();

    const timer = setInterval(function () {
    capNhatDemNguoc();

    if (seconds <= 0) {
        clearInterval(timer);
    }
}, 1000);
</script>
</body>
</html>
