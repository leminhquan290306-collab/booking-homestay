<?php
session_start();

require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/mail.php';
$errors = [];

$fullName = '';
$email = '';
$phone = '';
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
    $fullName = trim($_POST['full_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($fullName === '') {
        $errors[] = 'Vui lòng nhập họ và tên.';
    } elseif (mb_strlen($fullName) > 100) {
        $errors[] = 'Họ tên không được vượt quá 100 ký tự.';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email không hợp lệ.';
    }

    if ($phone === '') {
        $errors[] = 'Vui lòng nhập số điện thoại.';
    } elseif (!preg_match('/^[0-9+\s().-]{9,15}$/', $phone)) {
        $errors[] = 'Số điện thoại không hợp lệ.';
    }

    if (strlen($password) < 8) {
        $errors[] = 'Mật khẩu phải có ít nhất 8 ký tự.';
    }

    if ($password !== $confirmPassword) {
        $errors[] = 'Mật khẩu xác nhận không khớp.';
    }

    if (!$errors) {
        $stmt = $conn->prepare(
            "SELECT id FROM users WHERE email = ? LIMIT 1"
        );
        $stmt->execute([$email]);

        if ($stmt->fetch()) {
            $errors[] = 'Email này đã được sử dụng.';
        }
    }

    if (!$errors) {

    // Giới hạn gửi OTP: 60 giây/lần
    $lanGuiCuoi = (int) ($_SESSION['otp_owner_last_sent'] ?? 0);
    $thoiGianCho = 60 - (time() - $lanGuiCuoi);

    if ($thoiGianCho > 0) {
        $errors[] = "Vui lòng chờ {$thoiGianCho} giây trước khi gửi OTP mới.";
    } else {

        $maOTP = (string) random_int(100000, 999999);
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        if (!guiMaOTP($email, $maOTP)) {
            $errors[] = 'Không gửi được mã OTP. Vui lòng kiểm tra cấu hình Gmail.';
        } else {
            try {
                $conn->beginTransaction();

                $delete = $conn->prepare(
                    "DELETE FROM email_verifications WHERE email = ?"
                );
                $delete->execute([$email]);

                $stmt = $conn->prepare("
                    INSERT INTO email_verifications
                    (email, full_name, password_hash, phone, role,
                     code_hash, expires_at, attempts)
                    VALUES (?, ?, ?, ?, 'owner', ?,
                            DATE_ADD(NOW(), INTERVAL 5 MINUTE), 0)
                ");

                $stmt->execute([
                    $email,
                    $fullName,
                    $hashedPassword,
                    $phone,
                    hash('sha256', $maOTP)
                ]);

                $conn->commit();
                $_SESSION['otp_owner_last_sent'] = time();

                $_SESSION['otp_email'] = $email;

                header('Location: ../xac-thuc-otp.php');
                exit;

            } catch (Throwable $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                error_log('Lỗi đăng ký chủ Homestay: ' . $e->getMessage());
                $errors[] = 'Không thể tạo yêu cầu xác nhận. Vui lòng thử lại.';
            }
        }
    }
    }
}

$thoiGianConLai = 0;

if (isset($_SESSION['otp_owner_last_sent'])) {
    $thoiGianConLai = max(
        0,
        60 - (time() - (int) $_SESSION['otp_owner_last_sent'])
    );
}

require_once __DIR__ . '/../inc/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-6">

            <div class="card border-0 shadow-sm">
                <div class="card-body p-4 p-md-5">

                    <div class="text-center mb-4">
                        <h2 class="fw-bold">Đăng ký chủ Homestay</h2>
                        <p class="text-muted">
                            Tạo tài khoản để bắt đầu kinh doanh homestay.
                        </p>
                    </div>

                    <?php if ($errors): ?>
                        <div class="alert alert-danger">
                            <?php foreach ($errors as $error): ?>
                                <div><?= htmlspecialchars($error) ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST">
<input type="hidden" name="csrf_token"
       value="<?= htmlspecialchars($_SESSION['csrf_register']) ?>">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">
                                Họ và tên *
                            </label>
                            <input type="text" name="full_name"
                                   class="form-control"
                                   value="<?= htmlspecialchars($fullName) ?>"
                                   placeholder="Nhập họ tên"
                                   required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">
                                Email *
                            </label>
                            <input type="email" name="email"
                                   class="form-control"
                                   value="<?= htmlspecialchars($email) ?>"
                                   placeholder="example@gmail.com"
                                   required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">
                                Số điện thoại *
                            </label>
                            <input type="tel" name="phone"
                                   class="form-control"
                                   value="<?= htmlspecialchars($phone) ?>"
                                   placeholder="Nhập số điện thoại"
                                   required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">
                                Mật khẩu *
                            </label>
                            <input type="password" name="password"
                                   class="form-control"
                                   minlength="8"
                                   placeholder="Ít nhất 8 ký tự"
                                   required>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-semibold">
                                Xác nhận mật khẩu *
                            </label>
                            <input type="password" name="confirm_password"
                                   class="form-control"
                                   minlength="8"
                                   placeholder="Nhập lại mật khẩu"
                                   required>
                        </div>

                       <button type="submit"
        id="sendOtpBtn"
        class="btn btn-primary w-100">
    Đăng ký và nhận mã OTP
</button>

<div id="otpCountdown"
     class="text-center text-muted small mt-2"
     aria-live="polite"></div>

                    </form>

                    <div class="text-center mt-4">
                        Đã có tài khoản?
                        <a href="dang-nhap.php"
                           class="text-decoration-none fw-semibold">
                            Đăng nhập
                        </a>
                    </div>

                </div>
            </div>

        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../inc/footer.php'; ?>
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