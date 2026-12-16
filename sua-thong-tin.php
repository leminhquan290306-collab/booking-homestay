<?php
session_start();
require_once __DIR__ . '/inc/config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: dang-nhap.php');
    exit;
}

$role = $_SESSION['role'] ?? '';

if (!in_array($role, ['customer', 'owner'], true)) {
    header('Location: index.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$loi = [];

// Tạo CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Lấy thông tin tài khoản
$stmt = $conn->prepare("
    SELECT full_name, email, phone, avatar
    FROM users
    WHERE id = :id
    LIMIT 1
");
$stmt->execute(['id' => $userId]);
$user = $stmt->fetch();

if (!$user) {
    die('Không tìm thấy tài khoản.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(
        $_SESSION['csrf_token'],
        $_POST['csrf_token'] ?? ''
    )) {
        die('Yêu cầu không hợp lệ.');
    }

    $fullName = trim($_POST['full_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $avatarPath = $user['avatar'];

    // Kiểm tra họ tên
    if ($fullName === '') {
        $loi[] = 'Vui lòng nhập họ và tên.';
    }

    if (mb_strlen($fullName) > 100) {
        $loi[] = 'Họ tên không được vượt quá 100 ký tự.';
    }

    // Kiểm tra số điện thoại
    if ($phone !== '' && !preg_match('/^[0-9+\s().-]{9,15}$/', $phone)) {
        $loi[] = 'Số điện thoại không hợp lệ.';
    }

    // Xử lý tải ảnh đại diện
    $coAnhMoi = isset($_FILES['avatar'])
        && $_FILES['avatar']['error'] !== UPLOAD_ERR_NO_FILE;

    $anhTam = null;
    $tenAnhMoi = null;

    if ($coAnhMoi) {

        if ($_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
            $loi[] = 'Tải ảnh lên thất bại.';
        } elseif ($_FILES['avatar']['size'] > 5 * 1024 * 1024) {
            $loi[] = 'Ảnh đại diện không được vượt quá 5MB.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($_FILES['avatar']['tmp_name']);

            $allowed = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($allowed[$mime])) {
                $loi[] = 'Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP.';
            } else {
                $uploadDir = __DIR__ . '/uploads/avatars/';

                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0775, true);
                }

                if (!is_writable($uploadDir)) {
                    $loi[] = 'Thư mục lưu ảnh không có quyền ghi.';
                } else {
                    $tenAnhMoi = bin2hex(random_bytes(16))
                        . '.' . $allowed[$mime];

                    $anhTam = $uploadDir . $tenAnhMoi;
                    $avatarPath = 'uploads/avatars/' . $tenAnhMoi;
                }
            }
        }
    }

    // Lưu thông tin
    if (empty($loi)) {

        try {
            if ($coAnhMoi) {
                if (!move_uploaded_file(
                    $_FILES['avatar']['tmp_name'],
                    $anhTam
                )) {
                    throw new RuntimeException('Không thể lưu ảnh đại diện.');
                }
            }

            $stmt = $conn->prepare("
                UPDATE users
                SET full_name = :full_name,
                    phone = :phone,
                    avatar = :avatar
                WHERE id = :id
            ");

            $stmt->execute([
                'full_name' => $fullName,
                'phone' => $phone !== '' ? $phone : null,
                'avatar' => $avatarPath,
                'id' => $userId
            ]);

            // Cập nhật tên trong phiên đăng nhập
            $_SESSION['full_name'] = $fullName;
            $_SESSION['avatar'] = $avatarPath;

            // Xóa ảnh cũ sau khi lưu ảnh mới thành công
            if ($coAnhMoi && !empty($user['avatar'])) {
                $anhCu = __DIR__ . '/' . $user['avatar'];

                if (is_file($anhCu)) {
                    unlink($anhCu);
                }
            }

            header('Location: tai-khoan.php?updated=1');
            exit;

        } catch (Throwable $e) {

            if ($coAnhMoi && $anhTam && is_file($anhTam)) {
                unlink($anhTam);
            }

            $loi[] = 'Không thể cập nhật thông tin. Vui lòng thử lại.';
        }
    }

    $user['full_name'] = $fullName;
    $user['phone'] = $phone;
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Chỉnh sửa thông tin cá nhân</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        body {
            background: #f5f7fb;
        }

        .edit-card {
            max-width: 650px;
            margin: 50px auto;
            border: 0;
            border-radius: 15px;
        }

        .avatar-preview {
            width: 130px;
            height: 130px;
            object-fit: cover;
            border-radius: 50%;
            border: 3px solid #dee2e6;
        }
    </style>
</head>

<body>

<div class="container">

    <div class="card edit-card shadow-sm">
        <div class="card-body p-4 p-md-5">

            <h3 class="fw-bold mb-4">
                Chỉnh sửa thông tin cá nhân
            </h3>

            <?php if (!empty($loi)): ?>
                <div class="alert alert-danger">
                    <?php foreach ($loi as $message): ?>
                        <div><?= htmlspecialchars($message) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                >

                <!-- Ảnh đại diện -->
                <div class="text-center mb-4">

                    <?php if (!empty($user['avatar'])): ?>
                        <img
                            id="avatarPreview"
                            src="<?= htmlspecialchars($user['avatar']) ?>"
                            class="avatar-preview mb-3"
                            alt="Ảnh đại diện"
                        >
                    <?php else: ?>
                        <img
                            id="avatarPreview"
                            src="https://placehold.co/130x130?text=Avatar"
                            class="avatar-preview mb-3"
                            alt="Ảnh đại diện"
                        >
                    <?php endif; ?>

                    <div>
                        <label class="form-label fw-semibold d-block">
                            Ảnh đại diện
                        </label>

                        <input
                            type="file"
                            name="avatar"
                            id="avatarInput"
                            class="form-control"
                            accept="image/jpeg,image/png,image/webp"
                        >

                        <small class="text-muted">
                            JPG, PNG hoặc WEBP. Tối đa 5MB.
                        </small>
                    </div>

                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">
                        Họ và tên
                    </label>

                    <input
                        type="text"
                        name="full_name"
                        class="form-control"
                        value="<?= htmlspecialchars($user['full_name']) ?>"
                        maxlength="100"
                        required
                    >
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">
                        Email
                    </label>

                    <input
                        type="email"
                        class="form-control"
                        value="<?= htmlspecialchars($user['email']) ?>"
                        readonly
                    >

                    <small class="text-muted">
                        Email đăng nhập hiện chưa hỗ trợ thay đổi.
                    </small>
                </div>

                <div class="mb-4">
                    <label class="form-label fw-semibold">
                        Số điện thoại
                    </label>

                    <input
                        type="text"
                        name="phone"
                        class="form-control"
                        value="<?= htmlspecialchars($user['phone'] ?? '') ?>"
                        maxlength="15"
                        placeholder="Nhập số điện thoại"
                    >
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        Lưu thay đổi
                    </button>

                    <a href="tai-khoan.php" class="btn btn-outline-secondary">
                        Quay lại
                    </a>
                </div>

            </form>

        </div>
    </div>

</div>

<script>
document.getElementById('avatarInput').addEventListener('change', function () {
    const file = this.files[0];

    if (file) {
        document.getElementById('avatarPreview').src =
            URL.createObjectURL(file);
    }
});
</script>

</body>
</html>
