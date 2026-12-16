
<?php
session_start();

require_once __DIR__ . '/inc/config.php';

// Kiểm tra người dùng đã yêu cầu đặt lại mật khẩu chưa
if (empty($_SESSION['reset_email'])) {
    header('Location: quen-mat-khau.php');
    exit;
}

$loi = '';

if (empty($_SESSION['csrf_reset'])) {
    $_SESSION['csrf_reset'] = bin2hex(random_bytes(32));
}

$thoiGianConLai = 0;

if (isset($_SESSION['otp_forgot_last_sent'])) {
    $thoiGianConLai = max(
        0,
        60 - (time() - (int) $_SESSION['otp_forgot_last_sent'])
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !is_string($_POST['csrf_token'] ?? null) ||
        !hash_equals($_SESSION['csrf_reset'], $_POST['csrf_token'])
    ) {
        die('Yêu cầu không hợp lệ.');
    }

    $maOTP = trim($_POST['otp'] ?? '');
    $matKhau = $_POST['password'] ?? '';
    $xacNhan = $_POST['confirm_password'] ?? '';

    if (!preg_match('/^[0-9]{6}$/', $maOTP)) {
        $loi = 'Mã OTP phải gồm 6 chữ số.';
    } elseif (strlen($matKhau) < 8) {
        $loi = 'Mật khẩu mới phải có ít nhất 8 ký tự.';
    } elseif ($matKhau !== $xacNhan) {
        $loi = 'Mật khẩu xác nhận không khớp.';
    } else {

        try {
            $conn->beginTransaction();

            $stmt = $conn->prepare("
                SELECT * FROM password_resets
                WHERE email = ?
                LIMIT 1
                FOR UPDATE
            ");
            $stmt->execute([$_SESSION['reset_email']]);
            $reset = $stmt->fetch();

            if (!$reset) {
                throw new RuntimeException('Không tìm thấy yêu cầu đặt lại mật khẩu.');
            }

            if (strtotime($reset['expires_at']) < time()) {
                throw new RuntimeException('Mã OTP đã hết hạn. Vui lòng yêu cầu mã mới.');
            }

            if ((int)$reset['attempts'] >= 5) {
                throw new RuntimeException('Bạn đã nhập sai quá 5 lần. Vui lòng yêu cầu mã mới.');
            }

            $codeHash = hash('sha256', $maOTP);

            if (!hash_equals($reset['code_hash'], $codeHash)) {

                $stmt = $conn->prepare("
                    UPDATE password_resets
                    SET attempts = attempts + 1
                    WHERE email = ?
                ");
                $stmt->execute([$_SESSION['reset_email']]);

                $conn->commit();

                $loi = 'Mã OTP không chính xác.';
            } else {

                $newHash = password_hash($matKhau, PASSWORD_DEFAULT);

                $stmt = $conn->prepare("
                    UPDATE users
                    SET password = ?
                    WHERE email = ?
                ");
                $stmt->execute([
                    $newHash,
                    $_SESSION['reset_email']
                ]);

                $stmt = $conn->prepare("
                    DELETE FROM password_resets
                    WHERE email = ?
                ");
                $stmt->execute([$_SESSION['reset_email']]);

                $conn->commit();

                unset($_SESSION['reset_email']);
                unset($_SESSION['csrf_reset']);

                header('Location: dang-nhap.php?reset=1');
                exit;
            }

        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $loi = $e->getMessage();
        }
    }
}
?>


<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Đặt lại mật khẩu - Booking Homestay</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        body {
            background: #f3f6fb;
        }

        .reset-card {
            max-width: 460px;
            margin: 70px auto;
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
            <h2 class="reset-title">Đặt lại mật khẩu</h2>

            <p class="text-muted">
                Nhập mã OTP đã gửi đến Gmail:
            </p>

            <strong>
                <?= htmlspecialchars($_SESSION['reset_email']) ?>
            </strong>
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
    value="<?= htmlspecialchars($_SESSION['csrf_reset'], ENT_QUOTES, 'UTF-8') ?>"
>

            <div class="mb-3">
                <label class="form-label">Mã OTP</label>

                <input
                    type="text"
                    name="otp"
                    class="form-control text-center"
                    maxlength="6"
                    inputmode="numeric"
                    pattern="[0-9]{6}"
                    placeholder="000000"
                    required
                >
            </div>

            <div class="mb-3">
                <label class="form-label">Mật khẩu mới</label>

                <input
                    type="password"
                    name="password"
                    class="form-control"
                    minlength="8"
                    placeholder="Ít nhất 8 ký tự"
                    required
                >
            </div>

            <div class="mb-4">
                <label class="form-label">Xác nhận mật khẩu mới</label>

                <input
                    type="password"
                    name="confirm_password"
                    class="form-control"
                    minlength="8"
                    placeholder="Nhập lại mật khẩu"
                    required
                >
            </div>

            <button type="submit" class="btn btn-primary w-100 py-2">
                Xác nhận và đổi mật khẩu
            </button>

        </form

        <div class="text-center mt-4">
            <a href="quen-mat-khau.php"
   id="resendOtpLink"
   class="text-decoration-none">
    Yêu cầu mã OTP mới
</a>

<div id="otpCountdown"
     class="text-muted small mt-2"
     aria-live="polite"></div>
        </div>

    </div>
</div>
<script>
    let seconds = <?= (int) $thoiGianConLai ?>;

    const link = document.getElementById('resendOtpLink');
    const countdown = document.getElementById('otpCountdown');

    function capNhatDemNguoc() {
        if (seconds > 0) {
            link.style.pointerEvents = 'none';
            link.style.opacity = '0.5';

            let phut = Math.floor(seconds / 60);
            let giay = seconds % 60;

            countdown.textContent =
                'Bạn có thể yêu cầu mã OTP mới sau ' +
                String(phut).padStart(2, '0') + ':' +
                String(giay).padStart(2, '0');

            seconds--;
        } else {
            link.style.pointerEvents = 'auto';
            link.style.opacity = '1';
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