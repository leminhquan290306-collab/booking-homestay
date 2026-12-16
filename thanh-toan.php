<?php
session_start();

require_once __DIR__ . '/inc/config.php';

if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'customer'
) {
    header('Location: dang-nhap.php');
    exit;
}

if (empty($_SESSION['csrf_thanh_toan'])) {
    $_SESSION['csrf_thanh_toan'] = bin2hex(random_bytes(32));
}

$bookingId = filter_input(INPUT_GET, 'booking_id', FILTER_VALIDATE_INT);

if (!$bookingId || $bookingId <= 0) {
    exit('Mã đặt phòng không hợp lệ.');
}

$thongBao = '';
$thanhCong = false;
$payment = null;
$booking = null;

try {
    // Lấy thông tin đơn đặt phòng
    $stmt = $conn->prepare("
        SELECT b.*, 
            r.name AS room_name,
            h.name AS homestay_name,
            h.owner_id AS owner_id
        FROM bookings b
        JOIN rooms r ON b.room_id = r.id
        JOIN homestays h ON r.homestay_id = h.id
        WHERE b.id = ? AND b.user_id = ?
    ");

    $stmt->execute([
        $bookingId,
        $_SESSION['user_id']
    ]);

    $booking = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$booking) {
        throw new Exception('Không tìm thấy đơn đặt phòng.');
    }

    if ($booking['status'] !== 'confirmed') {
        throw new Exception(
            'Đơn đặt phòng chưa được chủ homestay xác nhận.'
        );
    }

// Số tiền khách cần thanh toán online
$amount = (float)$booking['amount_due_online'];

// Không tạo giao dịch online nếu khách chọn trả tại homestay
if ($booking['payment_method'] === 'property') {
    throw new Exception(
        'Bạn đã chọn thanh toán toàn bộ tại homestay. '
        . 'Vui lòng thanh toán khi đến nơi lưu trú.'
    );
}

// Chính sách không yêu cầu cọc
if ($amount <= 0) {
    throw new Exception(
        'Đơn đặt phòng này không yêu cầu thanh toán online.'
    );
}
    // KIỂM TRA ĐƠN ĐÃ THANH TOÁN THÀNH CÔNG CHƯA
$stmt = $conn->prepare("
    SELECT *
    FROM payments
    WHERE booking_id = ?
      AND user_id = ?
      AND status = 'success'
    ORDER BY id DESC
    LIMIT 1
");

$stmt->execute([
    $bookingId,
    $_SESSION['user_id']
]);

$paymentDaThanhToan = $stmt->fetch(PDO::FETCH_ASSOC);

if ($paymentDaThanhToan) {
    $payment = $paymentDaThanhToan;
    $thanhCong = true;
    $thongBao = 'Đơn đặt phòng này đã thanh toán trước đó.';
}

    // Xác nhận thanh toán Demo
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$thanhCong) {
        $csrf = $_POST['csrf_token'] ?? '';

        if (!hash_equals($_SESSION['csrf_thanh_toan'], $csrf)) {
            throw new Exception('Phiên xác nhận không hợp lệ.');
        }

        $paymentId = filter_input(
            INPUT_POST,
            'payment_id',
            FILTER_VALIDATE_INT
        );

        if (!$paymentId) {
            throw new Exception('Giao dịch không hợp lệ.');
        }

        $conn->beginTransaction();

        $stmt = $conn->prepare("
            SELECT p.*, b.status AS booking_status
            FROM payments p
            JOIN bookings b ON p.booking_id = b.id
            WHERE p.id = ?
              AND p.booking_id = ?
              AND p.user_id = ?
            FOR UPDATE
        ");

        $stmt->execute([
            $paymentId,
            $bookingId,
            $_SESSION['user_id']
        ]);

        $payment = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$payment) {
            throw new Exception('Không tìm thấy giao dịch.');
        }

        if ($payment['booking_status'] !== 'confirmed') {
            throw new Exception('Đơn đặt phòng chưa được xác nhận.');
        }

        if ((float)$payment['amount'] !== $amount) {
            throw new Exception('Số tiền giao dịch không khớp.');
        }

        if ($payment['status'] === 'success') {
            $thanhCong = true;
            $thongBao = 'Đơn đặt phòng này đã thanh toán trước đó.';
        } elseif ($payment['status'] !== 'pending') {
            throw new Exception('Giao dịch không còn khả dụng.');
        } else {
            $stmt = $conn->prepare("
                UPDATE payments
                SET status = 'success',
                    response_code = '00',
                    transaction_no = ?,
                    paid_at = NOW()
                WHERE id = ?
                  AND status = 'pending'
            ");

            $maDemo = 'DEMO' . $payment['id'] . time();

$stmt->execute([
    $maDemo,
    $payment['id']
]);

// Thông báo cho khách hàng
$stmtThongBao = $conn->prepare("
    INSERT INTO notifications (user_id, booking_id, title, message)
    VALUES (?, ?, ?, ?)
");

$stmtThongBao->execute([
    $_SESSION['user_id'],
    $bookingId,
    'Thanh toán thành công',
    'Bạn đã thanh toán thành công đơn đặt phòng #' . $bookingId
        . ' tại ' . $booking['homestay_name'] . '.'
]);

// Thông báo cho chủ homestay
$stmtThongBao->execute([
    $booking['owner_id'],
    $bookingId,
    'Khách đã thanh toán',
    'Khách hàng đã thanh toán thành công đơn đặt phòng #'
        . $bookingId . ' tại homestay ' . $booking['homestay_name'] . '.'
]);

$thanhCong = true;
$thongBao = 'Thanh toán Demo thành công!';
        }

        $conn->commit();
    }

    // Lấy giao dịch đã tồn tại hoặc tạo mới
    if (!$thanhCong) {
        $stmt = $conn->prepare("
            SELECT *
            FROM payments
            WHERE booking_id = ?
              AND user_id = ?
              AND status = 'pending'
            ORDER BY id DESC
            LIMIT 1
        ");

        $stmt->execute([
            $bookingId,
            $_SESSION['user_id']
        ]);

        $payment = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$payment) {
            $maGiaoDich = 'DEMO' . $bookingId . time()
                . random_int(1000, 9999);

            $stmt = $conn->prepare("
                INSERT INTO payments (
                    booking_id,
                    user_id,
                    payment_method,
                    transaction_code,
                    amount,
                    status
                )
                VALUES (?, ?, 'demo_qr', ?, ?, 'pending')
            ");

            $stmt->execute([
                $bookingId,
                $_SESSION['user_id'],
                $maGiaoDich,
                $amount
            ]);

            $paymentId = (int)$conn->lastInsertId();

            $stmt = $conn->prepare("
                SELECT *
                FROM payments
                WHERE id = ?
            ");

            $stmt->execute([$paymentId]);
            $payment = $stmt->fetch(PDO::FETCH_ASSOC);
        }
    }

} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    $thongBao = $e->getMessage();
}

// QR chỉ chứa thông tin Demo, không phải QR chuyển tiền
$qrContent = '';

if ($payment && !$thanhCong) {
    $qrContent = 'BOOKING-DEMO'
        . '|Booking:' . $bookingId
        . '|Payment:' . $payment['id']
        . '|Amount:' . $payment['amount'];
}

function h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Thanh toán Demo</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <style>
        body {
            background: #f5f7fa;
        }

        .payment-card {
            max-width: 560px;
            margin: 40px auto;
            border: 0;
            border-radius: 18px;
        }

        .qr-box {
            display: inline-block;
            padding: 15px;
            background: white;
            border: 1px solid #ddd;
            border-radius: 12px;
        }

        .qr-box img {
            width: 230px;
            height: 230px;
        }
    </style>
</head>

<body>

<div class="container px-3">

    <div class="card payment-card shadow-sm">
        <div class="card-body p-4">

            <h3 class="text-center mb-4">
                Thanh toán đơn đặt phòng
            </h3>

            <?php if ($thongBao !== ''): ?>
                <div class="alert <?= $thanhCong ? 'alert-success' : 'alert-warning' ?>">
                    <?= h($thongBao) ?>
                </div>
            <?php endif; ?>

            <?php if ($thanhCong): ?>

                <div class="text-center py-3">
                    <div class="display-1 text-success">✓</div>

                    <h4 class="text-success">
                        Đã thanh toán
                    </h4>

                    <p class="text-muted">
                        Giao dịch Demo đã được ghi nhận.
                    </p>

                    <h3 class="text-primary">
                        <?= number_format($amount, 0, ',', '.') ?> VNĐ
                    </h3>

                    <a href="lich-su-dat-phong.php"
                       class="btn btn-primary mt-3">
                        Xem lịch sử đặt phòng
                    </a>
                </div>

            <?php elseif ($payment && $booking): ?>

                <div class="text-center">

                    <span class="badge bg-warning text-dark mb-3">
                        Đang chờ thanh toán
                    </span>

                    <h5>
                        <?= h($booking['homestay_name']) ?>
                    </h5>

                    <p>
                        <?= h($booking['room_name']) ?>
                    </p>

                    <p>
                        Mã đơn: #<?= h($bookingId) ?>
                    </p>

                    <h2 class="text-primary fw-bold mb-4">
                        <?= number_format($amount, 0, ',', '.') ?> VNĐ
                    </h2>

                    <div class="qr-box mb-3">
                        <img
                            src="https://api.qrserver.com/v1/create-qr-code/?size=230x230&data=<?= urlencode($qrContent) ?>"
                            alt="QR thanh toán Demo"
                        >
                    </div>

                    <p class="text-muted small">
                        QR này chỉ dùng để minh họa đồ án,
                        không phải mã chuyển khoản ngân hàng.
                    </p>

                    <div class="alert alert-info text-start">
                        <strong>Thông tin Demo</strong><br>
                        Mã giao dịch:
                        <?= h($payment['transaction_code']) ?><br>
                        Phương thức: QR Demo<br>
                        Trạng thái: Chờ thanh toán
                    </div>

                    <form method="POST">
                        <input type="hidden"
                               name="csrf_token"
                               value="<?= h($_SESSION['csrf_thanh_toan']) ?>">

                        <input type="hidden"
                               name="payment_id"
                               value="<?= h($payment['id']) ?>">

                        <button type="submit"
                                class="btn btn-success btn-lg w-100"
                                onclick="return confirm('Xác nhận thanh toán Demo?');">
                            ✓ Xác nhận thanh toán (Demo)
                        </button>
                    </form>

                    <a href="lich-su-dat-phong.php"
                       class="btn btn-outline-secondary w-100 mt-2">
                        Quay lại lịch sử đặt phòng
                    </a>

                </div>

            <?php endif; ?>

        </div>
    </div>

</div>

</body>
</html>
