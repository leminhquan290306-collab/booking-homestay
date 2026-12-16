<?php
session_start();
require_once __DIR__ . '/../inc/config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: dang-nhap.php');
    exit;
}

// Thống kê tổng quan
$tongDon = $conn->query("
    SELECT COUNT(*) FROM bookings
")->fetchColumn();

$donChoXuLy = $conn->query("
    SELECT COUNT(*) FROM bookings WHERE status = 'pending'
")->fetchColumn();

$donDaXacNhan = $conn->query("
    SELECT COUNT(*) FROM bookings WHERE status = 'confirmed'
")->fetchColumn();

$donHoanThanh = $conn->query("
    SELECT COUNT(*) FROM bookings WHERE status = 'completed'
")->fetchColumn();

// Chỉ tính giá trị các đơn đã hoàn thành
$tongDoanhThu = $conn->query("
    SELECT COALESCE(SUM(total_price), 0)
    FROM bookings
    WHERE status = 'completed'
")->fetchColumn();

// Thống kê doanh thu theo tháng trong năm hiện tại
$stmt = $conn->prepare("
    SELECT
        MONTH(check_in) AS thang,
        SUM(total_price) AS doanh_thu
    FROM bookings
    WHERE status = 'completed'
      AND YEAR(check_in) = YEAR(CURDATE())
    GROUP BY MONTH(check_in)
    ORDER BY thang ASC
");

$stmt->execute();
$doanhThuThang = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Thống kê - Admin Booking Homestay</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">
</head>

<body class="bg-light">

<div class="container-fluid py-4 px-4">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold">Thống kê hệ thống</h2>
            <p class="text-secondary mb-0">
                Tổng quan hoạt động Booking Homestay
            </p>
        </div>

        <a href="index.php" class="btn btn-secondary">
            Quay lại Admin
        </a>
    </div>

    <!-- Các thẻ thống kê -->
    <div class="row g-3 mb-4">

        <div class="col-md-3">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <h6 class="text-secondary">Tổng đơn đặt phòng</h6>
                    <h2 class="fw-bold text-primary">
                        <?= number_format($tongDon) ?>
                    </h2>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <h6 class="text-secondary">Đơn chờ xử lý</h6>
                    <h2 class="fw-bold text-warning">
                        <?= number_format($donChoXuLy) ?>
                    </h2>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <h6 class="text-secondary">Đơn đã xác nhận</h6>
                    <h2 class="fw-bold text-info">
                        <?= number_format($donDaXacNhan) ?>
                    </h2>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <h6 class="text-secondary">Đơn hoàn thành</h6>
                    <h2 class="fw-bold text-success">
                        <?= number_format($donHoanThanh) ?>
                    </h2>
                </div>
            </div>
        </div>

    </div>

    <!-- Doanh thu -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">

            <h5 class="text-secondary">Tổng giá trị đơn đã hoàn thành</h5>

            <h1 class="fw-bold text-success">
                <?= number_format($tongDoanhThu, 0, ',', '.') ?> đ
            </h1>

            <p class="text-secondary mb-0">
                Chỉ tính các đơn có trạng thái hoàn thành.
                Đây là tổng giá trị đặt phòng, chưa trừ chi phí hoặc hoa hồng.
            </p>

        </div>
    </div>

    <!-- Doanh thu theo tháng -->
    <div class="card shadow-sm border-0">

        <div class="card-body">

            <h5 class="fw-bold mb-3">
                Giá trị đơn hoàn thành theo tháng năm <?= date('Y') ?>
            </h5>

            <div class="table-responsive">

                <table class="table table-bordered table-hover">

                    <thead class="table-dark">
                        <tr>
                            <th>Tháng</th>
                            <th>Giá trị đơn hoàn thành</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($doanhThuThang): ?>

                        <?php foreach ($doanhThuThang as $dt): ?>

                            <tr>
                                <td>Tháng <?= (int)$dt['thang'] ?></td>

                                <td class="fw-bold text-success">
                                    <?= number_format($dt['doanh_thu'], 0, ',', '.') ?> đ
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="2" class="text-center text-secondary">
                                Chưa có dữ liệu doanh thu trong năm nay.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>
    </div>

</div>

</body>
</html>