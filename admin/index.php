<?php
session_start();
require_once __DIR__ . '/../inc/config.php';

// Chỉ Admin mới được vào
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: dang-nhap.php');
    exit;
}

// Thống kê tổng quan
$tongNguoiDung = $conn->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();

$tongChuHomestay = $conn->query("SELECT COUNT(*) FROM users WHERE role = 'owner'")->fetchColumn();

$tongHomestay = $conn->query("SELECT COUNT(*) FROM homestays")->fetchColumn();

$choDuyet = $conn->query("SELECT COUNT(*) FROM homestays WHERE status = 'pending'")->fetchColumn();

$tongPhong = $conn->query("SELECT COUNT(*) FROM rooms")->fetchColumn();

$tongDonDat = $conn->query("SELECT COUNT(*) FROM bookings")->fetchColumn();

// Danh sách homestay mới nhất
$stmt = $conn->query("
    SELECT h.*, u.full_name AS ten_chu
    FROM homestays h
    JOIN users u ON h.owner_id = u.id
    ORDER BY h.id DESC
    LIMIT 5
");

$homestays = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin tổng - Booking Homestay</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>

<body class="bg-light">

<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid px-4">
        <a class="navbar-brand fw-bold" href="index.php">
            <i class="bi bi-house-gear"></i>
            ADMIN BOOKING HOMESTAY
        </a>

        <div class="d-flex align-items-center gap-3 text-white">
    <span>
        Xin chào,
        <?= htmlspecialchars($_SESSION['full_name'] ?? 'Admin') ?>
    </span>

    <a href="dang-xuat.php" class="btn btn-outline-light btn-sm">
        <i class="bi bi-box-arrow-right"></i>
        Đăng xuất
    </a>
</div>
    </div>
</nav>

<div class="container-fluid py-4 px-4">

    <h2 class="fw-bold mb-1">Bảng điều khiển Admin</h2>
    <p class="text-secondary mb-4">
        Quản lý toàn bộ hệ thống Booking Homestay
    </p>

    <!-- Thống kê -->
    <div class="row g-3 mb-4">

        <div class="col-md-4 col-lg-2">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <i class="bi bi-people fs-2 text-primary"></i>
                    <h3 class="fw-bold mt-2"><?= $tongNguoiDung ?></h3>
                    <p class="text-secondary mb-0">Khách hàng</p>
                </div>
            </div>
        </div>

        <div class="col-md-4 col-lg-2">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <i class="bi bi-person-badge fs-2 text-success"></i>
                    <h3 class="fw-bold mt-2"><?= $tongChuHomestay ?></h3>
                    <p class="text-secondary mb-0">Chủ homestay</p>
                </div>
            </div>
        </div>

        <div class="col-md-4 col-lg-2">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <i class="bi bi-house fs-2 text-info"></i>
                    <h3 class="fw-bold mt-2"><?= $tongHomestay ?></h3>
                    <p class="text-secondary mb-0">Homestay</p>
                </div>
            </div>
        </div>

        <div class="col-md-4 col-lg-2">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <i class="bi bi-hourglass-split fs-2 text-warning"></i>
                    <h3 class="fw-bold mt-2"><?= $choDuyet ?></h3>
                    <p class="text-secondary mb-0">Chờ duyệt</p>
                </div>
            </div>
        </div>

        <div class="col-md-4 col-lg-2">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <i class="bi bi-door-open fs-2 text-danger"></i>
                    <h3 class="fw-bold mt-2"><?= $tongPhong ?></h3>
                    <p class="text-secondary mb-0">Phòng</p>
                </div>
            </div>
        </div>

        <div class="col-md-4 col-lg-2">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <i class="bi bi-receipt fs-2 text-secondary"></i>
                    <h3 class="fw-bold mt-2"><?= $tongDonDat ?></h3>
                    <p class="text-secondary mb-0">Đơn đặt phòng</p>
                </div>
            </div>
        </div>

    </div>

    <!-- Chức năng quản trị -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">

            <h5 class="fw-bold mb-3">Chức năng quản trị</h5>

<div class="row g-3">

    <div class="col-md-3">
        <a href="duyet-homestay.php"
           class="btn btn-outline-primary w-100 py-3">
            <i class="bi bi-house-check fs-4 d-block mb-2"></i>
            Duyệt Homestay
        </a>
    </div>

    <div class="col-md-3">
        <a href="quan-ly-nguoi-dung.php"
           class="btn btn-outline-success w-100 py-3">
            <i class="bi bi-people fs-4 d-block mb-2"></i>
            Quản lý tài khoản
        </a>
    </div>

    <div class="col-md-3">
        <a href="quan-ly-phong.php"
           class="btn btn-outline-info w-100 py-3">
            <i class="bi bi-door-open fs-4 d-block mb-2"></i>
            Quản lý phòng
        </a>
    </div>

    <div class="col-md-3">
        <a href="quan-ly-don.php"
           class="btn btn-outline-danger w-100 py-3">
            <i class="bi bi-receipt fs-4 d-block mb-2"></i>
            Quản lý đơn đặt
        </a>
    </div>

    <div class="col-md-3">
        <a href="quan-ly-danh-gia.php"
           class="btn btn-outline-warning w-100 py-3">
            <i class="bi bi-star fs-4 d-block mb-2"></i>
            Quản lý đánh giá
        </a>
    </div>

    <div class="col-md-3">
        <a href="thong-ke.php"
           class="btn btn-outline-success w-100 py-3">
            <i class="bi bi-bar-chart-line fs-4 d-block mb-2"></i>
            Thống kê doanh thu
        </a>
    </div>

</div>
        </div>
    </div>

    <!-- Homestay mới nhất -->
    <div class="card shadow-sm border-0">
        <div class="card-body">

            <h5 class="fw-bold mb-3">Homestay mới đăng ký</h5>

            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle">

                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Tên Homestay</th>
                            <th>Chủ sở hữu</th>
                            <th>Địa chỉ</th>
                            <th>Trạng thái</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if ($homestays): ?>

                            <?php foreach ($homestays as $h): ?>
                                <tr>
                                    <td><?= $h['id'] ?></td>

                                    <td>
                                        <?= htmlspecialchars($h['name']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($h['ten_chu']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($h['address']) ?>
                                    </td>

                                    <td>
                                        <?php if ($h['status'] === 'approved'): ?>
                                            <span class="badge bg-success">Đã duyệt</span>
                                        <?php elseif ($h['status'] === 'rejected'): ?>
                                            <span class="badge bg-danger">Từ chối</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark">Chờ duyệt</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="5" class="text-center text-secondary">
                                    Chưa có homestay nào được đăng ký.
                                </td>
                            </tr>

                        <?php endif; ?>
                    </tbody>

                </table>
            </div>

        </div>
    </div>

    <div class="mt-4">
        <a href="../index.php" class="btn btn-secondary">
            <i class="bi bi-arrow-left"></i>
            Về trang chủ website
        </a>
    </div>

</div>

</body>
</html>