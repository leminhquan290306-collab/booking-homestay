<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/inc/config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: dang-nhap.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'owner') {
    header('Location: tai-khoan.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];

$stmt = $conn->prepare("
    SELECT full_name, email, phone, avatar, created_at
    FROM users
    WHERE id = :id
    LIMIT 1
");
$stmt->execute(['id' => $userId]);
$user = $stmt->fetch();

if (!$user) {
    die('Không tìm thấy tài khoản.');
}

// Thống kê Homestay
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM homestays
    WHERE owner_id = :id
");
$stmt->execute(['id' => $userId]);
$tongHomestay = (int) $stmt->fetchColumn();

// Thống kê phòng
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM rooms r
    INNER JOIN homestays h ON h.id = r.homestay_id
    WHERE h.owner_id = :id
");
$stmt->execute(['id' => $userId]);
$tongPhong = (int) $stmt->fetchColumn();

// Thống kê đánh giá
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM reviews r
    INNER JOIN homestays h ON h.id = r.homestay_id
    WHERE h.owner_id = :id
");
$stmt->execute(['id' => $userId]);
$tongDanhGia = (int) $stmt->fetchColumn();

$rootPrefix = '';
require_once __DIR__ . '/inc/header.php';
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tài khoản chủ Homestay</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        body {
            background: #f5f7fb;
        }

        .account-card {
            border: 0;
            border-radius: 16px;
        }

        .avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid #dee2e6;
        }

        .stat-card {
            border: 0;
            border-radius: 14px;
            transition: .2s;
        }

        .stat-card:hover {
            transform: translateY(-3px);
        }

        .menu-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 13px 15px;
            color: #333;
            text-decoration: none;
            border-radius: 10px;
            margin-bottom: 5px;
        }

        .menu-link:hover {
            background: #eef3ff;
            color: #0d6efd;
        }
    </style>
</head>

<body>

<div class="container py-5">

    <h3 class="fw-bold mb-4">Quản lý tài khoản</h3>

    <div class="row g-4">

        <!-- Thông tin cá nhân -->
        <div class="col-lg-4">
            <div class="card account-card shadow-sm">
                <div class="card-body text-center p-4">

                    <?php if (!empty($user['avatar'])): ?>
                        <img
                            src="<?= htmlspecialchars($user['avatar']) ?>"
                            class="avatar mb-3"
                            alt="Ảnh đại diện"
                        >
                    <?php else: ?>
                        <div class="avatar bg-light d-inline-flex align-items-center justify-content-center mb-3">
                            <i class="bi bi-person-fill fs-1 text-secondary"></i>
                        </div>
                    <?php endif; ?>

                    <h5 class="fw-bold mb-1">
                        <?= htmlspecialchars($user['full_name']) ?>
                    </h5>

                    <span class="badge bg-primary mb-3">
                        Chủ Homestay
                    </span>

                    <div class="text-muted small mb-3">
                        <?= htmlspecialchars($user['email']) ?>
                    </div>

                    <a href="sua-thong-tin.php" class="btn btn-outline-primary w-100">
                        <i class="bi bi-pencil-square"></i>
                        Chỉnh sửa thông tin
                    </a>

                </div>
            </div>

            <div class="card account-card shadow-sm mt-3">
                <div class="card-body p-3">

                    <a href="chu-homestay/index.php" class="menu-link">
                        <i class="bi bi-speedometer2"></i>
                        Bảng điều khiển
                    </a>

                    <a href="chu-homestay/don-dat-phong.php" class="menu-link">
                        <i class="bi bi-calendar-check"></i>
                        Quản lý đơn đặt phòng
                    </a>

                    <a href="chu-homestay/danh-gia.php" class="menu-link">
                        <i class="bi bi-star"></i>
                        Quản lý đánh giá
                    </a>

                    <a href="cai-dat.php" class="menu-link">
                        <i class="bi bi-gear"></i>
                        Cài đặt tài khoản
                    </a>

                    <a href="dang-xuat.php" class="menu-link text-danger">
                        <i class="bi bi-box-arrow-right"></i>
                        Đăng xuất
                    </a>

                </div>
            </div>
        </div>

        <!-- Thống kê và thông tin -->
        <div class="col-lg-8">

            <div class="row g-3 mb-4">

                <div class="col-md-4">
                    <div class="card stat-card shadow-sm">
                        <div class="card-body">
                            <i class="bi bi-house-door fs-2 text-primary"></i>
                            <h3 class="fw-bold mt-2"><?= $tongHomestay ?></h3>
                            <div class="text-muted">Homestay</div>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card stat-card shadow-sm">
                        <div class="card-body">
                            <i class="bi bi-door-open fs-2 text-success"></i>
                            <h3 class="fw-bold mt-2"><?= $tongPhong ?></h3>
                            <div class="text-muted">Phòng</div>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card stat-card shadow-sm">
                        <div class="card-body">
                            <i class="bi bi-star fs-2 text-warning"></i>
                            <h3 class="fw-bold mt-2"><?= $tongDanhGia ?></h3>
                            <div class="text-muted">Đánh giá</div>
                        </div>
                    </div>
                </div>

            </div>

            <div class="card account-card shadow-sm mb-4">
                <div class="card-body p-4">

                    <h5 class="fw-bold mb-3">Thông tin cá nhân</h5>

                    <div class="row mb-3">
                        <div class="col-sm-4 text-muted">Họ và tên</div>
                        <div class="col-sm-8 fw-semibold">
                            <?= htmlspecialchars($user['full_name']) ?>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-sm-4 text-muted">Email</div>
                        <div class="col-sm-8">
                            <?= htmlspecialchars($user['email']) ?>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-sm-4 text-muted">Số điện thoại</div>
                        <div class="col-sm-8">
                            <?= htmlspecialchars($user['phone'] ?? 'Chưa cập nhật') ?>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-sm-4 text-muted">Ngày tham gia</div>
                        <div class="col-sm-8">
                            <?= htmlspecialchars($user['created_at']) ?>
                        </div>
                    </div>

                </div>
            </div>

            <div class="card account-card shadow-sm">
                <div class="card-body p-4">

                    <h5 class="fw-bold mb-3">Quản lý Homestay</h5>

                    <p class="text-muted">
                        Quản lý thông tin Homestay, phòng nghỉ và hoạt động kinh doanh của ông.
                    </p>

                    <a href="chu-homestay/index.php" class="btn btn-primary">
                        <i class="bi bi-house-gear"></i>
                        Đi đến trang quản lý
                    </a>

                </div>
            </div>

        </div>
    </div>
</div>

</body>
</html>