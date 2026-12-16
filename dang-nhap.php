<?php
session_start();
require_once __DIR__ . '/inc/config.php';

$loi = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $matKhau = $_POST['password'] ?? '';

    if ($email === '' || $matKhau === '') {
        $loi = 'Vui lòng nhập email và mật khẩu.';
    } else {
        $sql = "SELECT * FROM users WHERE email = ?";
        $stmt = $conn->prepare($sql);
        $stmt->execute([$email]);

        $user = $stmt->fetch();

        if (
         $user &&
         $user['role'] === 'customer' &&
          password_verify($matKhau, $user['password'])
            ) {
            session_regenerate_id(true);

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $user['role'];

            header('Location: index.php');
            exit;
        } else {
            $loi = 'Email hoặc mật khẩu không chính xác.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng nhập - Booking Homestay</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">

    <style>
        body {
            background: #f3f6fb;
            font-family: Arial, sans-serif;
        }

        .login-wrapper {
            max-width: 450px;
            margin: 65px auto;
            padding: 35px;
            background: white;
            border-radius: 18px;
            box-shadow: 0 8px 30px rgba(0,0,0,.08);
        }

        .login-title {
            color: #123b6d;
            font-weight: 700;
        }

        .form-control {
            padding: 12px;
            border-radius: 9px;
        }

        .btn-login {
            background: #123b6d;
            color: white;
            padding: 12px;
            border-radius: 9px;
            font-weight: 600;
        }

        .btn-login:hover {
            background: #0b294d;
            color: white;
        }

        a {
            color: #123b6d;
            text-decoration: none;
        }

        .forgot-password {
            display: block;
            text-align: right;
            margin-top: -12px;
            margin-bottom: 20px;
            font-size: 14px;
        }
    </style>
</head>

<body>

<div class="container">
    <div class="login-wrapper">

        <div class="text-center mb-4">
            <h2 class="login-title">Booking Homestay</h2>
            <p class="text-muted">Chào mừng bạn quay trở lại!</p>
        </div>

        <?php if ($loi): ?>
            <div class="alert alert-danger">
                <?= htmlspecialchars($loi) ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['registered'])): ?>
            <div class="alert alert-success">
                Xác nhận Gmail thành công! Tài khoản của bạn đã được tạo.
                Hãy đăng nhập nhé.
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['reset'])): ?>
            <div class="alert alert-success">
                Đổi mật khẩu thành công! Hãy đăng nhập bằng mật khẩu mới.
            </div>
        <?php endif; ?>

        <form method="POST" action="">

            <div class="mb-3">
                <label class="form-label">Email</label>
                <input type="email" name="email"
                       class="form-control" required
                       value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
            </div>

            <div class="mb-3">
                <label class="form-label">Mật khẩu</label>
                <input type="password" name="password"
                       class="form-control" required>
            </div>

            <a href="quen-mat-khau.php" class="forgot-password">
                Quên mật khẩu?
            </a>

            <button type="submit" class="btn btn-login w-100">
                Đăng nhập
            </button>

        </form>

        <div class="text-center mt-4">
    Chưa có tài khoản?
    <a href="dang-ky.php">Đăng ký ngay</a>
</div>

<div class="text-center mt-2">
    <a href="chu-homestay/dang-nhap.php" class="small">
        Đăng nhập chủ Homestay
    </a>
</div>

        <div class="text-center mt-3">
            <a href="index.php">← Quay về trang chủ</a>
        </div>

    </div>
</div>

</body>
</html>