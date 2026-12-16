<?php
session_start();
require_once __DIR__ . '/inc/config.php';

// Kiểm tra đăng nhập
if (!isset($_SESSION['user_id'])) {
    header('Location: dang-nhap.php');
    exit;
}

// Chỉ khách hàng mới được xem lịch sử đặt phòng
if (($_SESSION['role'] ?? '') !== 'customer') {
    header('Location: index.php');
    exit;
}

$userId = $_SESSION['user_id'];

// Nhận mã đơn từ thông báo
$bookingIdFromNotification = isset($_GET['booking_id'])
    ? (int)$_GET['booking_id']
    : 0;

// Lấy danh sách đơn đặt phòng của khách
$sql = "
    SELECT
        b.id,
        b.check_in,
        b.check_out,
b.guests,
b.total_price,
b.payment_method,
b.amount_due_online,
b.amount_due_at_property,
b.status,
        r.name AS room_name,
        h.name AS homestay_name,
        h.address,
        h.province,
        h.district,

        CASE
            WHEN EXISTS (
                SELECT 1
                FROM payments p
                WHERE p.booking_id = b.id
                  AND p.status = 'success'
            ) THEN 'success'

            ELSE (
                SELECT p.status
                FROM payments p
                WHERE p.booking_id = b.id
                ORDER BY p.id DESC
                LIMIT 1
            )
        END AS payment_status

    FROM bookings b
    JOIN rooms r ON b.room_id = r.id
    JOIN homestays h ON r.homestay_id = h.id

    WHERE b.user_id = :user_id

    ORDER BY b.id DESC
";

$stmt = $conn->prepare($sql);
$stmt->execute(['user_id' => $userId]);
$bookings = $stmt->fetchAll();
// NHẬN MÃ ĐƠN TỪ THÔNG BÁO
$bookingIdThongBao = (int) ($_GET['booking_id'] ?? 0);

// Chuyển trạng thái thành tiếng Việt
function hienThiTrangThai($status) {
    switch ($status) {
        case 'pending':
            return '<span class="badge bg-warning text-dark">Đang chờ xác nhận</span>';
        case 'confirmed':
            return '<span class="badge bg-success">Đã xác nhận</span>';
        case 'cancelled':
            return '<span class="badge bg-secondary">Đã hủy</span>';
        case 'completed':
            return '<span class="badge bg-primary">Đã hoàn thành</span>';
        case 'rejected':
            return '<span class="badge bg-danger">Bị từ chối</span>';
        default:
            return '<span class="badge bg-secondary">Không xác định</span>';
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lịch sử đặt phòng</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container py-5">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="fw-bold">Lịch sử đặt phòng</h2>
        <a href="index.php" class="btn btn-outline-primary">
            Về trang chủ
        </a>
    </div>

    <?php if (count($bookings) > 0): ?>

        <?php foreach ($bookings as $booking): ?>

            <div
    id="booking-<?= (int)$booking['id'] ?>"
    class="card shadow-sm mb-3 <?= $bookingIdFromNotification === (int)$booking['id'] ? 'border-primary border-3' : '' ?>"
>
                <div class="card-body">

                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">

    <h5 class="fw-bold mb-0">
        <?= htmlspecialchars($booking['homestay_name']) ?>
    </h5>

    <div class="d-flex flex-wrap gap-2">

        <!-- TRẠNG THÁI ĐƠN -->
        <?= hienThiTrangThai($booking['status']) ?>

        <!-- TRẠNG THÁI THANH TOÁN -->
        <?php if (($booking['payment_status'] ?? '') === 'success'): ?>

            <span class="badge bg-success">
                ✓ Đã thanh toán
            </span>

        <?php elseif (($booking['payment_status'] ?? '') === 'pending'): ?>

            <span class="badge bg-warning text-dark">
                Đang xử lý thanh toán
            </span>

        <?php elseif (($booking['payment_status'] ?? '') === 'failed'): ?>

            <span class="badge bg-danger">
                Thanh toán thất bại
            </span>

        <?php else: ?>

            <span class="badge bg-secondary">
                Chưa thanh toán
            </span>

        <?php endif; ?>

    </div>

</div>

                    <p class="mb-1">
                        <strong>Phòng:</strong>
                        <?= htmlspecialchars($booking['room_name']) ?>
                    </p>

                    <p class="mb-1">
                        <strong>Địa chỉ:</strong>
                        <?= htmlspecialchars($booking['address']) ?>,
                        <?= htmlspecialchars($booking['district']) ?>,
                        <?= htmlspecialchars($booking['province']) ?>
                    </p>

                    <p class="mb-1">
                        <strong>Ngày nhận phòng:</strong>
                        <?= date('d/m/Y', strtotime($booking['check_in'])) ?>
                    </p>

                    <p class="mb-1">
                        <strong>Ngày trả phòng:</strong>
                        <?= date('d/m/Y', strtotime($booking['check_out'])) ?>
                    </p>

                    <p class="mb-1">
                        <strong>Số khách:</strong>
                        <?= (int)$booking['guests'] ?>
                    </p>

                    <p class="mb-0">
                        <strong>Tổng tiền:</strong>
                        <span class="text-danger fw-bold">
                            <?= number_format($booking['total_price'], 0, ',', '.') ?> VNĐ
                        </span>
                    </p>

                    <small class="text-muted">
                        Mã đơn: #<?= (int)$booking['id'] ?>
                    </small>
                    <?php if (
    $booking['status'] === 'confirmed'
    && ($booking['payment_status'] ?? '') !== 'success'
): ?>

                    <div class="mt-3">
                            <a href="thanh-toan.php?booking_id=<?= (int)$booking['id'] ?>"
            class="btn btn-success">
               💳 Thanh toán ngay
             </a>
                </div>

            <?php endif; ?>

                </div>
            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <div class="alert alert-info">
            Bạn chưa có đơn đặt phòng nào.
        </div>

        <a href="tim-kiem.php" class="btn btn-primary">
            Tìm homestay ngay
        </a>

    <?php endif; ?>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const bookingId = <?= (int)$bookingIdFromNotification ?>;

    if (bookingId > 0) {
        const bookingCard = document.getElementById('booking-' + bookingId);

        if (bookingCard) {
            bookingCard.scrollIntoView({
                behavior: 'smooth',
                block: 'center'
            });
        }
    }
});
</script>

</body>
</html>
