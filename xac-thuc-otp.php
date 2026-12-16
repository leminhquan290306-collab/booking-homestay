<?php
session_start();
require_once __DIR__ . '/inc/config.php';

// Tạo CSRF token
if (empty($_SESSION['csrf_otp'])) {
    $_SESSION['csrf_otp'] = bin2hex(random_bytes(32));
}

$loi = '';
$thanhCong = '';

if (empty($_SESSION['otp_email'])) {
    header('Location: dang-ky.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION['csrf_otp'], $csrfToken)
    ) {
        $loi = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
    } else {

        $maOTP = trim($_POST['otp'] ?? '');

    if (!preg_match('/^[0-9]{6}$/', $maOTP)) {
        $loi = 'Vui lòng nhập mã OTP gồm 6 chữ số.';
    } else {
        $stmt = $conn->prepare("
            SELECT *
            FROM email_verifications
            WHERE email = ?
            LIMIT 1
        ");
        $stmt->execute([$_SESSION['otp_email']]);
        $verification = $stmt->fetch();

        if (!$verification) {
            $loi = 'Không tìm thấy yêu cầu xác nhận. Vui lòng đăng ký lại.';
        } elseif (strtotime($verification['expires_at']) < time()) {
            $loi = 'Mã OTP đã hết hạn. Vui lòng đăng ký lại.';
        } elseif ((int)$verification['attempts'] >= 5) {
            $loi = 'Bạn đã nhập sai quá số lần cho phép. Vui lòng đăng ký lại.';
        } else {
            $codeHash = hash('sha256', $maOTP);

            if (!hash_equals($verification['code_hash'], $codeHash)) {
                $conn->prepare("
                    UPDATE email_verifications
                    SET attempts = attempts + 1
                    WHERE email = ?
                ")->execute([$_SESSION['otp_email']]);

                $loi = 'Mã OTP không chính xác.';
            } else {
                try {
                    $conn->beginTransaction();

                    $check = $conn->prepare("
                        SELECT id FROM users WHERE email = ? LIMIT 1
                    ");
                    $check->execute([$verification['email']]);

                    if ($check->fetch()) {
                        throw new RuntimeException('Email đã được sử dụng.');
                    }

                    $insert = $conn->prepare("
                        INSERT INTO users
                        (full_name, email, password, phone, role)
                        VALUES (?, ?, ?, ?, ?)
                    ");

                    $insert->execute([
                        $verification['full_name'],
                        $verification['email'],
                        $verification['password_hash'],
                        $verification['phone'],
                        $verification['role']
                    ]);

                    $delete = $conn->prepare("
                        DELETE FROM email_verifications WHERE email = ?
                    ");
                    $delete->execute([$verification['email']]);

                    $conn->commit();

                    unset($_SESSION['otp_email']);
                    unset($_SESSION['csrf_otp']);
                    unset($_SESSION['otp_register_test_code']);

                    header('Location: dang-nhap.php?registered=1');
                    exit;

                } catch (Throwable $e) {
                    if ($conn->inTransaction()) {
                        $conn->rollBack();
                    }

                    $loi = $e->getMessage() === 'Email đã được sử dụng.'
                        ? $e->getMessage()
                        : 'Không thể tạo tài khoản. Vui lòng thử lại.';
                }
            }
        }
    }
}
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Xác nhận Gmail - Booking Homestay</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        body {
            background: #f3f6fb;
        }

        .otp-card {
            max-width: 450px;
            margin: 80px auto;
            padding: 35px;
            background: white;
            border-radius: 18px;
            box-shadow: 0 8px 30px rgba(0,0,0,.08);
        }

        .otp-input {
            text-align: center;
            font-size: 25px;
            letter-spacing: 10px;
            font-weight: bold;
        }
    </style>
</head>

<body>

<div class="container">
    <div class="otp-card">

        <div class="text-center mb-4">
            <h2 class="fw-bold" style="color:#123b6d">
                Xác nhận Gmail
            </h2>
            <p class="text-muted">
                Nhập mã OTP đã gửi đến:
            </p>
            <strong>
                <?= htmlspecialchars($_SESSION['otp_email']) ?>
            </strong>
         

        <form method="POST">
            <input
    type="hidden"
    name="csrf_token"
    value="<?= htmlspecialchars($_SESSION['csrf_otp'], ENT_QUOTES, 'UTF-8') ?>"
>
            <div class="mb-4">
                <input
                    type="text"
                    name="otp"
                    class="form-control otp-input"
                    maxlength="6"
                    inputmode="numeric"
                    pattern="[0-9]{6}"
                    placeholder="000000"
                    required
                    autofocus
                >
            </div>

            <button class="btn btn-primary w-100 py-2">
                Xác nhận mã OTP
            </button>
        </form>

        <div class="text-center mt-4">
            <a href="dang-ky.php" class="text-decoration-none">
                Quay lại đăng ký
            </a>
        </div>

    </div>
</div>

</body>
</html>