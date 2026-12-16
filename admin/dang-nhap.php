<?php
session_start();
require_once __DIR__ . '/../inc/config.php';

$thongBao = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $matKhau = $_POST['password'] ?? '';

    $sql = "SELECT * FROM users WHERE email = :email AND role = 'admin'";
    $stmt = $conn->prepare($sql);
    $stmt->execute(['email' => $email]);

    $admin = $stmt->fetch();

    if ($admin && password_verify($matKhau, $admin['password'])) {
        session_regenerate_id(true);

        $_SESSION['user_id'] = $admin['id'];
        $_SESSION['full_name'] = $admin['full_name'];
        $_SESSION['email'] = $admin['email'];
        $_SESSION['role'] = 'admin';

        header('Location: index.php');
        exit;
    } else {
        $thongBao = 'Email hoặc mật khẩu Admin không chính xác!';
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng nhập Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container d-flex justify-content-center align-items-center min-vh-100">
    <div class="card shadow p-4" style="width: 100%; max-width: 430px;">
        <h3 class="text-center mb-4">Quản trị Booking Homestay</h3>

        <?php if ($thongBao): ?>
            <div class="alert alert-danger">
                <?= htmlspecialchars($thongBao) ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <div class="mb-3">
                <label class="form-label">Email Admin</label>
                <input type="email" name="email" class="form-control" required>
            </div>

            <div class="mb-3">
                <label class="form-label">Mật khẩu</label>
                <input type="password" name="password" class="form-control" required>
            </div>

            <button type="submit" class="btn btn-primary w-100">
                Đăng nhập Admin
            </button>
        </form>

        <a href="../index.php" class="text-center mt-3">
            Quay về trang chủ
        </a>
    </div>
</div>

</body>
</html>