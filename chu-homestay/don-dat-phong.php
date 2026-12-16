<?php
session_start();

require_once __DIR__ . '/../inc/config.php';

// KIỂM TRA ĐĂNG NHẬP
if (!isset($_SESSION['user_id'])) {
    header('Location: ../dang-nhap.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'owner') {
    header('Location: ../index.php');
    exit;
}

$ownerId = (int) $_SESSION['user_id'];

// Nhận mã đơn từ thông báo
$bookingIdFromNotification = isset($_GET['booking_id'])
    ? (int) $_GET['booking_id']
    : 0;

// TẠO CSRF TOKEN
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$thongBao = '';
$loaiThongBao = '';

// XỬ LÝ XÁC NHẬN / TỪ CHỐI ĐƠN
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $bookingId = (int) ($_POST['booking_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !hash_equals($_SESSION['csrf_token'], $csrfToken) ||
        $bookingId <= 0 ||
        !in_array($action, ['confirmed', 'rejected', 'payment_received'], true)
    ) {
        $_SESSION['booking_message'] = [
            'type' => 'danger',
            'text' => 'Yêu cầu không hợp lệ. Vui lòng thử lại.'
        ];

        header('Location: don-dat-phong.php');
        exit;
    }

    try {
        $conn->beginTransaction();

        // LẤY ĐƠN VÀ KIỂM TRA QUYỀN SỞ HỮU
        $stmt = $conn->prepare("
            SELECT
    b.id,
    b.user_id,
    b.room_id,
    b.check_in,
    b.check_out,
b.status,
b.payment_method,
b.amount_due_online,
(
    SELECT p.status
    FROM payments p
    WHERE p.booking_id = b.id
    ORDER BY p.id DESC
    LIMIT 1
) AS current_payment_status
            FROM bookings b
            INNER JOIN rooms r ON b.room_id = r.id
            INNER JOIN homestays h ON r.homestay_id = h.id
            WHERE b.id = :booking_id
              AND h.owner_id = :owner_id
            FOR UPDATE
        ");

        $stmt->execute([
            'booking_id' => $bookingId,
            'owner_id' => $ownerId
        ]);

        $booking = $stmt->fetch();

        if (!$booking) {
    throw new Exception('Không tìm thấy đơn đặt phòng.');
}

if ($action === 'payment_received') {

    if (!in_array($booking['status'], ['pending', 'confirmed'], true)) {
        throw new Exception('Đơn không thể xác nhận thanh toán.');
    }

    if (
        $booking['payment_method'] !== 'online' ||
        (float)$booking['amount_due_online'] <= 0
    ) {
        throw new Exception('Đơn này không sử dụng thanh toán online.');
    }

    if ($booking['current_payment_status'] === 'success') {
        throw new Exception('Đơn này đã được xác nhận thanh toán.');
    }

} elseif ($booking['status'] !== 'pending') {

    throw new Exception('Đơn không tồn tại hoặc đã được xử lý trước đó.');

}

        // KHÓA DÒNG PHÒNG ĐỂ TRÁNH XÁC NHẬN ĐỒNG THỜI
        $stmt = $conn->prepare("
            SELECT quantity
            FROM rooms
            WHERE id = :room_id
            FOR UPDATE
        ");

        $stmt->execute([
            'room_id' => $booking['room_id']
        ]);

        $room = $stmt->fetch();

        if (!$room) {
            throw new Exception('Không tìm thấy thông tin phòng.');
        }

// NẾU CHỦ HOMESTAY XÁC NHẬN ĐƠN HOẶC XÁC NHẬN ĐÃ NHẬN TIỀN
if (
    $action === 'confirmed' ||
    ($action === 'payment_received' && $booking['status'] === 'pending')
) {

            // ĐẾM CÁC ĐƠN ĐANG CHIẾM PHÒNG TRÙNG THỜI GIAN
            $stmt = $conn->prepare("
                SELECT COUNT(*)
                FROM bookings
                WHERE room_id = :room_id
                  AND id != :booking_id
                  AND status IN ('pending', 'confirmed')
                  AND check_in < :check_out
                  AND check_out > :check_in
            ");

            $stmt->execute([
                'room_id' => $booking['room_id'],
                'booking_id' => $bookingId,
                'check_in' => $booking['check_in'],
                'check_out' => $booking['check_out']
            ]);

            $soDonTrung = (int) $stmt->fetchColumn();
            $soLuongPhong = (int) $room['quantity'];

            if ($soDonTrung >= $soLuongPhong) {
                throw new Exception(
                    'Không thể xác nhận! Phòng đã hết chỗ trong khoảng thời gian khách chọn.'
                );
            }
        }

// =============================
// CẬP NHẬT THANH TOÁN NẾU CHỦ ĐÃ NHẬN TIỀN
// =============================

if ($action === 'payment_received') {

    // Khóa và kiểm tra giao dịch hiện có
    $stmt = $conn->prepare("
        SELECT id, status
        FROM payments
        WHERE booking_id = ?
        ORDER BY id DESC
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([$bookingId]);
    $payment = $stmt->fetch();

    if ($payment && $payment['status'] === 'success') {
        throw new Exception('Thanh toán đã được xác nhận trước đó.');
    }

    if ($payment) {

        // Cập nhật giao dịch hiện có
        $stmt = $conn->prepare("
            UPDATE payments
            SET
                payment_method = 'manual_qr',
                status = 'success',
                response_code = 'OWNER_CONFIRMED',
                paid_at = NOW()
            WHERE id = ?
        ");

        $stmt->execute([$payment['id']]);

    } else {

        // Tạo giao dịch nếu chưa có
        $stmt = $conn->prepare("
            INSERT INTO payments (
                booking_id,
                user_id,
                payment_method,
                amount,
                status,
                response_code,
                paid_at
            )
            VALUES (?, ?, 'manual_qr', ?, 'success', 'OWNER_CONFIRMED', NOW())
        ");

        $stmt->execute([
            $bookingId,
            $booking['user_id'],
            $booking['amount_due_online']
        ]);
    }

    // Xác nhận đơn nếu đơn vẫn đang chờ
    if ($booking['status'] === 'pending') {

        $stmt = $conn->prepare("
            UPDATE bookings
            SET status = 'confirmed'
            WHERE id = ?
              AND status = 'pending'
        ");

        $stmt->execute([$bookingId]);

        if ($stmt->rowCount() !== 1) {
            throw new Exception('Không thể xác nhận đơn đặt phòng.');
        }
    }

} else {

    // XỬ LÝ XÁC NHẬN / TỪ CHỐI ĐƠN THÔNG THƯỜNG
    $stmt = $conn->prepare("
        UPDATE bookings
        SET status = :status
        WHERE id = :booking_id
          AND status = 'pending'
    ");

    $stmt->execute([
        'status' => $action,
        'booking_id' => $bookingId
    ]);

    if ($stmt->rowCount() !== 1) {
        throw new Exception('Không thể cập nhật đơn đặt phòng.');
    }
}

// TẠO THÔNG BÁO CHO KHÁCH HÀNG
if ($action === 'payment_received') {

    $tieuDe = 'Thanh toán đã được xác nhận';

    $noiDung = 'Chủ homestay đã xác nhận nhận được '
        . 'khoản thanh toán '
        . number_format((float)$booking['amount_due_online'], 0, ',', '.')
        . 'đ cho đơn đặt phòng #' . $bookingId . '.';

} elseif ($action === 'confirmed') {

    $tieuDe = 'Đơn đặt phòng đã được xác nhận';

    $noiDung = 'Chủ homestay đã xác nhận đơn đặt phòng #' . $bookingId .
        '. Vui lòng kiểm tra thông tin đặt phòng của bạn.';

} else {

    $tieuDe = 'Đơn đặt phòng đã bị từ chối';

    $noiDung = 'Rất tiếc! Chủ homestay đã từ chối đơn đặt phòng #' .
        $bookingId . '. Bạn có thể tìm phòng khác để đặt.';
}

$stmt = $conn->prepare("
    INSERT INTO notifications
        (user_id, booking_id, title, message)
    VALUES
        (:user_id, :booking_id, :title, :message)
");

$stmt->execute([
    'user_id' => $booking['user_id'],
    'booking_id' => $bookingId,
    'title' => $tieuDe,
    'message' => $noiDung
]);

// LƯU CẢ TRẠNG THÁI ĐƠN VÀ THÔNG BÁO
$conn->commit();

        $_SESSION['booking_message'] = [
            'type' => 'success',
            'text' => $action === 'payment_received'
    ? 'Đã xác nhận nhận tiền và thanh toán thành công!'
    : ($action === 'confirmed'
        ? 'Đã xác nhận đơn đặt phòng thành công!'
        : 'Đã từ chối đơn đặt phòng.')
        ];

    } catch (Exception $e) {

        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $_SESSION['booking_message'] = [
            'type' => 'danger',
            'text' => $e->getMessage()
        ];
    }

    header('Location: don-dat-phong.php');
    exit;
}

// LẤY THÔNG BÁO SAU KHI XỬ LÝ
if (isset($_SESSION['booking_message'])) {
    $thongBao = $_SESSION['booking_message']['text'];
    $loaiThongBao = $_SESSION['booking_message']['type'];
    unset($_SESSION['booking_message']);
}

// LẤY DANH SÁCH ĐƠN ĐẶT PHÒNG CỦA CHỦ HOMESTAY
$stmt = $conn->prepare("
    SELECT
        b.*,
        u.full_name,
        u.email,
        u.phone,
        r.name AS room_name,
        h.name AS homestay_name,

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
    INNER JOIN users u ON b.user_id = u.id
    INNER JOIN rooms r ON b.room_id = r.id
    INNER JOIN homestays h ON r.homestay_id = h.id

    WHERE h.owner_id = :owner_id

    ORDER BY b.created_at DESC
");

$stmt->execute(['owner_id' => $ownerId]);
$bookings = $stmt->fetchAll();

$rootPrefix = '../';
require_once __DIR__ . '/../inc/header.php';
?>

<div class="container py-5">

    <h2 class="fw-bold mb-2">Quản lý đơn đặt phòng</h2>

    <p class="text-muted mb-4">
        Theo dõi và xử lý các yêu cầu đặt phòng của khách hàng.
    </p>

    <?php if ($thongBao): ?>
        <div class="alert alert-<?= htmlspecialchars($loaiThongBao) ?> alert-dismissible fade show">
            <?= htmlspecialchars($thongBao) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (count($bookings) > 0): ?>

        <div class="row g-4">

            <?php foreach ($bookings as $booking): ?>

                <div class="col-12">
                    <div
    id="booking-<?= (int) $booking['id'] ?>"
    class="card border-0 shadow-sm <?= $bookingIdFromNotification === (int) $booking['id'] ? 'border-primary border-3' : '' ?>"
>
                        <div class="card-body p-4">

                            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">

                                <div>
                                    <h5 class="fw-bold mb-1">
                                        <?= htmlspecialchars($booking['room_name']) ?>
                                    </h5>

                                    <p class="text-muted mb-2">
                                        <?= htmlspecialchars($booking['homestay_name']) ?>
                                    </p>
                                </div>

                                <div class="text-end">

    <!-- TRẠNG THÁI ĐƠN -->
    <div class="mb-2">
        <small class="text-muted d-block mb-1">Trạng thái đơn</small>

        <?php if ($booking['status'] === 'pending'): ?>
            <span class="badge bg-warning text-dark">Chờ xác nhận</span>

        <?php elseif ($booking['status'] === 'confirmed'): ?>
            <span class="badge bg-success">Đã xác nhận</span>

        <?php elseif ($booking['status'] === 'rejected'): ?>
            <span class="badge bg-danger">Đã từ chối</span>

        <?php elseif ($booking['status'] === 'cancelled'): ?>
            <span class="badge bg-secondary">Đã hủy</span>

        <?php elseif ($booking['status'] === 'completed'): ?>
            <span class="badge bg-primary">Đã hoàn thành</span>
        <?php endif; ?>
    </div>

    <!-- TRẠNG THÁI THANH TOÁN -->
    <div>
        <small class="text-muted d-block mb-1">Thanh toán</small>

        <?php if (($booking['payment_status'] ?? '') === 'success'): ?>
            <span class="badge bg-success">
                <i class="bi bi-check-circle me-1"></i>Đã thanh toán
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

                            </div>

                            <hr>

                            <div class="row g-3">

                                <div class="col-md-4">
                                    <strong>Khách hàng</strong>
                                    <p class="mb-1">
                                        <?= htmlspecialchars($booking['full_name']) ?>
                                    </p>
                                    <small class="text-muted">
                                        <?= htmlspecialchars($booking['email']) ?>
                                    </small>
                                </div>

                                <div class="col-md-4">
                                    <strong>Điện thoại</strong>
                                    <p class="mb-0">
                                        <?= htmlspecialchars($booking['phone'] ?: 'Chưa cập nhật') ?>
                                    </p>
                                </div>

                                <div class="col-md-4">
                                    <strong>Số khách</strong>
                                    <p class="mb-0">
                                        <?= (int) $booking['guests'] ?> người
                                    </p>
                                </div>

                                <div class="col-md-4">
                                    <strong>Ngày nhận phòng</strong>
                                    <p class="mb-0">
                                        <?= date('d/m/Y', strtotime($booking['check_in'])) ?>
                                    </p>
                                </div>

                                <div class="col-md-4">
                                    <strong>Ngày trả phòng</strong>
                                    <p class="mb-0">
                                        <?= date('d/m/Y', strtotime($booking['check_out'])) ?>
                                    </p>
                                </div>

                                <div class="col-md-4">
                                    <strong>Tổng tiền</strong>
                                    <p class="text-primary fw-bold mb-0">
                                        <?= number_format((float) $booking['total_price'], 0, ',', '.') ?>đ
                                    </p>
                                </div>

                            </div>

                <?php if ($booking['status'] === 'pending'): ?>

            <hr>

             <div class="d-flex gap-2 flex-wrap">

            <?php if ($booking['payment_method'] === 'online'): ?>

                <?php if (($booking['payment_status'] ?? '') !== 'success'): ?>

                <form method="POST">
                    <input type="hidden" name="csrf_token"
                           value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                    <input type="hidden" name="booking_id"
                           value="<?= (int)$booking['id'] ?>">

                    <input type="hidden" name="action"
                           value="payment_received">

                    <button type="submit"
                            class="btn btn-success btn-sm"
                            onclick="return confirm('Bạn đã kiểm tra tài khoản và nhận được tiền?')">
                        Xác nhận đã nhận thanh toán
                    </button>
                </form>

            <?php endif; ?>

        <?php else: ?>

            <form method="POST">
                <input type="hidden" name="csrf_token"
                       value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                <input type="hidden" name="booking_id"
                       value="<?= (int)$booking['id'] ?>">

                <input type="hidden" name="action"
                       value="confirmed">

                <button type="submit"
                        class="btn btn-success btn-sm"
                        onclick="return confirm('Xác nhận đơn đặt phòng này?')">
                    Xác nhận đơn
                </button>
            </form>

        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

            <input type="hidden" name="booking_id"
                   value="<?= (int)$booking['id'] ?>">

            <input type="hidden" name="action"
                   value="rejected">

            <button type="submit"
                    class="btn btn-outline-danger btn-sm"
                    onclick="return confirm('Bạn có chắc muốn từ chối đơn này?')">
                Từ chối
            </button>
        </form>

    </div>

<?php elseif (
    $booking['status'] === 'confirmed'
    && $booking['payment_method'] === 'online'
    && ($booking['payment_status'] ?? '') !== 'success'
): ?>

    <hr>

    <form method="POST">
        <input type="hidden" name="csrf_token"
               value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

        <input type="hidden" name="booking_id"
               value="<?= (int)$booking['id'] ?>">

        <input type="hidden" name="action"
               value="payment_received">

        <button type="submit"
                class="btn btn-success btn-sm"
                onclick="return confirm('Bạn đã kiểm tra tài khoản và nhận được tiền?')">
            Xác nhận đã nhận thanh toán
        </button>
    </form>

<?php endif; ?>


                        </div>
                    </div>
                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="text-center bg-light rounded p-5">
            <h5>Chưa có đơn đặt phòng nào</h5>
            <p class="text-muted mb-0">
                Khi khách hàng đặt phòng, đơn sẽ hiển thị tại đây.
            </p>
        </div>

    <?php endif; ?>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const bookingId = <?= (int) $bookingIdFromNotification ?>;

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

<?php require_once __DIR__ . '/../inc/footer.php'; ?>
